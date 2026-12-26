<?php
namespace App\Http\Controllers\Mind2;
use App\Http\Controllers\Controller;
use App\Models\{CentreSite,CentreBranch,Client,AppointmentSlot,CommerceBookingIntent,TelephonePaymentAttempt,User,ServiceTariff,BranchIntegration};
use App\Services\{AppointmentAvailabilityService,AppointmentPricingService,CommerceBookingService,SlotGenerator,TelephonePaymentService};
use App\Services\Mind2\PublicCatalogue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Validation\ValidationException;
class NativeBookingController extends Controller{
 private function site(string $slug):CentreSite{return CentreSite::publiclyVisible()->with('centre')->where('slug',$slug)->firstOrFail();}
 private function client(Request $r,CentreSite $s):Client{
  abort_unless($r->user()&&$r->user()->is_active&&$r->user()->status==='active'&&!data_get($r->user()->metadata,'demo_account'),401);
  return Client::where('centre_id',$s->centre_id)->where('user_id',$r->user()->id)->where('status','active')->whereNull('merged_into_id')->firstOrFail();
 }
 private function owner(CentreSite $s,Client $c):string{return 'mind2:'.$s->id.':'.$c->id;}
 private function actor(CentreSite $s):User{return User::where('is_active',true)->where('status','active')->whereHas('roleAssignments',fn($q)=>$q->where('centre_id',$s->centre_id)->whereHas('role',fn($r)=>$r->where('slug','manager')->where('is_active',true)))->orderBy('id')->firstOrFail();}
 private function validateSelection(CentreSite $s,array $d,PublicCatalogue $cat):void{
  CentreBranch::where('centre_id',$s->centre_id)->where('is_active',true)->findOrFail($d['branch_id']);
  $topic=$cat->topic($s,(int)$d['topic_id']);
  abort_unless(in_array($d['mode'],$topic->allowed_modes?:['in_person'],true),422);
  abort_unless($cat->counselorRows($s,(int)$topic->id,null,$d['mode'])->whereKey($d['counselor_id'])->whereHas('roleAssignments',fn($q)=>$q->where('centre_id',$s->centre_id)->where(fn($b)=>$b->whereNull('branch_id')->orWhere('branch_id',$d['branch_id']))->whereHas('role',fn($r)=>$r->where('slug','counselor')->where('is_active',true)))->exists(),404);
 }
 private function rules():array{return ['branch_id'=>'required|integer|min:1','topic_id'=>'required|integer|min:1','counselor_id'=>'required|integer|min:1','mode'=>'required|in:phone,online,in_person'];}
 private function slotQuery(CentreSite $s,array $d){return AppointmentSlot::where('centre_id',$s->centre_id)->where('branch_id',$d['branch_id'])->where('topic_id',$d['topic_id'])->where('counselor_id',$d['counselor_id'])->where('mode',$d['mode'])->where('starts_at','>',now());}
 public function slots(Request $r,string $slug,PublicCatalogue $cat,SlotGenerator $generator,AppointmentAvailabilityService $availability,AppointmentPricingService $pricing){
  $s=$this->site($slug);
  $d=$r->validate($this->rules()+['from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from']);
  $this->validateSelection($s,$d,$cat);
  $from=\Carbon\CarbonImmutable::parse($d['from']);$to=\Carbon\CarbonImmutable::parse($d['to']);abort_if($from->diffInDays($to)>14||$from->lt(today()->subDay())||$to->gt(today()->addDays(90)),422);
  // Generation is a bounded authenticated operation; anonymous visitors see materialized slots only.
  if($r->user()&&!$s->centre->is_demo){$this->client($r,$s);$generator->generate($s->centre_id,$d['branch_id'],$d['topic_id'],$d['counselor_id'],$d['from'],$d['to'],$d['mode']);}
  $slots=$this->slotQuery($s,$d)->where('status','available')->whereColumn('booked_count','<','capacity')->whereDate('slot_date','>=',$d['from'])->whereDate('slot_date','<=',$d['to'])->with('topic')->orderBy('starts_at')->limit(250)->get();
  $public=[];foreach($slots as $slot){
   try{$availability->assertBookable($slot,null);}catch(ValidationException $e){continue;}
   $tariff=ServiceTariff::effectiveOn($slot->slot_date->toDateString())->where('centre_id',$slot->centre_id)->where('topic_id',$slot->topic_id)->where(fn($q)=>$q->whereNull('branch_id')->orWhere('branch_id',$slot->branch_id))->where(fn($q)=>$q->whereNull('counselor_id')->orWhere('counselor_id',$slot->counselor_id))->orderByRaw('counselor_id IS NULL')->orderByRaw('branch_id IS NULL')->orderByDesc('version')->first();
   $quote=$pricing->quote($slot,null,0,$tariff?->price);$public[]=['id'=>$slot->id,'start'=>$slot->starts_at->toIso8601String(),'end'=>$slot->ends_at->toIso8601String(),'amount'=>$quote['final_price'],'currency'=>$tariff?->currency??'IRR'];
  }
  return response()->json(['data'=>$public])->header('Cache-Control','no-store');
 }
 private function intent(CentreSite $s,Client $c,string $id):CommerceBookingIntent{return CommerceBookingIntent::where('centre_id',$s->centre_id)->where('client_id',$c->id)->where('wordpress_user_id',$this->owner($s,$c))->where('metadata->native_site_id',$s->id)->where('public_id',$id)->firstOrFail();}
 private function payload(CommerceBookingIntent $intent):array{
  $a=$intent->appointment()->with(['branch','topic','counselor'])->firstOrFail();$attempt=TelephonePaymentAttempt::where('intent_id',$intent->id)->first();
  return ['id'=>$intent->public_id,'status'=>$attempt?->status??($intent->status==='pending'&&$intent->expires_at->isPast()?'expired':$intent->status),'appointmentStatus'=>$a->status,'paymentStatus'=>$a->payment_status,'mode'=>$a->mode,'amount'=>(int)$intent->amount,'currency'=>$intent->currency,'expiresAt'=>$intent->expires_at->toIso8601String(),'start'=>$a->starts_at->toIso8601String(),'end'=>$a->ends_at->toIso8601String(),'branch'=>$a->branch?->name,'phone'=>$a->branch?->phone,'topic'=>$a->topic?->name,'counselor'=>$a->counselor?->display_name,'number'=>$a->appointment_number,'reference'=>$attempt?->status==='paid'?$attempt->bank_reference:null];
 }
 public function hold(Request $r,string $slug,PublicCatalogue $cat,CommerceBookingService $booking){
  $s=$this->site($slug);abort_if($s->centre->is_demo,403);$client=$this->client($r,$s);$d=$r->validate($this->rules()+['slot_id'=>'required|integer|min:1']);
  $this->validateSelection($s,$d,$cat);
  abort_unless(BranchIntegration::where('centre_id',$s->centre_id)->where('branch_id',$d['branch_id'])->where('category','payment')->where('driver','zarinpal')->where('is_active',true)->exists(),422,'درگاه پرداخت شعبه فعال نیست.');
  $owner=$this->owner($s,$client);
  $intent=Cache::lock('mind2:hold:'.$owner,30)->block(5,function()use($s,$client,$d,$booking,$owner){
   $existing=CommerceBookingIntent::where('centre_id',$s->centre_id)->where('client_id',$client->id)->where('wordpress_user_id',$owner)->where('slot_id',$d['slot_id'])->where('status','pending')->where('expires_at','>',now())->first();
   if($existing)return $existing;
   $slot=$this->slotQuery($s,$d)->findOrFail($d['slot_id']);return $booking->create($s->centre,$client,$slot,$this->actor($s),$owner,null,true,$s->id);
  });
  return response()->json($this->payload($intent),201)->header('Cache-Control','no-store');
 }
 public function checkout(Request $r,string $slug,string $booking,TelephonePaymentService $payment){
  $s=$this->site($slug);abort_if($s->centre->is_demo,403);$c=$this->client($r,$s);$intent=$this->intent($s,$c,$booking);
  $domain=$r->attributes->get('mind2.external_credential')?->domain;
  $return=$domain?'https://'.$domain.'/book':rtrim((string)config('app.url'),'/').route('mind2.site.book',['slug'=>$s->slug],false);
  return response()->json($payment->checkout($s->centre,$intent,$this->owner($s,$c),$return,$s,$domain))->header('Cache-Control','no-store');
 }
 public function receipt(Request $r,string $slug,string $booking){$s=$this->site($slug);return response()->json($this->payload($this->intent($s,$this->client($r,$s),$booking)))->header('Cache-Control','private, no-store');}
}
