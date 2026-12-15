@extends('layouts.app',['title'=>'عیب‌یابی ورود پیامکی'])
@section('content')
<div style="max-width:950px;margin:auto;padding:16px;direction:rtl">
    <section class="ensha-card" style="padding:24px;border:1px solid #e2e8f0;border-radius:16px;margin-bottom:16px">
        <h2 style="font-size:21px;font-weight:700;margin-bottom:12px">عیب‌یابی شماره ورود OTP — بدون ترمینال</h2>
        <p style="line-height:2">شماره‌ای را که واقعاً در صفحه ورود وارد می‌کنید، اینجا بنویسید. این بررسی همان سیاست ورود عمومی را می‌خواند، هیچ پیامکی نمی‌فرستد و تنظیمات یا حساب کاربران را تغییر نمی‌دهد.</p>
        <p style="margin:10px 0;color:#64748b">{{ $centre ? 'گزارش فقط برای حساب خودتان و کاربران قابل مشاهده همین مرکز در دسترس است.' : 'این بررسی سراسری فقط برای حساب دارای مجوز استقرار در دسترس است.' }}</p>
        <form method="POST" action="{{ $centre ? route('centres.auth-sms.diagnostic',$centre) : route('admin.deployment.otp-diagnostic') }}" style="display:grid;gap:10px">
            @csrf
            <label for="diagnostic-phone">شماره موبایل واقعی فرم ورود</label>
            <input id="diagnostic-phone" type="tel" name="diagnostic_phone" dir="ltr" inputmode="tel" autocomplete="off" required value="{{ old('diagnostic_phone',$phone) }}" placeholder="09xxxxxxxxx" style="border:1px solid #cbd5e1;border-radius:10px;padding:12px;background:transparent;width:100%">
            @error('diagnostic_phone')<p style="color:#b91c1c">{{ $message }}</p>@enderror
            <button type="submit" class="ensha-primary-btn">بررسی شماره و آخرین درخواست واقعی</button>
        </form>
        <p style="margin-top:12px"><a class="ensha-secondary-btn" href="{{ $centre ? route('centres.auth-sms.index',[$centre,'tab'=>'otp']) : route('admin.deployment.index') }}">بازگشت</a></p>
    </section>
    @if($result!==null)
        @php($labels=['centre_ready'=>'سیاست پیامکی مرکز آماده است.','global_ready'=>'سیاست پیامکی سراسری آماده است.','global_not_ready'=>'شماره به مسیری سراسری تعلق دارد که تنظیم ورود پیامکی آن آماده نیست.','centre_not_ready'=>'اتصال ورود مرکز این حساب آماده نیست.','inactive'=>'حساب غیرفعال، مسدود یا حذف‌شده است.','no_role'=>'حساب نقش فعال ندارد.','centre_inactive'=>'مرکز حساب فعال نیست.','ambiguous_phone'=>'شماره با بیش از یک حساب منطبق شده است.','invalid_phone'=>'شماره یا هویت معتبر نیست.','registration_centre_required'=>'حساب با شماره پیدا نشد و تعیین مرکز ثبت‌نام لازم است.','registration_disabled'=>'حساب با شماره پیدا نشد و ثبت‌نام پیامکی غیرفعال است.','inspection_exception'=>'بررسی مسیر ورود با خطای داخلی روبه‌رو شد.','outside_visible_directory'=>'جزئیات این شماره در محدوده مجاز این صفحه نیست. برای بررسی سراسری از صفحه استقرار استفاده کنید.'])
        <section class="ensha-card" style="padding:24px;border:1px solid #e2e8f0;border-radius:16px;margin-bottom:16px">
            <h3 style="font-weight:700;font-size:18px;margin-bottom:10px">نتیجه برای شماره <span dir="ltr">{{ $phone }}</span></h3>
            <p style="padding:12px;border-radius:10px;background:{{ ($result['ready']??false)?'#dcfce7':'#fff1e8' }};color:{{ ($result['ready']??false)?'#166534':'#9a3412' }}">{{ $labels[$result['reason']]??'وضعیت نیازمند بررسی است.' }}</p>
            @if(!($result['restricted']??false))
                @if(($result['reason']??null)==='global_not_ready')
                    <p style="margin:12px 0">برای حساب‌های سراسری، اتصال مستقل مورد اعتماد باید در تنظیمات ورود پیامکی فعال باشد؛ موفقیت آزمون اتصال مرکز به‌تنهایی کافی نیست.</p>
                @endif
                @if(($result['last_request']??null)===null)
                    <p style="margin:12px 0">درخواست واقعی برای این شماره در گزارش مشترک ۲۴ ساعته موجود نیست. در پنجره ناشناس یک درخواست واقعی OTP انجام دهید، سپس همین دکمه بررسی را دوباره بزنید. اگر باز هم گزارش موجود نبود، ممکن است درخواست قبل از کنترلر یا در لایه نشست/کش متوقف شده باشد.</p>
                @else
                    <h4 style="margin:14px 0 8px;font-weight:700">آخرین تلاش واقعی در صفحه ورود</h4>
                    <p style="line-height:2">علت: <code dir="ltr">{{ $result['last_request']['reason']??'unknown' }}</code> — مرحله: <code dir="ltr">{{ $result['last_request']['stage']??'unknown' }}</code></p>
                @endif
                <details open style="margin-top:16px"><summary>گزارش فنی قابل کپی (بدون کلید، OTP، کوکی یا اطلاعات محرمانه)</summary>
                    <pre dir="ltr" style="text-align:left;white-space:pre-wrap;overflow-wrap:anywhere;background:#0f172a;color:#e2e8f0;padding:16px;border-radius:12px;margin-top:10px">{{ json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}</pre>
                </details>
            @endif
        </section>
    @endif
</div>
@endsection
