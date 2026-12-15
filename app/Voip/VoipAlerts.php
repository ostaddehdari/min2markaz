<?php
namespace App\Voip;

use App\Models\SmsMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Uses Ensha's real SMS queue. Never sends alerts for answered / abandoned calls. */
final class VoipAlerts
{
    public function prepare(object $lease, string $event): void
    {
        if (!in_array($event,['busy','no_answer'],true)) return;
        // Use the existing centre staff assignments. No separate VoIP counselor directory.
        $secretary=DB::table('user_role_centres as ur')
            ->join('roles as r','r.id','=','ur.role_id')
            ->join('users as u','u.id','=','ur.user_id')
            ->where('ur.centre_id',$lease->centre_id)->where('r.slug','secretary')
            ->where('u.is_active',true)->whereNull('u.deleted_at')
            ->select('u.phone as sms_mobile')->orderBy('u.id')->first();
        $advisor=DB::table('users')->where('centre_id',$lease->centre_id)
            ->where('id',$lease->advisor_user_id)->where('is_active',true)
            ->select('phone as sms_mobile')->first();
        $user=DB::table('users')->where('id',$lease->advisor_user_id)->first();
        $name=$user?->name ?: ('شناسه '.$lease->advisor_user_id);
        $time=CarbonImmutable::parse($lease->ring_started_at ?? $lease->created_at)
            ->setTimezone(config('ensha_voip.timezone'))->format('H:i');
        $caller=$lease->caller_phone ?: 'نامشخص';
        $appointment=(string)$lease->appointment_id;
        $centre=(int)$lease->centre_id;
        if ($secretary?->sms_mobile) {
            $body=$event==='busy'
                ? "مؤسسه انشا | پیگیری نوبت\nمراجعه‌کننده با شماره $caller در ساعت $time برای نوبت $name تماس گرفته، اما داخلی مشاور اشغال بوده است.\nاقدام لازم: وضعیت جلسه قبلی را بررسی کرده و برای زمان ادامه مشاوره با مراجعه‌کننده هماهنگ کنید.\nشناسه نوبت: $appointment"
                : "مؤسسه انشا | پیگیری فوری\nمراجعه‌کننده $caller در زمان نوبت خود با $name تماس گرفته، اما تماس بدون پاسخ مانده است.\nاقدام لازم: فوراً وضعیت مشاور را بررسی و زمان جبرانی یا اتصال مجدد را هماهنگ کنید.\nشناسه نوبت: $appointment";
            $this->record($centre,"$centre:$lease->call_id:$event:secretary",$secretary->sms_mobile,$body,
                $event==='busy'?'voip_busy_secretary':'voip_no_answer_secretary');
        }
        if ($event==='no_answer' && $advisor?->sms_mobile) {
            $body="مشاور محترم مؤسسه انشا\nزمان نوبت مشاوره شما فرا رسیده و تماس مراجعه‌کننده در ساعت $time بدون پاسخ مانده است.\nلطفاً در اولین فرصت وضعیت خود را بررسی و برای هماهنگی جلسه با منشی مؤسسه تماس بگیرید.\nشناسه نوبت: $appointment";
            $this->record($centre,"$centre:$lease->call_id:$event:advisor",$advisor->sms_mobile,$body,'voip_no_answer_advisor');
        }
    }

    private function record(int $centreId, string $key, string $number, string $body, string $type): void
    {
        $inserted=DB::table('voip_sms_outbox')->insertOrIgnore([
            'centre_id'=>$centreId,'event_key'=>$key,'recipient'=>$number,
            'body'=>$body,'status'=>'held','created_at'=>now(),'updated_at'=>now(),
        ]);
        if (!$inserted || !config('ensha_voip.enable_sms_dispatch')) return;
        // No appointment_id: Ensha sms_messages has unique(appointment_id,type) for other workflows.
        $message=SmsMessage::create([
            'centre_id'=>$centreId,'appointment_id'=>null,'client_id'=>null,
            'phone_number'=>$number,'type'=>$type,'body'=>$body,
            'status'=>'queued','scheduled_for'=>now(),
        ]);
        DB::table('voip_sms_outbox')->where('event_key',$key)->update([
            'status'=>'queued','sms_message_id'=>$message->id,'updated_at'=>now(),
        ]);
    }
}
