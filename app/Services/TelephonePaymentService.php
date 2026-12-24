<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\BranchIntegration;
use App\Models\Centre;
use App\Models\CentreIntegration;
use App\Models\CommerceBookingIntent;
use App\Models\SmsMessage;
use App\Models\TelephonePaymentAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TelephonePaymentService
{
    private const REQUEST_URL = 'https://api.zarinpal.com/pg/v4/payment/request.json';
    private const VERIFY_URL = 'https://api.zarinpal.com/pg/v4/payment/verify.json';
    private const START_URL = 'https://www.zarinpal.com/pg/StartPay/';

    public function checkout(Centre $centre, CommerceBookingIntent $intent, string $wpUserId, string $returnUrl, ?\App\Models\CentreSite $nativeSite = null, ?string $externalDomain = null): array
    {
        if($nativeSite){
            abort_unless((int)$nativeSite->centre_id===(int)$centre->id && (int)data_get($intent->metadata,'native_site_id')===(int)$nativeSite->id,404);
            $expected=rtrim((string)config('app.url'),'/').route('mind2.site.book',['slug'=>$nativeSite->slug],false);
            if($externalDomain){$c=$nativeSite->credential()->first();abort_unless($c?->verified_at&&$c->token_hash&&$c->token_expires_at?->isFuture()&&hash_equals($c->domain,$externalDomain),422);$expected='https://'.$externalDomain.'/book';}
            abort_unless($returnUrl===$expected && filter_var($expected,FILTER_VALIDATE_URL) && parse_url($expected,PHP_URL_SCHEME)==='https',422,'نشانی HTTPS سایت اصلی تنظیم نشده است.');
        }else{
            abort_if(data_get($intent->metadata,'native_site_id'),404);
            $this->assertReturnUrl($centre, $returnUrl);
        }
        $attempt = DB::transaction(function () use ($centre, $intent, $wpUserId, $returnUrl, $nativeSite) {
            $intent = CommerceBookingIntent::whereKey($intent->id)->lockForUpdate()->firstOrFail();
            abort_unless((int)$intent->centre_id === (int)$centre->id &&
                hash_equals($intent->wordpress_user_id, $wpUserId) &&
                data_get($intent->metadata, 'booking_channel') === 'telephone_stage01', 404);
            abort_unless($intent->status === 'pending' && $intent->expires_at->isFuture(), 409,
                'مهلت نگهداری نوبت پایان یافته است؛ زمان دیگری انتخاب کنید.');
            $appointment = Appointment::whereKey($intent->appointment_id)->lockForUpdate()->firstOrFail();
            abort_unless($appointment->status === 'pending' && ($appointment->mode === 'phone' || ($nativeSite && in_array($appointment->mode,['online','in_person'],true))) &&
                $appointment->starts_at->isFuture() && $appointment->branch_id, 409);
            abort_unless(\App\Models\CentreBranch::where('centre_id',$centre->id)
                ->where('is_active',true)->whereKey($appointment->branch_id)->exists(),409,
                'شعبه انتخاب‌شده دیگر فعال نیست.');
            abort_unless($intent->currency === 'IRR' && (int)$intent->amount > 0 &&
                (int)$appointment->balance_amount === (int)$intent->amount, 422,
                'مبلغ نوبت تلفنی برای پرداخت ریالی معتبر نیست.');
            $old = TelephonePaymentAttempt::where('intent_id', $intent->id)->lockForUpdate()->first();
            if ($old) {
                abort_unless($old->return_url === $returnUrl, 409, 'نشانی بازگشت با درخواست نخست تفاوت دارد.');
                return $old;
            }
            $integration = BranchIntegration::where('centre_id', $centre->id)
                ->where('branch_id', $appointment->branch_id)->where('category', 'payment')
                ->where('driver', 'zarinpal')->where('is_active', true)->first();
            abort_unless($integration && filled($integration->secret('merchant_id')), 422,
                'درگاه زرین‌پال برای این شعبه تنظیم نشده است.');
            return TelephonePaymentAttempt::create([
                'public_id'=>(string)Str::uuid(), 'centre_id'=>$centre->id,
                'branch_id'=>$appointment->branch_id, 'intent_id'=>$intent->id,
                'appointment_id'=>$appointment->id, 'integration_id'=>$integration->id,
                'gateway'=>'zarinpal', 'status'=>'requesting', 'amount_rial'=>$intent->amount,
                'merchant_snapshot'=>$integration->secret('merchant_id'), 'return_url'=>$returnUrl,
            ]);
        }, 3);
        if ($attempt->status === 'pending' && $attempt->authority)
            return $this->checkoutPayload($attempt);
        abort_unless($attempt->wasRecentlyCreated, 409,
            'درخواست قبلی در حال بررسی است. برای جلوگیری از پرداخت تکراری با مرکز تماس بگیرید.');

        try {
            $result = Http::acceptJson()->timeout(25)->post(self::REQUEST_URL, [
                'merchant_id'=>$attempt->merchant_snapshot, 'amount'=>$attempt->amount_rial,
                'currency'=>'IRR', 'description'=>'نوبت مشاوره تلفنی انشاء',
                'callback_url'=>route('telephone.payment.callback', $attempt),
            ])->throw()->json();
            if ((int)data_get($result, 'data.code') !== 100 ||
                !preg_match('/\A[A-Za-z0-9]{20,200}\z/', (string)data_get($result,'data.authority'))) {
                $attempt->update(['status'=>'request_unknown', 'last_error'=>'پاسخ درگاه قابل تأیید نبود.']);
                throw ValidationException::withMessages(['payment'=>'پاسخ درگاه معتبر نیست؛ برای جلوگیری از پرداخت تکراری با مرکز تماس بگیرید.']);
            }
            $attempt->update(['authority'=>(string)data_get($result,'data.authority'),
                'status'=>'pending', 'last_error'=>null]);
            return $this->checkoutPayload($attempt);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $attempt->update(['status'=>'request_unknown','last_error'=>'پاسخ درخواست بانکی نامشخص است.']);
            report(new \RuntimeException('Telephone payment request requires review: '.$attempt->public_id));
            throw ValidationException::withMessages(['payment'=>'ارتباط بانکی نامشخص است؛ پرداخت را تکرار نکنید و با مرکز تماس بگیرید.']);
        }
    }

    private function checkoutPayload(TelephonePaymentAttempt $attempt): array
    {
        return ['booking_id'=>$attempt->intent->public_id, 'status'=>$attempt->status,
            'expires_at'=>$attempt->intent->expires_at->toIso8601String(),
            'redirect_url'=>self::START_URL.$attempt->authority];
    }

    public function verify(TelephonePaymentAttempt $attempt): void
    {
        $attempt->refresh();
        if (in_array($attempt->status, ['paid','paid_review'], true)) return;
        abort_unless($attempt->callback_seen_at && $attempt->authority, 409);
        if (!$attempt->bank_reference) {
            try {
                $result = Http::acceptJson()->timeout(25)->post(self::VERIFY_URL, [
                    'merchant_id'=>$attempt->merchant_snapshot,
                    'amount'=>$attempt->amount_rial, 'authority'=>$attempt->authority,
                ])->throw()->json();
                $ref = (string)data_get($result,'data.ref_id');
                if (!in_array((int)data_get($result,'data.code'), [100,101], true) ||
                    !preg_match('/\A[0-9]{1,160}\z/', $ref) || $ref === '0')
                    throw new \RuntimeException('تأیید بانکی معتبر نبود.');
                $attempt->update(['bank_reference'=>$ref,'verified_at'=>now(),
                    'status'=>'verified', 'last_error'=>null]);
            } catch (\Throwable $e) {
                $attempt->increment('verify_attempts');
                $attempt->update(['status'=>$attempt->verify_attempts >= 8 ? 'manual_review' : 'verification_review',
                    'last_error'=>'تأیید بانکی نیازمند بررسی مجدد است.']);
                report(new \RuntimeException('Telephone payment verification requires review: '.$attempt->public_id));
                return;
            }
        }
        $this->reconcile($attempt);
    }

    public function reconcile(TelephonePaymentAttempt $attempt): void
    {
        try {
            DB::transaction(function () use ($attempt) {
                $attempt = TelephonePaymentAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
                if (in_array($attempt->status, ['paid','paid_review'], true)) return;
                abort_unless($attempt->verified_at && $attempt->bank_reference, 409);
                $intent = CommerceBookingIntent::whereKey($attempt->intent_id)->lockForUpdate()->firstOrFail();
                $appointment = Appointment::whereKey($attempt->appointment_id)->lockForUpdate()->firstOrFail();
                if ($intent->status !== 'pending' || $intent->expires_at->isPast() ||
                    $appointment->status !== 'pending' || $appointment->starts_at->isPast() ||
                    (int)$intent->amount !== (int)$appointment->balance_amount ||
                    $appointment->currency !== 'IRR' ||
                    !\App\Models\CentreBranch::where('centre_id',$attempt->centre_id)
                        ->where('is_active',true)->whereKey($attempt->branch_id)->exists()) {
                    $attempt->update(['status'=>'paid_review', 'last_error'=>'وجه تأیید شد؛ وضعیت نوبت نیازمند بررسی و احتمالاً استرداد است.']);
                    return;
                }
                $actor = User::findOrFail($appointment->created_by);
                $payment = app(PaymentLedgerService::class)->postExternalPayment($appointment, $actor,
                    (int)$intent->amount, 'zarinpal:'.$attempt->bank_reference,
                    'telephone-'.$attempt->public_id,
                    ['gateway'=>'zarinpal','branch_id'=>$attempt->branch_id,'attempt'=>$attempt->public_id]);
                app(AppointmentBookingService::class)->transition($appointment->fresh(), 'confirmed', $actor->id,
                    'تأیید سروری پرداخت نوبت تلفنی');
                $intent->update(['status'=>'confirmed','confirmed_at'=>now(),
                    'external_order_id'=>$attempt->public_id,
                    'external_order_hash'=>hash('sha256',$attempt->public_id)]);
                $attempt->update(['status'=>'paid','payment_transaction_id'=>$payment->id,'last_error'=>null]);
                DB::afterCommit(function () use ($appointment, $attempt) {
                    try { if($appointment->mode==='phone')$this->queueSms($appointment->fresh(), $attempt); }
                    catch (\Throwable $e) { report($e); }
                });
            }, 3);
        } catch (\Throwable $e) {
            $attempt->refresh();
            if (!in_array($attempt->status,['paid','paid_review'],true))
                $attempt->update(['status'=>'verified', 'last_error'=>'وجه تأیید شد؛ ثبت نوبت در صف تطبیق است.']);
            report($e);
        }
    }

    private function queueSms(Appointment $appointment, TelephonePaymentAttempt $attempt): void
    {
        $branch = $attempt->branch;
        $sms = BranchIntegration::where('centre_id', $appointment->centre_id)
            ->where('branch_id', $attempt->branch_id)->where('category','sms')->where('is_active',true)->first();
        $zone = $branch->effectiveTimezone();
        $time = $appointment->starts_at->copy()->timezone($zone)->format('Y/m/d H:i');
        $body = 'نوبت مشاوره تلفنی '.$branch->name.'، '.$time.'، کد '.$appointment->appointment_number;
        $common = ['centre_id'=>$appointment->centre_id,'branch_id'=>$attempt->branch_id,
            'client_id'=>$appointment->client_id,'status'=>'queued','scheduled_for'=>now(),
            'delivery_driver'=>$sms?->driver,'created_by'=>$appointment->created_by];
        $phone = $appointment->client?->user?->phone;
        if (preg_match('/\A09\d{9}\z/', (string)$phone)) {
            SmsMessage::firstOrCreate(['appointment_id'=>$appointment->id,'type'=>'telephone_booking_client'],
                $common+['phone_number'=>$phone,'body'=>$body]);
            $remindAt = $appointment->starts_at->copy()->subHour();
            if ($remindAt->isFuture())
                SmsMessage::firstOrCreate(['appointment_id'=>$appointment->id,'type'=>'telephone_booking_reminder'],
                    array_replace($common,['scheduled_for'=>$remindAt])+
                    ['phone_number'=>$phone,'body'=>'یادآوری نوبت تلفنی '.$branch->name.'، '.$time.'، کد '.$appointment->appointment_number]);
        }
        $notify = data_get($sms?->settings, 'notify_phone');
        if (preg_match('/\A09\d{9}\z/', (string)$notify))
            SmsMessage::firstOrCreate(['appointment_id'=>$appointment->id,'type'=>'telephone_booking_branch'],
                $common+['phone_number'=>$notify,'body'=>$body]);
    }

    public function queueCancellation(Appointment $appointment): void
    {
        if ($appointment->source !== 'wordpress_telephone_hold' || !$appointment->branch_id ||
            $appointment->payment_status !== 'paid') return;
        SmsMessage::where('appointment_id',$appointment->id)->where('type','telephone_booking_reminder')
            ->where('status','queued')->update(['status'=>'cancelled']);
        $phone = $appointment->client?->user?->phone;
        if (!preg_match('/\A09\d{9}\z/', (string)$phone)) return;
        $sms = BranchIntegration::where('centre_id',$appointment->centre_id)
            ->where('branch_id',$appointment->branch_id)->where('category','sms')->where('is_active',true)->first();
        SmsMessage::firstOrCreate(['appointment_id'=>$appointment->id,'type'=>'telephone_booking_cancelled'], [
            'centre_id'=>$appointment->centre_id,'branch_id'=>$appointment->branch_id,
            'client_id'=>$appointment->client_id,'phone_number'=>$phone,
            'body'=>'نوبت تلفنی با کد '.$appointment->appointment_number.' لغو شد. وضعیت بازپرداخت را از مرکز پیگیری کنید.',
            'status'=>'queued','scheduled_for'=>now(),'delivery_driver'=>$sms?->driver,
            'created_by'=>$appointment->created_by,
        ]);
    }

    private function assertReturnUrl(Centre $centre, string $returnUrl): void
    {
        $site = CentreIntegration::where('centre_id',$centre->id)->where('driver','wordpress')
            ->where('is_active',true)->first();
        $allowed = (string)data_get($site?->settings,'site_url');
        foreach ([$allowed,$returnUrl] as $url)
            abort_unless(filter_var($url,FILTER_VALIDATE_URL) && parse_url($url,PHP_URL_SCHEME)==='https' &&
                !parse_url($url,PHP_URL_USER) && !parse_url($url,PHP_URL_PASS),422,
                'نشانی بازگشت وردپرس معتبر نیست.');
        abort_unless(strcasecmp(parse_url($allowed,PHP_URL_HOST), parse_url($returnUrl,PHP_URL_HOST))===0 &&
            (parse_url($allowed,PHP_URL_PORT) ?: 443)===(parse_url($returnUrl,PHP_URL_PORT) ?: 443) &&
            !parse_url($returnUrl, PHP_URL_FRAGMENT), 422, 'دامنه بازگشت وردپرس مجاز نیست.');
    }
}
