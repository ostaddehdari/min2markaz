@extends('layouts.app', ['title'=>request()->routeIs('dashboard') ? 'داشبورد منشی' : 'اسکجول منشی'])
@push('head')
<link rel="stylesheet" href="{{ asset('css/calendar-focus.css').'?v=0.34.1' }}">
<link rel="stylesheet" href="{{ asset('css/secretary-calendar.css').'?v=0.34.1' }}">
<link rel="stylesheet" href="{{ asset('css/stage06.css').'?v=0.34.1' }}">
<link rel="stylesheet" href="{{ asset('css/appointment-desk.css').'?v=0.44.20' }}">
@endpush
@section('content')
@include('appointments.partials.nav')
<div class="ensha-page-heading">
  <div><span class="ensha-eyebrow">پذیرش و هماهنگی مرکز</span><h2>{{ request()->routeIs('dashboard') ? 'داشبورد منشی و تقویم نوبت‌ها' : 'اسکجول منشی' }}</h2><p>نوبت، دریافت هزینه، فعال‌سازی تست و تکمیل مشخصات مراجع؛ همه در همین تقویم.</p></div>
  @unless(auth()->user()->role === 'secretary')<a href="{{ route('attendance.index') }}" class="ensha-secondary-btn">حضور و غیاب</a>@endunless
