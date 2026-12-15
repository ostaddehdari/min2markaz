<?php

namespace App\Services;

use App\Models\SmsMessage;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SmsProviderService
{
    public function send(SmsMessage $message): void
    {
        // A branch's generated SMS driver is a fallback for explicitly enabled telephone events.
        // A staff member's explicit SMS selection remains SMS.
        $telephone=in_array($message->type,['telephone_booking_client','telephone_booking_reminder','telephone_booking_branch','telephone_booking_cancelled'],true);
        if(((!$message->delivery_driver&&!$message->branch_id)||$telephone)&&isset(\App\Services\Messengers\MessageTemplates::CENTRE_EVENTS[$message->type])&&\App\Services\Messengers\EitaaDelivery::enabled((int)$message->centre_id,$message->type)){
            try{
                $identity=AuthSmsScope::identity($message->phone_number);$user=$identity['user'];
                if($user&&($message->type==='telephone_booking_branch'||!$message->client_id||\App\Models\Client::whereKey($message->client_id)->where('centre_id',$message->centre_id)->where('user_id',$user->id)->exists())&&app(\App\Services\Messengers\EitaaDelivery::class)->deliver((int)$message->centre_id,$message->type,$user,str_starts_with($message->type,'voip_')?'یک تماس مشاوره نیازمند پیگیری است. برای جزئیات به داشبورد انشا مراجعه کنید.':$message->body)){
                    $message->update(['status'=>'sent','sent_at'=>now(),'delivery_driver'=>'eitaa','last_error'=>null]);return;
                }
            }catch(\Throwable){} // The existing SMS path remains the fallback.
        }
        $integration=$message->branch_id
            ? \App\Models\BranchIntegration::where('centre_id',$message->centre_id)
                ->where('branch_id',$message->branch_id)->where('category','sms')->where('is_active',true)->first()
            : app(ActiveIntegration::class)->selected((int)$message->centre_id,'sms');
        if($message->branch_id && (!$integration || $integration->driver !== $message->delivery_driver))
            throw new RuntimeException('مرکز پیامکی این شعبه فعال نیست؛ انتخاب سرویس مرکز جایگزین نمی‌شود.');
        $template=\App\Models\CentreSmsPattern::where('centre_id',$message->centre_id)
            ->where('purpose',$message->type)->whereNotIn('purpose',['otp','custom'])->where('is_active',true)
            ->with('account')->first();
        if($template){
            $account=$template->account;
            if(!$account || (int)$account->centre_id!==(int)$message->centre_id || !$account->is_active)
                throw new RuntimeException('حساب قالب پیام فعال نیست.');
            if($message->branch_id && $integration->driver!==$account->driver)
                throw new RuntimeException('ارائه‌دهنده قالب پیام با اتصال شعبه یکسان نیست.');
            if(!$message->branch_id && $message->delivery_driver && $message->delivery_driver!==$account->driver)
                throw new RuntimeException('ارائه‌دهنده قالب با سرویس ثبت‌شده پیام تفاوت دارد.');
            $settings=new \App\Models\AuthSmsSetting;
            $settings->fill(['driver'=>$account->driver,'api_key'=>$message->branch_id?$integration->secret('api_key'):$account->api_key,
                'sender'=>$message->branch_id?data_get($integration->settings,'sender'):$account->sender,
                'pattern'=>$template->pattern,'variable'=>$template->variable,'send_enabled'=>true,'login_enabled'=>true]);
            $id=app(AuthSmsService::class)->send($settings,\App\Support\PhoneNormalizer::normalize($message->phone_number),$message->body);
            $message->update(['status'=>'sent','sent_at'=>now(),'provider_message_id'=>$id,'last_error'=>null]);
            return;
        }
        if(!$integration || ($message->delivery_driver && $message->delivery_driver!==$integration->driver))
            throw new RuntimeException('Provider پیامک این مرکز/شعبه فعال نیست.');
        $account=$integration instanceof \App\Models\CentreSmsAccount;
        $key=(string)($account?$integration->api_key:$integration->secret('api_key'));
        $sender=$account?$integration->sender:data_get($integration->settings,'sender');
        $id=$this->sendPlain($integration->driver,$key,$sender,$message->phone_number,$message->body);
        $message->update(['status'=>'sent','sent_at'=>now(),'provider_message_id'=>$id,'last_error'=>null]);
    }
    public function sendPlain(string $driver,string $key,?string $sender,string $phone,string $body): ?string
    {
        if($key==='')throw new RuntimeException('کلید سرویس پیامک ثبت نشده است.');
        $phone=\App\Support\PhoneNormalizer::normalize($phone);
        if(!preg_match('/^09[0-9]{9}$/D',$phone))throw new RuntimeException('شماره گیرنده معتبر نیست.');
        try {
        $adapter=\App\Services\IntegrationCatalog::get($driver)['adapter']??null;
        if($adapter==='kavenegar') {
            $response=Http::asForm()->withOptions(['allow_redirects'=>false])->timeout(20)->post('https://api.kavenegar.com/v1/'.rawurlencode($key).'/sms/send.json',[
                'receptor'=>$phone,'message'=>$body,'sender'=>$sender,
            ])->throw();
            if((int)data_get($response->json(),'return.status')!==200)throw new RuntimeException('پیامک پذیرفته نشد.');
            $id=(string)data_get($response->json(),'entries.0.messageid','');
        } elseif($adapter==='ippanel') {
            if(!$sender)throw new RuntimeException('شماره ارسال‌کننده IPPanel تعریف نشده است.');
            $phone=preg_replace('/^0/', '+98', $phone);
            if(!str_starts_with($sender,'+'))$sender=str_starts_with($sender,'98')?'+'.$sender:'+98'.$sender;
            $response=Http::withHeaders(['Authorization'=>$key])->acceptJson()->withOptions(['allow_redirects'=>false])->timeout(20)->post('https://edge.ippanel.com/v1/api/send',[
                'sending_type'=>'webservice','from_number'=>$sender,'message'=>$body,'params'=>['recipients'=>[$phone]],
            ])->throw();
            if(data_get($response->json(),'meta.status')!==true)throw new RuntimeException('پاسخ IPPanel ارسال موفق را تأیید نکرد.');
            $id=(string)(data_get($response->json(),'data.message_outbox_id')??data_get($response->json(),'data.bulk_id')??'');
        } else throw new RuntimeException('برای ارائه‌دهنده انتخابی آداپتور ارسال واقعی وجود ندارد.');
        return $id!==''?substr($id,0,128):null;
        } catch (\Throwable) {throw new RuntimeException('ارسال پیامک توسط ارائه‌دهنده تأیید نشد.');}
    }

    public function sendDue(int $limit=100): array
    {
        $result=['sent'=>0,'failed'=>0];
        SmsMessage::where('status','queued')->where(fn($q)=>$q->whereNull('scheduled_for')->orWhere('scheduled_for','<=',now()))->orderBy('id')->limit($limit)->get()->each(function($message)use(&$result){
            $message->increment('attempts');$message->update(['last_attempt_at'=>now()]);
            try{$this->send($message);$result['sent']++;}catch(\Throwable $e){
                if($message->branch_id){
                    $message->update(['status'=>'failed_review','last_error'=>'وضعیت ارسال شعبه نامشخص است؛ پیش از ارسال مجدد بررسی شود.']);
                    report(new RuntimeException('Branch SMS requires delivery review; message ID '.$message->id));
                }else{
                    $message->update(['status'=>$message->attempts>=3?'failed':'queued','last_error'=>mb_substr($e->getMessage(),0,2000)]);
                    report($e);
                }
                $result['failed']++;
            }
        });
        return $result;
    }
}
