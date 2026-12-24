<?php
namespace App\Http\Controllers;
use App\Models\{AuthSmsChallenge,AuthSmsSetting,User};
use App\Rules\IranianMobile;
use App\Services\{AuthSmsService,AuthSmsScope,AuthOtpDiagnostics};
use App\Support\PhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Cache,DB,Log,RateLimiter};
use Illuminate\Validation\ValidationException;
final class AuthOtpController extends Controller {
    public function send(Request $request,AuthSmsService $sms) {
        $request->headers->set('Accept','application/json');
        $request->merge(['phone'=>PhoneNormalizer::normalize((string)$request->input('phone'))]);
        $data=$request->validate(['phone'=>['required',new IranianMobile],'centre_id'=>'nullable|integer','channel'=>'nullable|in:sms,eitaa']);$phone=$data['phone'];
        if($target=$request->session()->get('mind2.registration_centre')) $data['centre_id']=(int)$target;
        $stage='identity';$challenge=null;
        AuthOtpDiagnostics::record($phone,'processing',$stage,null);
        try {
            $decision=AuthSmsScope::decision($phone,isset($data['centre_id'])?(int)$data['centre_id']:null);
            $settings=$decision['settings'];
            $stage='policy';
            if(!$settings?->ready())return $this->unavailable($phone,$decision['reason'],null,$stage);
            $subject=$decision['user']?->id;
            $stage='quota';
            $quota=Cache::lock('auth-otp-quota:'.$phone,10)->get(function()use($phone){
                $key='auth-otp-send:'.$phone; $daily='auth-otp-day:'.$phone;
                if(RateLimiter::tooManyAttempts($key,1)) return ['message'=>'برای ارسال مجدد کمی صبر کنید.','retry_after'=>RateLimiter::availableIn($key)];
                if(RateLimiter::tooManyAttempts($daily,10)) return ['message'=>'سقف ارسال روزانه تکمیل شده است.','retry_after'=>RateLimiter::availableIn($daily)];
                RateLimiter::hit($key,60); RateLimiter::hit($daily,86400); return [];
            });
            if($quota===false || $quota!==[]) {
                AuthOtpDiagnostics::record($phone,'rate_limited','quota',null);
                return response()->json($quota?:['message'=>'درخواست دیگری در حال پردازش است.','retry_after'=>5],429);
            }
            $stage='session_cleanup';
            $old=$request->session()->pull('auth_otp_token');
            $request->session()->forget('auth_otp_verified');
            if($old) AuthSmsChallenge::where('token',$old)->whereIn('status',['sending','sent','verified'])->update(['status'=>'cancelled','digest'=>null]);
            $prefer=($data['channel']??null)==='eitaa';
            if(!isset($data['channel'])){try{$prefer=(bool)(\App\Services\Messengers\EitaaDelivery::account(null)?->preferences['automatic']??false);}catch(\Throwable){$prefer=false;}}
            $challenge=$sms->issue($settings,$phone,$subject,false,$stage,$prefer);
            $stage='session_save';
            $request->session()->put('auth_otp_token',$challenge->token);
            AuthOtpDiagnostics::record($phone,'sent','session_save',null);
            return response()->json(['message'=>$challenge->messenger_guard?'کد تأیید در ایتا ارسال شد.':'کد تأیید با پیامک ارسال شد.','expires_in'=>300,'retry_after'=>60]);
        } catch (\Throwable $e) {
            // Never retry the provider automatically: it may have accepted the request.
            // No usable session token is returned for a failed challenge.
            if($challenge){
                try{$challenge->update(['status'=>'failed','digest'=>null]);}catch(\Throwable){/* database may be unavailable */}
                try{$request->session()->forget('auth_otp_token');}catch(\Throwable){/* session may be unavailable */}
            }
            return $this->unavailable($phone,'send_exception',60,$stage,$e);
        }
    }
    private function unavailable(string $phone,string $reason,?int $retry=null,?string $stage=null,?\Throwable $e=null) {
        $ref=bin2hex(random_bytes(6));
        $context=['reference'=>$ref,'reason'=>$reason];
        if($stage!==null)$context['stage']=$stage;
        if($e!==null){
            // Do not record exception messages, trace arguments, SQL bindings, phone, code, or API key.
            $context['exception_type']=get_class($e);$context['file']=basename($e->getFile());$context['line']=$e->getLine();
        }
        AuthOtpDiagnostics::record($phone,$reason,$stage??'unknown',$ref,$e);
        Log::warning('auth_otp.send_rejected',$context);
        return response()->json(['message'=>'در حال حاضر ارسال کد تأیید امکان‌پذیر نیست. دوباره تلاش کنید یا با رمز عبور وارد شوید.','reference'=>$ref,'retry_after'=>$retry],503);
    }
    public function verify(Request $request,AuthController $auth) {
        $request->headers->set('Accept','application/json');
        $request->merge(['code'=>PhoneNormalizer::normalizeDigits((string)$request->input('code'))]);
        $code=$request->validate(['code'=>'required|regex:/^[0-9]{6}$/'])['code'];
        $token=$request->session()->get('auth_otp_token');
        $result=DB::transaction(function()use($token,$code){
            // Lock settings before the challenge, in the same order used by policy updates.
            $snapshot=$token?AuthSmsChallenge::where('token',$token)->first():null;
            if(!$snapshot || !$snapshot->setting_id)return null;
            $current=AuthSmsSetting::whereKey($snapshot->setting_id)->lockForUpdate()->first();
            $row=AuthSmsChallenge::whereKey($snapshot->id)->lockForUpdate()->first();
            if(!$current || !$row || $row->status!=='sent' || $row->revision!==$current->revision || !$row->expires_at->isFuture() || $row->attempts>=5)return null;
            $decision=AuthSmsScope::decision($row->phone,$row->centre_id?(int)$row->centre_id:null);
            $settings=$decision['settings'];$subject=$decision['user']?->id;
            if(!$settings?->ready() || (int)$settings->id!==(int)$current->id || $settings->revision!==$current->revision || (string)$subject!==(string)$row->subject_user_id)return null;
            if($row->messenger_guard&&!\App\Services\Messengers\EitaaDelivery::validGuard($row->messenger_guard,$decision['user']))return null;
            $row->attempts++;
            if(!hash_equals((string)$row->digest,AuthSmsService::digest($token,$code))){
                if($row->attempts>=5){$row->status='locked';$row->digest=null;} $row->save(); return null;
            }
            $row->digest=null;$row->status='verified';$row->save();return $row;
        });
        if(!$result) throw ValidationException::withMessages(['code'=>'کد نامعتبر، منقضی یا مصرف‌شده است. در صورت نیاز کد جدید بگیرید.']);
        $decision=AuthSmsScope::decision($result->phone,$result->centre_id?(int)$result->centre_id:null);
        $user=$decision['user'];$settings=$decision['settings'];
        if(!$settings?->ready() || (int)$settings->id!==(int)$result->setting_id || $settings->revision!==$result->revision || (string)$user?->id!==(string)$result->subject_user_id){$result->update(['status'=>'consumed']);throw ValidationException::withMessages(['code'=>'تنظیمات یا حساب تغییر کرده است. دوباره تلاش کنید.']);}
        if($result->messenger_guard&&!\App\Services\Messengers\EitaaDelivery::validGuard($result->messenger_guard,$user)){$result->update(['status'=>'consumed']);throw ValidationException::withMessages(['code'=>'پیوند ایتا تغییر کرده است. دوباره تلاش کنید.']);}
        if(!$user){
            if(!$settings->registration_enabled || AuthSmsScope::identity($result->phone)['reason']!=='not_found'){
                $result->update(['status'=>'consumed']); $request->session()->forget('auth_otp_token');
                throw ValidationException::withMessages(['code'=>'ورود یا ثبت‌نام با این شماره امکان‌پذیر نیست. شماره را بررسی کنید یا با رمز عبور وارد شوید.']);
            }
            $request->session()->put('auth_otp_verified',$token);
            return response()->json(['redirect'=>route('register')]);
        }
        $result->update(['status'=>'consumed']); $request->session()->forget(['auth_otp_token','auth_otp_verified']);
        if(!$user->is_active || $user->status!=='active' || !$user->roleAssignments()->whereHas('role',fn($q)=>$q->where('is_active',true))->exists()) throw ValidationException::withMessages(['code'=>'ورود به این حساب در حال حاضر امکان‌پذیر نیست.']);
        Auth::login($user);
        return response()->json(['redirect'=>$auth->finishLogin($request)->getTargetUrl()]);
    }
    public static function verifiedRegistration(Request $request): ?AuthSmsChallenge {
        $token=$request->session()->get('auth_otp_verified');
        $row=$token?AuthSmsChallenge::where('token',$token)->whereNull('subject_user_id')->whereNotNull('centre_id')->where('status','verified')->where('expires_at','>',now())->first():null;
        if(!$row || AuthSmsScope::identity($row->phone)['reason']!=='not_found')return null;
        $settings=AuthSmsScope::resolve($row->phone,(int)$row->centre_id);
        if(!$settings?->ready() || !$settings->registration_enabled || (int)$settings->id!==(int)$row->setting_id || $settings->revision!==$row->revision)return null;
        return $row;
    }
}