</div>
<section class="ensha-card" id="stage06-scheduler" data-preference-key="{{ auth()->id() }}.{{ auth()->user()->centre_id }}"
  data-availability="{{ route('appointments.calendar.api.availability') }}"
  data-check="{{ route('appointments.calendar.api.availability.check') }}"
  data-events="{{ route('appointments.calendar.api.events') }}"
  data-resources="{{ route('appointments.calendar.api.resources') }}"
  data-slots="{{ route('appointments.calendar.api.available-slots') }}"
  data-quote="{{ route('appointments.calendar.api.quote') }}"
  data-save="{{ route('appointments.calendar.api.store') }}"
  data-move="{{ url('/appointments/calendar/api/events') }}"
  data-clients="{{ route('stage06.clients.search') }}"
  data-create-client="{{ route('stage06.clients.quick') }}"
  data-desk="{{ url('/appointments/calendar/api/desk') }}"
  data-desk-clients="{{ url('/appointments/calendar/api/clients') }}"
  data-draft-quote="{{ route('appointments.calendar.api.draft-quote') }}"
  data-payments="{{ url('/finance/appointments') }}"
  data-register-open="{{ route('finance.cash-register.open') }}"
  data-csrf="{{ csrf_token() }}"
  data-manage="{{ auth()->user()->hasPermission('appointments.manage') ? '1':'0' }}"
  data-timezone="{{ $calendarTimezone }}"
  data-default-branch="{{ $defaultBranchId }}">
  <div class="secretary-toolbar">
    <div class="secretary-toolbar-group"><button type="button" data-prev aria-label="روز قبل">‹</button><button type="button" data-today>امروز</button><button type="button" data-next aria-label="روز بعد">›</button><strong data-title></strong><small data-timezone-label></small></div>
    <div class="secretary-toolbar-group"><button type="button" data-calendar-focus aria-pressed="false">⛶ تمام‌صفحه</button><select data-view aria-label="نمای تقویم"><option value="day">روز / ستون مشاوران</option><option value="week">هفته</option><option value="month">ماه واقعی</option></select></div>
  </div>
  <div class="stage12-calendar-filters" aria-label="فیلترهای تقویم">
    <select name="branch_id" data-calendar-filter><option value="">همه شعبه‌ها</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" data-timezone="{{ $branch->effectiveTimezone() }}">{{ $branch->name }}</option>@endforeach</select>
    <select name="counselor_id" data-calendar-filter><option value="">همه مشاوران</option>@foreach($counselors as $c)<option value="{{ $c->id }}">{{ $c->display_name }}</option>@endforeach</select>
    <select name="topic_id" data-calendar-filter><option value="">همه موضوعات</option>@foreach($topics as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
    <select name="status" data-calendar-filter><option value="">همه وضعیت‌ها</option>@foreach($statuses as $s)<option value="{{ $s->slug }}">{{ $s->name }}</option>@endforeach</select>
    <select name="mode" data-calendar-filter><option value="">همه شیوه‌ها</option><option value="in_person">حضوری</option><option value="phone">تلفنی</option><option value="video">ویدیویی</option></select>
    <button type="button" class="ensha-secondary-btn" data-clear-filters>پاک‌کردن فیلترها</button>
  </div>
  <p class="calendar-availability-hint"><span aria-hidden="true">■</span> خانه‌های تیره خارج از برنامه یا فاقد ظرفیت‌اند و قابل رزرو نیستند.</p>
  <div class="ensha-calendar-legend" aria-label="راهنمای رنگ موضوعات">@foreach($topics as $t)<span><i style="background:{{ preg_match('/^#[0-9a-fA-F]{3,8}$/',$t->color ?? '') ? $t->color : '#2563eb' }}"></i>{{ $t->name }}</span>@endforeach</div><div class="stage06-calendar-layout">
    <aside class="stage06-mini" aria-label="تقویم شمسی"><div class="stage06-mini-head"><button type="button" data-month-prev aria-label="ماه قبل">›</button><strong data-month-title></strong><button type="button" data-month-next aria-label="ماه بعد">‹</button></div><div class="stage06-mini-grid" data-month-grid></div><p>برای انتخاب روز کلیک کنید.</p></aside>
    <div class="stage06-calendar-main"><p data-error role="alert"></p><p data-loading role="status">در حال دریافت برنامه…</p><div id="stage06-daypilot"></div><div id="stage06-month" hidden></div></div>
  </div>
</section>

<aside class="stage06-drawer appointment-desk" data-drawer data-edit-drawer data-appointment-desk hidden>
<div class="stage06-backdrop" data-desk-close></div><section class="stage06-panel desk-panel" role="dialog" aria-modal="true" aria-labelledby="desk-title">
<header class="desk-header"><div class="desk-title-icon"><i class="ki-filled ki-calendar-8" aria-hidden="true"></i></div><div><small>میز کار نوبت‌دهی</small><h3 id="desk-title" data-desk-title>ثبت نوبت جدید</h3><p data-desk-subtitle>نوبت، پرداخت، آزمون و پروفایل؛ در یک پنجره</p></div><button type="button" class="desk-close" data-desk-close aria-label="بستن پنجره">×</button></header>
<nav class="desk-tabs" role="tablist" aria-label="بخش‌های نوبت">@foreach(['appointment'=>['مشخصات نوبت','ki-calendar-8'],'payment'=>['پرداخت','ki-wallet'],'tests'=>['تست‌ها','ki-notepad'],'profile'=>['پروفایل شخص','ki-profile-circle']] as $key=>$tab)<button type="button" role="tab" id="desk-tab-{{ $key }}" aria-controls="desk-pane-{{ $key }}" aria-selected="{{ $loop->first?'true':'false' }}" tabindex="{{ $loop->first?'0':'-1' }}" data-desk-tab="{{ $key }}"><i class="ki-filled {{ $tab[1] }}" aria-hidden="true"></i><span>{{ $tab[0] }}</span><small data-desk-badge="{{ $key }}"></small></button>@endforeach</nav>
<div class="desk-feedback" data-desk-feedback role="status" aria-live="polite" hidden></div>
<div class="desk-content"><section role="tabpanel" id="desk-pane-appointment" aria-labelledby="desk-tab-appointment" data-desk-pane="appointment">
<form data-booking class="desk-appointment-form">
<div class="desk-section-title"><b>زمان و خدمت</b><span>ثبت با کنترل برنامهٔ مجاز مشاور</span></div><div class="desk-form-grid"><label>شعبه<select name="branch_id" data-branch required><option value="">انتخاب شعبه</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" data-timezone="{{ $branch->effectiveTimezone() }}">{{ $branch->name }}</option>@endforeach</select></label>
<label>مشاور<select name="counselor_id" data-counselor required><option value="">انتخاب مشاور</option>@foreach($counselors as $c)<option value="{{ $c->id }}">{{ $c->display_name }}</option>@endforeach</select></label>
<label>موضوع<select name="topic_id" data-topic required><option value="">انتخاب موضوع</option>@foreach($topics as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></label>
<label>شیوه جلسه<select name="mode"><option value="in_person">حضوری</option><option value="video">ویدیویی</option><option value="phone">تلفنی</option></select></label>
</div><div class="desk-section-title"><b>مراجع نوبت</b><span>جست‌وجو و انتخاب یا ثبت مراجع جدید</span></div><label>مراجع موجود <input data-search placeholder="جستجو کنید، سپس روی نتیجه بزنید" autocomplete="off"><small>برای مراجع جدید، مشخصات را در بخش زیر وارد کنید.</small></label><div data-results></div><input type="hidden" name="client_id"><p data-client-label></p>
<details open><summary>ثبت مراجع جدید همراه نوبت</summary><p>نام و نام خانوادگی را وارد کنید؛ با «ثبت نهایی نوبت»، مراجع و نوبت با هم ثبت می‌شوند.</p><div class="stage06-form-grid"><input name="first_name" placeholder="نام"><input name="last_name" placeholder="نام خانوادگی"><input name="phone" placeholder="تلفن"><input name="national_id" placeholder="کد ملی"></div></details>
<input name="appointment_date" type="hidden" required><input name="start_time" type="hidden" required>
<p class="stage06-picked" data-create-date></p>
<label>مدت مشاوره (دقیقه)<input name="duration_minutes" type="number" min="15" max="240" step="5" value="45" required></label>
<label>تخفیف<select name="discount_id"><option value="">بدون تخفیف</option>@foreach($discounts as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></label>
<div class="stage06-pricing" data-pricing>مبلغ نهایی هنگام ثبت بر اساس مدت واردشده محاسبه می‌شود.</div>
<label>توضیح<textarea name="notes" maxlength="2000"></textarea></label>
<div class="desk-form-actions"><span>پس از ثبت، دریافت وجه در همین پنجره انجام می‌شود.</span><button class="ensha-primary-btn" type="submit">ثبت نوبت و ادامه ←</button></div><p data-drawer-error role="alert"></p></form><form data-edit-booking class="desk-appointment-form" hidden>
  <div data-desk-appointment-info></div><p class="stage06-picked" data-edit-summary></p>
  <div class="desk-section-title"><b>ویرایش زمان نوبت</b><span>تعرفه و سوابق مالی حفظ می‌شوند</span></div><div class="desk-form-grid"><label>شعبه<select name="branch_id" required>@foreach($branches as $branch)<option value="{{ $branch->id }}" data-timezone="{{ $branch->effectiveTimezone() }}">{{ $branch->name }}</option>@endforeach</select></label>
  <label>مشاور<select name="counselor_id" required>@foreach($counselors as $c)<option value="{{ $c->id }}">{{ $c->display_name }}</option>@endforeach</select></label>
  <label>تاریخ میلادی<input name="appointment_date" type="date" required><small data-edit-jalali></small></label>
  <label>ساعت شروع<input name="start_time" type="time" step="300" required></label>
  <label>مدت مشاوره (دقیقه)<input name="duration_minutes" type="number" min="15" max="240" step="5" required></label>
  </div><div class="desk-form-actions"><span>تداخل و ساعت مجاز در سرور بررسی می‌شود.</span><button class="ensha-primary-btn" type="submit">ذخیره تغییرات</button></div>
  <p data-edit-error role="alert"></p>
</form>
</section><section role="tabpanel" id="desk-pane-payment" aria-labelledby="desk-tab-payment" data-desk-pane="payment" hidden><div data-desk-payment></div></section>
<section role="tabpanel" id="desk-pane-tests" aria-labelledby="desk-tab-tests" data-desk-pane="tests" hidden><div data-desk-tests></div></section>
<section role="tabpanel" id="desk-pane-profile" aria-labelledby="desk-tab-profile" data-desk-pane="profile" hidden><div data-desk-profile></div></section></div>
<footer class="desk-footnote"><span data-desk-state>زمان انتخاب‌شده تا ثبت نهایی رزرو نمی‌شود.</span><button type="button" data-desk-refresh>↻ تازه‌سازی اطلاعات</button></footer>
</section></aside>
@endsection
@push('scripts')<script defer src="{{ asset('js/calendar-focus.js').'?v=0.37.0' }}"></script><script src="{{ asset('assets/vendors/daypilot/daypilot-javascript.min.js').'?v=0.35.1' }}"></script><script src="{{ asset('js/calendar-availability.js').'?v=0.34.1' }}"></script><script src="{{ asset('js/appointment-desk.js').'?v=0.50.10' }}"></script><script src="{{ asset('js/stage06-scheduler.js').'?v=0.37.0' }}"></script>@endpush
