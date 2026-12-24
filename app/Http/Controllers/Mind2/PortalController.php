<?php
namespace App\Http\Controllers\Mind2;
use App\Http\Controllers\Controller;
use App\Models\{Appointment,AppointmentSlot,CommerceBookingIntent,TelephonePaymentAttempt,ClientIntake,AssessmentAssignment,AssessmentDelivery,PaymentTransaction,SmsMessage};
use App\Services\{AppointmentBookingService,AppointmentRescheduleService,CommerceBookingService,ServiceCreditLedgerService};
use App\Services\Mind2\PortalIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PortalController extends Controller {
 public function __construct(private PortalIdentity $identity){}
 private function account(Request $r,string $slug):array {$s=$this->identity->site($slug);return [$s,$this->identity->client($r,$s)];}
 private function json($data){return response()->json($data)->header('Cache-Control','private, no-store');}
 public function entry(Request $r,string $slug){
  $s=$this->identity->site($slug);
  $destination=route('mind2.portal.page',['slug'=>$slug],false);
  if($r->user())return redirect($destination);
  $r->session()->put('url.intended',$destination);
  if($s->centre->is_demo)return redirect()->route('login',['method'=>'password']);
  $r->session()->put('mind2.registration_centre',$s->centre_id);
  return redirect()->route('login');
 }
 public function page(Request $r,string $slug){
  [$site]=$this->account($r,$slug);
  return response()->view('mind2.site',compact('site'))->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
 }
 private function appointments($c){return $c->appointments()->where('centre_id',$c->centre_id);}
 private function changeable($a,$s):bool{
  if(!filled($a->public_id)||!in_array($a->status,['pending','confirmed'])||!$a->starts_at->isFuture()||(int)$a->paid_amount!==0)return false;
  $i=$a->commerceBookingIntent;return !$i||($i->status==='pending'&&$i->expires_at->isFuture()&&data_get($i->metadata,'native_site_id')==$s->id&&!TelephonePaymentAttempt::where('intent_id',$i->id)->exists());
 }
 private function appointment($a,$s):array{
  return ['id'=>$a->public_id,'number'=>$a->appointment_number,'start'=>$a->starts_at?->toIso8601String(),'end'=>$a->ends_at?->toIso8601String(),'status'=>$a->status,'payment'=>$a->payment_status,'topic'=>$a->topic?->name,'counselor'=>$a->counselor?->display_name,'branch'=>$a->branch?->name,'mode'=>$a->mode,'canChange'=>$this->changeable($a,$s)];
 }
 public function dashboard(Request $r,string $slug,ServiceCreditLedgerService $credits){
  [$s,$c]=$this->account($r,$slug);$u=$c->user;
  $intake=$c->intakes()->where('intake_number','NATIVE-'.$c->id)->first();
  $appointments=$this->appointments($c)->with(['topic','counselor','branch','commerceBookingIntent'])->latest('starts_at')->limit(50)->get();
  $tests=AssessmentAssignment::where('centre_id',$s->centre_id)->where('client_id',$c->id)->with('assessment')->latest()->limit(100)->get()->map(fn($a)=>['id'=>$a->public_id,'title'=>$a->assessment->title,'status'=>$a->status,'expires'=>$a->expires_at?->toIso8601String()]);
  $payments=PaymentTransaction::where('centre_id',$s->centre_id)->where('client_id',$c->id)->where('status','posted')->latest('occurred_at')->limit(50)->get()->map(fn($p)=>['id'=>$p->id,'amount'=>$p->amount,'currency'=>$p->currency,'kind'=>$p->kind,'date'=>$p->occurred_at?->toIso8601String()]);
  $reports=AssessmentDelivery::where('centre_id',$s->centre_id)->where('client_id',$c->id)->where('status','ready')->with('document')->latest()->limit(50)->get()->map(fn($d)=>['id'=>$d->public_id,'title'=>$d->document?->title]);
  $notices=SmsMessage::where('centre_id',$s->centre_id)->where('client_id',$c->id)->latest()->limit(30)->get()->map(fn($m)=>['id'=>$m->id,'type'=>$m->type,'status'=>$m->status,'date'=>$m->created_at?->toIso8601String()]);
  $messages=DB::table('mind2_portal_messages')->where('centre_id',$s->centre_id)->where('client_id',$c->id)->latest('id')->limit(30)->get(['id','body','status','created_at']);
  return $this->json(['profile'=>['name'=>$u->display_name,'phone'=>$u->phone,'preferred_contact'=>$c->preferred_contact],'intake'=>$intake?->only(['status','presenting_concern','referral_source','medical_notes']),'appointments'=>$appointments->map(fn($a)=>$this->appointment($a,$s)),'tests'=>$tests,'payments'=>$payments,'reports'=>$reports,'credits'=>$credits->balances($c),'notices'=>$notices,'messages'=>$messages,'demo'=>(bool)$s->centre->is_demo]);
 }
 public function profile(Request $r,string $slug){
  [$s,$c]=$this->account($r,$slug);$this->identity->live($s);
  $d=$r->validate(['preferred_contact'=>'required|in:phone,sms,email,whatsapp']);$c->update($d);return $this->json(['ok'=>true]);
 }
 public function intake(Request $r,string $slug){
  [$s,$c]=$this->account($r,$slug);$this->identity->live($s);
  $d=$r->validate(['status'=>'required|in:draft,complete','presenting_concern'=>'nullable|required_if:status,complete|string|max:5000','referral_source'=>'nullable|string|max:190','medical_notes'=>'nullable|string|max:5000']);
  DB::transaction(function()use($c,$d){
   DB::table('clients')->where('id',$c->id)->lockForUpdate()->first();
   $i=ClientIntake::firstOrNew(['client_id'=>$c->id,'intake_number'=>'NATIVE-'.$c->id]);
   $i->fill($d+['intake_date'=>$i->intake_date?:today()->toDateString(),'risk_level'=>$i->risk_level?:'unknown','answers'=>['source'=>'mind2_native'],'completed_at'=>$d['status']==='complete'?now():null])->save();
   if($d['status']==='complete')$c->update(['profile_state'=>'complete']);
  });
  return $this->json(['ok'=>true]);
 }
 public function message(Request $r,string $slug){
  [$s,$c]=$this->account($r,$slug);$this->identity->live($s);
  $d=$r->validate(['body'=>'required|string|min:3|max:2000']);
  DB::table('mind2_portal_messages')->insert(['centre_id'=>$s->centre_id,'site_id'=>$s->id,'client_id'=>$c->id,'body'=>$d['body'],'status'=>'unread','created_at'=>now(),'updated_at'=>now()]);
  return $this->json(['ok'=>true]);
 }
 public function receipt(Request $r,string $slug,int $payment){
  [, $c]=$this->account($r,$slug);
  $p=PaymentTransaction::where('centre_id',$c->centre_id)->where('client_id',$c->id)->where('status','posted')->findOrFail($payment);
  if($r->attributes->has('mind2.external_site'))return $this->json(['id'=>$p->id,'amount'=>$p->amount,'currency'=>$p->currency,'kind'=>$p->kind,'date'=>$p->occurred_at?->toIso8601String(),'reference'=>$p->receipt?->reference_number]);
  return response()->view('client-portal.receipt',['payment'=>$p->load('receipt','appointment')])->header('Cache-Control','private, no-store');
 }
 public function change(Request $r,string $slug,string $appointment){
  [$s,$c]=$this->account($r,$slug);$this->identity->live($s);
  $d=$r->validate(['action'=>'required|in:cancel,move','reason'=>'required|string|min:3|max:500','slot_id'=>'required_if:action,move|integer|min:1']);
  DB::transaction(function()use($s,$c,$appointment,$d){
   $record=$this->appointments($c)->where('public_id',$appointment)->firstOrFail();
   $intent=CommerceBookingIntent::where('appointment_id',$record->id)->lockForUpdate()->first();
   $a=$this->appointments($c)->whereKey($record->id)->lockForUpdate()->firstOrFail();
   abort_unless(in_array($a->status,['pending','confirmed'],true)&&$a->starts_at->isFuture()&&(int)$a->paid_amount===0,409);
   if($intent)abort_unless($intent->status==='pending'&&$intent->expires_at->isFuture()&&data_get($intent->metadata,'native_site_id')==$s->id&&$intent->wordpress_user_id==='mind2:'.$s->id.':'.$c->id&&!TelephonePaymentAttempt::where('intent_id',$intent->id)->exists(),409,'برای تغییر رزرو دارای پرداخت با مرکز تماس بگیرید.');
   $actor=$this->identity->manager($s);
   if($d['action']==='cancel'){if($intent)app(CommerceBookingService::class)->cancel($intent,$s->centre,$actor,$intent->wordpress_user_id,$d['reason']);else app(AppointmentBookingService::class)->transition($a,'cancelled',$actor->id,$d['reason']);}
   else {
    $slot=AppointmentSlot::where('centre_id',$s->centre_id)->where('branch_id',$a->branch_id)->where('topic_id',$a->topic_id)->where('counselor_id',$a->counselor_id)->where('mode',$a->mode)->where('starts_at','>',now())->findOrFail($d['slot_id']);
    if($intent){$tariff=\App\Models\ServiceTariff::effectiveOn($slot->slot_date->toDateString())->where('centre_id',$s->centre_id)->where('topic_id',$slot->topic_id)->where(fn($q)=>$q->whereNull('branch_id')->orWhere('branch_id',$slot->branch_id))->where(fn($q)=>$q->whereNull('counselor_id')->orWhere('counselor_id',$slot->counselor_id))->orderByRaw('counselor_id IS NULL')->orderByRaw('branch_id IS NULL')->orderByDesc('version')->first();abort_unless(($tariff?->currency??'IRR')===$intent->currency&&(int)app(\App\Services\AppointmentPricingService::class)->quote($slot,null,0,$tariff?->price)['final_price']===(int)$intent->amount,409);}
    app(AppointmentRescheduleService::class)->move($a,$slot,$actor->id,false,$d['reason']);if($intent)$intent->update(['slot_id'=>$slot->id]);
   }
  },3);return $this->json(['ok'=>true]);
 }
 public function alternatives(Request $r,string $slug,string $appointment){
  [$s,$c]=$this->account($r,$slug);$a=$this->appointments($c)->where('public_id',$appointment)->firstOrFail();
  abort_unless($this->appointment($a,$s)['canChange'],409);
  $rows=AppointmentSlot::where('centre_id',$s->centre_id)->where('branch_id',$a->branch_id)->where('topic_id',$a->topic_id)->where('counselor_id',$a->counselor_id)->where('mode',$a->mode)->where('starts_at','>',now())->where('starts_at','<',now()->addDays(30))->where('status','available')->whereColumn('booked_count','<','capacity')->orderBy('starts_at')->limit(50)->get();
  return $this->json($rows->map(fn($x)=>['id'=>$x->id,'start'=>$x->starts_at->toIso8601String()]));
 }
 public function inbox(Request $r,\App\Models\Centre $centre,\App\Services\Mind2\CentreSiteAccess $access){
  abort_unless($access->manage($r->user(),$centre)&&!$centre->is_demo,403);
  $messages=DB::table('mind2_portal_messages as m')->join('clients as c','c.id','=','m.client_id')->where('m.centre_id',$centre->id)->where('c.centre_id',$centre->id)->latest('m.id')->paginate(30,['m.id','m.body','m.status','m.created_at','c.client_code']);
  return response()->view('mind2.portal-inbox',compact('messages','centre'))->header('Cache-Control','private, no-store');
 }
 public function acknowledge(Request $r,\App\Models\Centre $centre,int $message,\App\Services\Mind2\CentreSiteAccess $access){
  abort_unless($access->manage($r->user(),$centre)&&!$centre->is_demo,403);
  abort_unless(DB::table('mind2_portal_messages')->where('centre_id',$centre->id)->where('id',$message)->exists(),404);
  DB::table('mind2_portal_messages')->where('centre_id',$centre->id)->where('id',$message)->update(['status'=>'read','updated_at'=>now()]);return back();
 }
}
