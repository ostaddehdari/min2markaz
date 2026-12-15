<?php
namespace App\Services;
use App\Models\{AuthSmsSetting,AuthSmsChallenge};
use Illuminate\Support\Facades\Http;
use RuntimeException;
final class AuthSmsService {
    public static function supported(string $driver): bool {return in_array($driver,['sms_ippanel','sms_faraz','sms_kavenegar','sms_smsir'],true);}
    public static function validConfiguration(?string $driver,?string $key,?string $sender,?string $pattern,?string $variable): bool {
        if (!$driver || !self::supported($driver) || !filled($key) || !filled($pattern) || !filled($variable) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D',$variable)) return false;
        return match($driver){'sms_ippanel','sms_faraz'=>preg_match('/^\+?[0-9]{3,30}$/D',(string)$sender)===1,'sms_kavenegar'=>in_array($variable,['token'],true),'sms_smsir'=>ctype_digit($pattern) && (int)$pattern>0,default=>false};
    }
    public function send(AuthSmsSetting $settings,string $phone,string $code): ?string {
        if (!$settings->ready() || !preg_match('/^09[0-9]{9}$/D',$phone)) throw new RuntimeException('SMS unavailable');
        $driver=$settings->driver??'sms_ippanel';
        try {
            $http=Http::acceptJson()->connectTimeout(5)->timeout(12)->withOptions(['allow_redirects'=>false]);
            if(in_array($driver,['sms_ippanel','sms_faraz'],true)){
                $sender=$settings->sender; if(!str_starts_with($sender,'+')) $sender=str_starts_with($sender,'98')?'+'.$sender:'+98'.$sender;
                $response=$http->withHeaders(['Authorization'=>$settings->api_key])->asJson()->post('https://edge.ippanel.com/v1/api/send',[
                    'sending_type'=>'pattern','from_number'=>$sender,'code'=>$settings->pattern,'recipients'=>['+98'.substr($phone,1)],'params'=>[$settings->variable=>$code],
                ]);
                $ok=data_get($response->json(),'meta.status')===true;
                $id=data_get($response->json(),'data.message_outbox_ids.0')??data_get($response->json(),'data.message_outbox_id')??data_get($response->json(),'data.bulk_id');
            }elseif($driver==='sms_kavenegar'){
                $response=$http->asForm()->post('https://api.kavenegar.com/v1/'.rawurlencode($settings->api_key).'/verify/lookup.json',['receptor'=>$phone,'template'=>$settings->pattern,'token'=>$code]);
                $ok=(int)data_get($response->json(),'return.status')===200;$id=data_get($response->json(),'entries.0.messageid');
            }else{
                $response=$http->withHeaders(['X-API-KEY'=>$settings->api_key])->asJson()->post('https://api.sms.ir/v1/send/verify',['mobile'=>$phone,'templateId'=>(int)$settings->pattern,'parameters'=>[['name'=>$settings->variable,'value'=>$code]]]);
                $ok=(int)data_get($response->json(),'status')===1;$id=data_get($response->json(),'data.messageId');
            }
            if (!$response->successful() || !$ok) throw new RuntimeException('Rejected');
            return is_scalar($id)?substr((string)$id,0,128):null;
        } catch (\Throwable) {throw new RuntimeException('ارسال پیامک تأیید نشد. تنظیمات یا سرویس پیامکی را بررسی کنید.');}
    }
    /**
     * One issuance path for the dashboard test and actual login. Test rows are
     * permanently non-authenticating; only a real request receives a digest.
     * The caller binds real challenges to its own guest session after success.
     */
    public function issue(AuthSmsSetting $settings,string $phone,?int $subject,bool $test,string &$stage,bool $preferEitaa=false): AuthSmsChallenge {
        $stage='challenge_create';
        if (!$settings->ready()) throw new RuntimeException('SMS unavailable');
        $token=bin2hex(random_bytes(32));
        $code=(string)random_int(100000,999999);
        $row=AuthSmsChallenge::create([
            'token'=>$token,'phone'=>$phone,'digest'=>$test?null:self::digest($token,$code),
            'revision'=>$settings->revision,'centre_id'=>$settings->centre_id,'setting_id'=>$settings->id,
            'subject_user_id'=>$subject,'status'=>$test?'test_failed':'sending','delivery_status'=>'queued','send_attempts'=>0,
            'expires_at'=>$test?now():now()->addMinutes(5),
        ]);
        try {
            $stage='provider_send';
            $row->update(['send_attempts'=>1]);
            $guard=null;
            if(!$test&&$preferEitaa&&$subject&&($user=\App\Models\User::find($subject))) {
                try{$guard=app(\App\Services\Messengers\EitaaDelivery::class)->deliver(null,'otp',$user,$code);}catch(\Throwable){}
            }
            $id=$guard?null:$this->send($settings,$phone,$code);
            if($guard)$row->update(['messenger_guard'=>$guard]);
            $stage='challenge_save';
            $row->update(['status'=>$test?'test_sent':'sent','provider_id'=>$id,'delivery_status'=>'sent','expires_at'=>$test?now():now()->addMinutes(5)]);
            return $row;
        } catch (\Throwable $e) {
            try {$row->update(['status'=>$test?'test_failed':'failed','delivery_status'=>'failed','digest'=>null]);} catch (\Throwable) {}
            throw $e;
        }
    }
    public static function digest(string $token,string $code): string {return hash_hmac('sha256',$token.'|'.$code,(string)config('app.key'));}
}
