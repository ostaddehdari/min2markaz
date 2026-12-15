@extends('layouts.app',['title'=>'پرداخت و پیامک شعب نوبت تلفنی'])
@section('content')
<div class="ensha-page" dir="rtl" style="max-width:1040px;margin:auto;padding:24px">
  <h1>پرداخت و پیامک نوبت تلفنی — {{ $centre->name }}</h1>
  <p>هر شعبه مرچنت و سرویس پیامکی خودش را دارد. پرداخت شعبه بدون تنظیم فعال انجام نمی‌شود؛ اطلاعات محرمانه به وردپرس ارسال نمی‌شوند.</p>
  @if(session('success'))<div role="status">{{ session('success') }}</div>@endif
  @if($errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
  @foreach($branches as $branch)
    <section style="background:#fff;border:1px solid #ddd;border-radius:14px;padding:18px;margin:16px 0">
      <h2>{{ $branch->name }} @unless($branch->is_active) (غیرفعال) @endunless</h2>
      @foreach(['payment'=>'درگاه زرین‌پال','sms'=>'مرکز پیامکی'] as $category=>$label)
        @php($config = ($configs->get($branch->id) ?? collect())->firstWhere('category',$category))
        <form method="post" action="{{ route('centres.telephone-integrations.update',[$centre,$branch,$category]) }}" style="display:grid;gap:10px;margin:18px 0;padding:15px;border:1px solid #e7e7e7;border-radius:10px">
          @csrf @method('PUT')
          <h3>{{ $label }}</h3>
          <label>ارائه‌دهنده <select name="driver">
          @foreach(($category==='payment'?['zarinpal'=>'زرین‌پال']:['sms_kavenegar'=>'کاوه‌نگار','sms_ippanel'=>'IPPanel']) as $key=>$name)
            <option value="{{ $key }}" @selected(($config?->driver ?? '')===$key)>{{ $name }}</option>
          @endforeach</select></label>
          @if($category==='payment')
            <label>Merchant ID <input type="password" name="merchant_id" autocomplete="new-password" placeholder="{{ $config?->secret('merchant_id') ? 'کلید ثبت شده؛ برای حفظ خالی بگذارید' : 'Merchant ID' }}"></label>
          @else
            <label>کلید پیامک <input type="password" name="api_key" autocomplete="new-password" placeholder="{{ $config?->secret('api_key') ? 'کلید ثبت شده؛ برای حفظ خالی بگذارید' : 'API Key' }}"></label>
            <label>فرستنده <input name="sender" value="{{ data_get($config?->settings,'sender','') }}" required></label>
            <label>موبایل اعلان شعبه <input name="notify_phone" value="{{ data_get($config?->settings,'notify_phone','') }}" placeholder="09xxxxxxxxx"></label>
          @endif
          <label><input type="checkbox" name="enabled" value="1" @checked($config?->is_active)> فعال</label>
          <button type="submit">ذخیره {{ $label }}</button>
        </form>
      @endforeach
    </section>
  @endforeach
</div>
@endsection
