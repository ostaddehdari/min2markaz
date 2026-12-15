<?php
namespace App\Http\Controllers;
use App\Models\{MessengerAccount,MessengerBinding,User};
use App\Services\{AuthSmsScope,AuthSmsService};
use App\Services\Messengers\EitaaDelivery;
use App\Support\PhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,RateLimiter};
final class EitaaBindingController extends Controller {
 private function actor(Request $r):User {abort_if($r->session()->has('impersonator_id'),403);$u=User::findOrFail($r->user()->id);abort_unless($u->isActive(),403);return $u;}
 public function index(Request $r){$u=$this->actor($r);$accounts=MessengerAccount::where('provider','eitaa')->get()->filter(fn($a)=>EitaaDelivery::belongs($u,$a->centre_id)&&(($a->status==='connected'&&!empty($a->preferences['events']))||MessengerBinding::where('messenger_account_id',$a->id)->where('user_id',$u->id)->exists()));$rows=$accounts->map(fn($a)=>['id'=>$a->id,'name'=>$a->centre_id?\App\Models\Centre::find($a->centre_id)?->name:'ورود سراسری انشا','linked'=>(bool)EitaaDelivery::binding($a,$u),'can_start'=>$a->status==='connected'&&!empty($a->preferences['events']),'has_binding'=>MessengerBinding::where('messenger_account_id',$a->id)->where('user_id',$u->id)->exists()]);$pending=$r->session()->get('eitaa_link');return response()->view('messengers.link',compact('rows','pending'))->header('Cache-Control','private, no-store');}
 public function action(Request $r,EitaaDelivery $delivery,AuthSmsService $sms){
  $u=$this->actor($r);$id=(int)$r->input('account_id');$step=$r->input('step');$key='eitaa-link:'.$u->id;
  if(RateLimiter::tooManyAttempts($key,12))return back()->with('link_error','کمی صبر کنید و دوباره تلاش کنید.');RateLimiter::hit($key,300);
  $phone=PhoneNormalizer::normalize($u->phone);$identity=AuthSmsScope::identity($phone);
  abort_unless((int)($identity['user']?->id??0)===(int)$u->id,403);
  try{$message=DB::transaction(function()use($r,$u,$id,$step,$phone,$delivery,$sms,$key){
   $a=MessengerAccount::where('provider','eitaa')->whereKey($id)->lockForUpdate()->firstOrFail();abort_unless(EitaaDelivery::belongs($u,$a->centre_id),403);
   if($step==='remove'){MessengerBinding::where('messenger_account_id',$id)->where('user_id',$u->id)->delete();$r->session()->forget('eitaa_link');return 'پیوند ایتا لغو شد.';}
   if($a->status!=='connected'||!$a->auth_session||empty($a->preferences['events']))throw new \RuntimeException;
   $finger=EitaaDelivery::fingerprint($a);$p=$r->session()->get('eitaa_link');
   if($step==='start'){
    if(!$r->boolean('consent')||RateLimiter::tooManyAttempts($key.':send',1))throw new \RuntimeException;
    RateLimiter::hit($key.':send',60);$r->session()->forget('eitaa_link');$s=AuthSmsScope::resolve($phone);if(!$s?->ready())throw new \RuntimeException;
    $code=(string)random_int(100000,999999);$sms->send($s,$phone,$code);$this->store($r,$id,$u->id,$phone,$finger,'sms',$code);return 'کد پیوند پیامک شد.';
   }
   if($step!=='verify'||!$p||$p['id']!==$id||$p['uid']!==$u->id||$p['phone']!==$phone||$p['sender']!==$finger||$p['expires']<=time()||$p['attempts']>=5)throw new \RuntimeException;
   $code=PhoneNormalizer::normalizeDigits(is_string($r->input('proof'))?$r->input('proof'):'');$p['attempts']++;$r->session()->put('eitaa_link',$p);
   if(!hash_equals($p['digest'],AuthSmsService::digest($p['nonce'],$code)))throw new \RuntimeException;
   $r->session()->forget('eitaa_link');
   if($p['stage']==='sms'){$peer=$delivery->peer($a,$phone);if(!$peer)throw new \RuntimeException;$code=(string)random_int(100000,999999);$delivery->raw($a,$peer,"کد پیوند حساب شما در انشا: $code");$this->store($r,$id,$u->id,$phone,$finger,'eitaa',$code,$peer);return 'کد پیوند به گفت‌وگوی خصوصی ایتا ارسال شد.';}
   $peer=$delivery->peer($a,$phone);if(!$peer||$peer['id']!==$p['peer']['id'])throw new \RuntimeException;
   MessengerBinding::updateOrCreate(['messenger_account_id'=>$id,'user_id'=>$u->id],['phone'=>$phone,'sender_digest'=>$finger,'peer'=>$peer,'expires_at'=>now()->addDays(30)]);return 'پیوند ایتا تأیید شد.';
  });return back()->with('link_success',$message);}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){throw $e;}catch(\Throwable){return back()->with('link_error','پیوند انجام نشد. کد، اعتبار اتصال و شماره را بررسی کنید و دوباره تلاش کنید.');}
 }
 private function store(Request $r,int $id,int $uid,string $phone,string $sender,string $stage,#[\SensitiveParameter] string $code,?array $peer=null):void{$nonce=bin2hex(random_bytes(32));$r->session()->put('eitaa_link',['id'=>$id,'uid'=>$uid,'phone'=>$phone,'sender'=>$sender,'stage'=>$stage,'nonce'=>$nonce,'digest'=>AuthSmsService::digest($nonce,$code),'attempts'=>0,'expires'=>time()+300,'peer'=>$peer]);}
}
