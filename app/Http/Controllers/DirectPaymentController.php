<?php
namespace App\Http\Controllers;
use App\Models\{Appointment,DirectPaymentLink,CentreIntegration,User};
use App\Services\{DirectGatewayService,PaymentLedgerService,AppointmentBookingService};
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class DirectPaymentController extends Controller {
 public function index(Request $r){
    abort_unless($r->user()->hasPermission('payments.create'),403);$r->validate(['q'=>'nullable|string|max:100']);$centre=$r->user()->centre_id;
    $links=DirectPaymentLink::with('appointment')->when(!$r->user()->isSuperAdmin(),fn($q)=>$q->where('centre_id',$centre))->latest()->paginate(25);
    $appointments=Appointment::with('client.user')->when(!$r->user()->isSuperAdmin(),fn($q)=>$q->where('centre_id',$centre))->where('balance_amount','>',0)->where('starts_at','>',now())->whereNotIn('status',['cancelled','completed','no_show'])
        ->when($r->filled('q'),fn($q)=>$q->where(fn($x)=>$x->where('appointment_number','like','%'.$r->input('q').'%')->orWhereHas('client.user',fn($u)=>$u->where('first_name','like','%'.$r->input('q').'%')->orWhere('last_name','like','%'.$r->input('q').'%'))))->orderBy('starts_at')->limit(100)->get();
    return view('payments.links',compact('links','appointments'));
 }
 public function create(Request $r){abort_unless($r->user()->hasPermission('payments.create'),403);$d=$r->validate(['appointment_id'=>'required|integer','gateway'=>'required|in:zarinpal,mellat,pasargad']);$a=Appointment::findOrFail($d['appointment_id']);abort_unless($r->user()->isSuperAdmin()||(int)$r->user()->centre_id===(int)$a->centre_id,403);
    $link=DB::transaction(function()use($a,$r,$d){$a=Appointment::whereKey($a->id)->lockForUpdate()->firstOrFail();abort_if(in_array($a->status,['cancelled','completed','no_show'],true)||$a->starts_at->isPast(),422,'این نوبت قابل پرداخت آنلاین نیست.');app(PaymentLedgerService::class)->recalculateAppointment($a);$a->refresh();abort_if($a->balance_amount<1,422,'این نوبت مانده قابل پرداخت ندارد.');abort_unless(in_array($a->currency,['IRR','IRT','TOMAN'],true),422,'واحد پول نوبت برای این درگاه پشتیبانی نمی‌شود.');abort_unless(app(\App\Services\ActiveIntegration::class)->forDriver((int)$a->centre_id,$d['gateway'])!==null,422,'درگاه این مرکز فعال نیست.');
        $old=DirectPaymentLink::where('appointment_id',$a->id)->whereIn('status',['created','pending','requesting'])->where('expires_at','>',now())->first();if($old)return $old;
        return DirectPaymentLink::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$a->centre_id,'appointment_id'=>$a->id,'created_by'=>$r->user()->id,'gateway'=>$d['gateway'],'status'=>'created','amount'=>$a->balance_amount,'currency'=>$a->currency,'amount_rial'=>$a->balance_amount*($a->currency==='IRR'?1:10),'expires_at'=>now()->addMinutes(30)]);
    });return redirect()->route('direct-payments.show',$link);
 }
 public function show(DirectPaymentLink $link){return response()->view('payments.checkout',compact('link'))->header('Cache-Control','private,no-store')->header('Referrer-Policy','no-referrer');}
 public function start(Request $r,DirectPaymentLink $link,DirectGatewayService $gateway){
    $link=DB::transaction(function()use($link){$l=DirectPaymentLink::whereKey($link->id)->lockForUpdate()->firstOrFail();if($l->status==='requesting'&&$l->updated_at->lt(now()->subMinutes(2)))$l->update(['status'=>'created']);abort_if(!in_array($l->status,['created','pending'],true)||$l->expires_at->isPast(),422,'مهلت یا وضعیت لینک برای شروع پرداخت معتبر نیست.');$a=Appointment::whereKey($l->appointment_id)->lockForUpdate()->firstOrFail();abort_if($a->status==='cancelled'||$a->starts_at->isPast()||(int)$a->balance_amount!==(int)$l->amount||$a->currency!==$l->currency,422,'مانده یا وضعیت نوبت تغییر کرده است.');if(!$l->authority)$l->update(['status'=>'requesting']);return $l;});
    try{if($link->authority)$result=['authority'=>$link->authority,'url'=>$link->gateway==='zarinpal'?'https://payment.zarinpal.com/pg/StartPay/'.$link->authority:($link->gateway==='pasargad'?'https://pep.shaparak.ir/dorsa1/'.$link->authority:'https://bpm.shaparak.ir/pgwchannel/startpay.mellat'),'method'=>in_array($link->gateway,['zarinpal','pasargad'],true)?'GET':'POST'];else{$result=$gateway->request($link);$link->update(['authority'=>$result['authority'],'status'=>'pending','last_error'=>null]);}if($result['method']==='GET')return redirect()->away($result['url']);return view('payments.bank-redirect',compact('result'));}
    catch(\Throwable $e){$link->update(['status'=>$link->authority?'pending':'created','last_error'=>'ارتباط با درگاه ناموفق بود.']);report($e);return redirect()->route('direct-payments.show',$link)->withErrors(['payment'=>'ارتباط با درگاه ناموفق بود؛ دوباره تلاش کنید.']);}
 }
 public function callback(Request $r,DirectPaymentLink $link,DirectGatewayService $gateway){
    if(in_array($link->status,['paid','paid_review'],true))return redirect()->route('direct-payments.show',$link);
    $r->validate(['Authority'=>'nullable|string|max:200','Status'=>'nullable|string|max:10','RefId'=>'nullable|string|max:200','SaleOrderId'=>'nullable|numeric','SaleReferenceId'=>'nullable|numeric','ResCode'=>'nullable|string|max:10','invoiceId'=>'nullable|string|max:100','status'=>'nullable|string|max:30','referenceNumber'=>'nullable|string|max:160','trackId'=>'nullable|string|max:160']);
    try{$ref=$link->status==='verified'&&$link->bank_reference?$link->bank_reference:$gateway->verify($link,$r->only(['Authority','Status','RefId','SaleOrderId','SaleReferenceId','ResCode','invoiceId','status','referenceNumber','trackId']));
        DB::transaction(function()use($link,$ref){$l=DirectPaymentLink::whereKey($link->id)->lockForUpdate()->firstOrFail();if(in_array($l->status,['paid','paid_review'],true))return;$a=Appointment::whereKey($l->appointment_id)->lockForUpdate()->firstOrFail();$l->update(['bank_reference'=>$ref,'verified_at'=>now(),'status'=>'verified']);});
        DB::transaction(function()use($link){$l=DirectPaymentLink::whereKey($link->id)->lockForUpdate()->firstOrFail();if(in_array($l->status,['paid','paid_review'],true))return;$a=Appointment::whereKey($l->appointment_id)->lockForUpdate()->firstOrFail();app(PaymentLedgerService::class)->recalculateAppointment($a);$a->refresh();
            if((int)$a->balance_amount<(int)$l->amount||$a->currency!==$l->currency){$l->update(['status'=>'paid_review','last_error'=>'وجه تأیید شده است؛ به دلیل تغییر مانده، ثبت حسابداری نیازمند تطبیق مسئول مالی است.']);return;}
            $actor=User::findOrFail($l->created_by);$transaction=app(PaymentLedgerService::class)->postExternalPayment($a,$actor,(int)$l->amount,$l->gateway.':'.$l->bank_reference,'direct-'.$l->public_id,['gateway'=>$l->gateway,'link'=>$l->public_id]);
            $late=$l->expires_at->isPast()||$a->status==='cancelled'||$a->starts_at->isPast();if(!$late&&$a->status==='pending')app(AppointmentBookingService::class)->transition($a,'confirmed',$actor->id,'تأیید پرداخت مستقیم');
            $l->update(['status'=>$late?'paid_review':'paid','payment_transaction_id'=>$transaction->id,'last_error'=>$late?'وجه ثبت شد؛ وضعیت نوبت به بررسی مرکز نیاز دارد.':null]);
        });
    }catch(\Throwable $e){report($e);$link->refresh();if(!in_array($link->status,['paid','paid_review','verified'],true))$link->update(['last_error'=>'پرداخت هنوز توسط سامانه تأیید نشده است؛ در صورت کسر وجه با مرکز پیگیری کنید.']);}
    return redirect()->route('direct-payments.show',$link);
 }
}
