<?php
namespace App\Services;
final class CentreSmsTemplates {
    public const PURPOSES=[
        'otp'=>'ورود و ثبت‌نام (کد تأیید)',
        'assessment_link'=>'لینک آزمون و بسته آزمون',
        'appointment_reminder'=>'یادآوری نوبت مشاوره',
        'telephone_booking_client'=>'تأیید نوبت تلفنی مراجع',
        'telephone_booking_reminder'=>'یادآوری نوبت تلفنی',
        'telephone_booking_branch'=>'اطلاع رزرو تلفنی به شعبه',
        'telephone_booking_cancelled'=>'لغو نوبت تلفنی',
        'voip_busy_secretary'=>'اشغال بودن داخلی مشاور (منشی)',
        'voip_no_answer_secretary'=>'تماس بی‌پاسخ (منشی)',
        'voip_no_answer_advisor'=>'تماس بی‌پاسخ (مشاور)',
        'custom'=>'قالب آزاد',
    ];
    public static function label(string $key): string {return self::PURPOSES[$key]??($key==='account_test'?'آزمایش اتصال':$key);}
}
