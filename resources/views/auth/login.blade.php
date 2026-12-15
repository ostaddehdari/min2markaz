<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>ورود | مغز دوم</title><meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('assets/vendors/keenicons/styles.bundle.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/core.bundle.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <link rel="stylesheet" href="{{ asset('css/ensha.css') }}">
<link rel="stylesheet" href="{{ asset('css/auth-otp.css').'?v=0.50.10' }}">
</head>
<body class="ensha-auth-body">
<div class="ensha-auth-orb orb-one"></div><div class="ensha-auth-orb orb-two"></div>
<main class="ensha-auth-layout">
    <section class="ensha-auth-intro">
        <div class="ensha-brand auth-brand"><div class="ensha-brand-mark"><span>م۲</span></div><div><strong>مغز دوم</strong><small>مرکز مشاوره و رشد</small></div></div>
        <div class="ensha-intro-copy"><span class="ensha-eyebrow">MIN2 · COUNSELLING OS</span><h1>یک فضای امن برای مدیریت<br><em>مسیر حال خوب</em></h1><p>ورود یکپارچهٔ مدیر، منشی، مشاور، مسئول تست و مراجعه‌کننده به زیرساخت مرکز مشاوره.</p></div>
        <div class="ensha-auth-points"><span><i class="ki-filled ki-shield-tick"></i> دسترسی نقش‌محور</span><span><i class="ki-filled ki-calendar-tick"></i> آماده برای نوبت‌دهی</span><span><i class="ki-filled ki-lock"></i> داده‌های مستقل مرکز</span></div>
    </section>
    <section class="ensha-auth-card-wrap">
        <div class="ensha-auth-card">
            <div class="ensha-auth-card-head"><span class="ensha-kicker">پنل امن کارکنان و مراجعین</span><h2>خوش آمدید</h2><p>به حساب خود در مغز دوم وارد شوید.</p></div>
            @if($errors->any())<div class="ensha-alert danger" id="server-error">{{ $errors->first() }}</div>@endif
            @if(session('success'))<div class="ensha-alert success">{{ session('success') }}</div>@endif
            @if($otpReady)
            <div id="otp-login" data-send="{{ route('login.otp.send') }}" data-verify="{{ route('login.otp.verify') }}" data-password-first="{{ $passwordFirst ? '1' : '0' }}" @if($passwordFirst) hidden @endif>
                <div class="otp-progress" aria-hidden="true"><span class="active"></span><span id="otp-progress-next"></span></div>
                <div id="otp-notice" role="status" aria-live="polite" hidden></div>
                <form id="otp-phone-form" class="ensha-form otp-step">
                    <div class="otp-step-label">مرحله ۱ از ۲</div><h3>شماره همراه شما</h3>
                    <label>شماره تلفن همراه<input id="otp-phone" type="tel" inputmode="tel" dir="ltr" autocomplete="tel" value="{{ old('phone') }}" placeholder="09123456789" required></label>
                    @if(\App\Services\Messengers\EitaaDelivery::enabled(null,'otp'))<label>روش دریافت کد<select id="otp-channel"><option value="sms" @selected(!(\App\Services\Messengers\EitaaDelivery::account(null)?->preferences['automatic']??false))>پیامک</option><option value="eitaa" @selected(\App\Services\Messengers\EitaaDelivery::account(null)?->preferences['automatic']??false)>ایتا (برای حساب پیوندخورده)</option></select></label>@endif
                    @if($loginCentres->count()>1)<details class="otp-centre"><summary>ثبت‌نام کاربر جدید (اختیاری؛ کاربران فعلی نیازی به انتخاب مرکز ندارند)</summary><label>مرکز مشاوره<select id="otp-centre"><option value="">انتخاب مرکز (فقط ثبت‌نام)</option>@foreach($loginCentres as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label></details>@endif
                    <button type="submit" class="ensha-primary-btn full">دریافت کد تأیید <i class="ki-filled ki-arrow-left"></i></button>
                </form>
                <form id="otp-code-form" class="ensha-form otp-step" hidden>
                    <div class="otp-step-label">مرحله ۲ از ۲</div><h3>کد تأیید را وارد کنید</h3>
                    <p>کد به شماره <b id="otp-target" dir="ltr"></b> ارسال شد.</p>
                    <label>کد شش‌رقمی<input class="otp-code-input" id="otp-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" placeholder="۰۰۰۰۰۰" required></label>
                    <button type="submit" class="ensha-primary-btn full">تأیید و ورود <i class="ki-filled ki-arrow-left"></i></button>
                    <div class="otp-actions"><button type="button" id="otp-edit">اصلاح شماره</button><button type="button" id="otp-resend" disabled>ارسال مجدد</button></div>
                    <div id="otp-expiry" aria-live="polite" class="otp-step-label"></div>
                </form>
                <a href="{{ route('login',['method'=>'password']) }}" class="ensha-secondary-btn full" id="show-password">ورود با رمز عبور</a>
                <noscript><style>#password-login[hidden]{display:block!important}#otp-login{display:none!important}</style><p>برای ورود پیامکی JavaScript را فعال کنید یا از فرم رمز عبور استفاده کنید.</p></noscript>
            </div>
            @else
                <div class="otp-step-label">ورود پیامکی هنوز فعال نیست؛ با رمز عبور وارد شوید.</div>
            @endif
            <div id="password-login" @unless($passwordFirst) hidden @endunless>
            <form method="POST" action="{{ route('login.store') }}" class="ensha-form auth-form">@csrf
                <label>شماره تلفن یا شناسه دمو<input type="tel" name="phone" value="{{ old('phone') }}" placeholder="مثلاً 09120000000" autocomplete="tel" required></label>
                <label>رمز عبور<div class="ensha-password"><input type="password" name="password" placeholder="رمز عبور خود را وارد کنید" autocomplete="current-password" required><button type="button" data-toggle-password>نمایش</button></div></label>
                <div class="ensha-form-row"><label class="ensha-check"><input type="checkbox" name="remember" value="1"> مرا به خاطر بسپار</label></div>
                <button class="ensha-primary-btn full" type="submit">ورود به سامانه <i class="ki-filled ki-arrow-left"></i></button>
            </form>
            @if($otpReady)<a href="{{ route('login') }}" class="ensha-secondary-btn full" id="show-otp">بازگشت به ورود پیامکی</a>@endif
            </div>
            @if(!$otpReady)<div class="ensha-auth-separator"><span>مراجعه‌کننده جدید هستید؟</span></div><a class="ensha-secondary-btn full" href="{{ route('register') }}">ثبت‌نام مراجعه‌کننده</a>@endif
            <div class="ensha-demo-note"><i class="ki-filled ki-lock"></i><span>اطلاعات ورود شما محرمانه است.</span></div>
        </div>
    </section>
</main>
<script src="{{ asset('js/ensha.js') }}"></script>
@if($otpReady)<script src="{{ asset('js/auth-otp.js').'?v=0.50.10' }}" defer></script>@endif
</body>
</html>
