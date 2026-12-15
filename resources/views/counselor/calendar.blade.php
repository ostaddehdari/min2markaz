@extends('layouts.app', ['title'=>'نوبت‌های من'])
@push('head')
<link rel="stylesheet" href="{{ asset('css/calendar-focus.css').'?v=0.34.1' }}">
<link rel="stylesheet" href="{{ asset('css/secretary-calendar.css').'?v=0.34.1' }}">
<link rel="stylesheet" href="{{ asset('css/stage06.css').'?v=0.34.1' }}">
<link rel="stylesheet" href="{{ asset('css/portal34.css') }}">
@endpush
@section('content')

<div class="ensha-page-heading"><h2>نوبت‌های من</h2></div>
<section id="stage06-scheduler" class="ensha-card counselor-scheduler" data-readonly="1" data-preference-key="{{ auth()->id() }}.{{ auth()->user()->centre_id }}"
  data-events="{{ route('counselor.calendar.events') }}"
  data-resources="{{ route('counselor.calendar.resources') }}"
  data-csrf="{{ csrf_token() }}"
  data-manage="0"
  data-timezone="{{ $calendarTimezone }}"
  data-default-branch="{{ $defaultBranchId }}">
  <div class="secretary-toolbar">
    <div class="secretary-toolbar-group"><button type="button" data-prev aria-label="روز قبل">‹</button><button type="button" data-today>امروز</button><button type="button" data-next aria-label="روز بعد">›</button><strong data-title></strong><small data-timezone-label></small></div>
    <div class="secretary-toolbar-group"><button type="button" data-calendar-focus aria-pressed="false">⛶ تمام‌صفحه</button><select data-view aria-label="نمای تقویم"><option value="day">روز / برنامه من</option></select></div>
  </div>
  <div class="stage12-calendar-filters" aria-label="فیلترهای تقویم">
    <select name="branch_id" data-calendar-filter><option value="">همه شعبه‌ها</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" data-timezone="{{ $branch->effectiveTimezone() }}">{{ $branch->name }}</option>@endforeach</select>
    <select hidden name="counselor_id" data-calendar-filter><option value="">همه مشاوران</option>@foreach($counselors as $c)<option value="{{ $c->id }}">{{ $c->display_name }}</option>@endforeach</select>
    <select name="topic_id" data-calendar-filter><option value="">همه موضوعات</option>@foreach($topics as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
    <select name="status" data-calendar-filter><option value="">همه وضعیت‌ها</option>@foreach($statuses as $s)<option value="{{ $s->slug }}">{{ $s->name }}</option>@endforeach</select>
    <select name="mode" data-calendar-filter><option value="">همه شیوه‌ها</option><option value="in_person">حضوری</option><option value="virtual">مجازی (ویدیو و تلفن)</option><option value="video">ویدیویی</option><option value="phone">تلفنی</option></select>
    <button type="button" class="ensha-secondary-btn" data-clear-filters>پاک‌کردن فیلترها</button>
  </div>
  <div class="ensha-calendar-legend" aria-label="راهنمای رنگ موضوعات">@foreach($topics as $t)<span><i style="background:{{ preg_match('/^#[0-9a-fA-F]{3,8}$/',$t->color ?? '') ? $t->color : '#2563eb' }}"></i>{{ $t->name }}</span>@endforeach</div><div class="stage06-calendar-layout">
    <aside class="stage06-mini" aria-label="تقویم شمسی"><div class="stage06-mini-head"><button type="button" data-month-prev aria-label="ماه قبل">›</button><strong data-month-title></strong><button type="button" data-month-next aria-label="ماه بعد">‹</button></div><div class="stage06-mini-grid" data-month-grid></div><p>برای انتخاب روز کلیک کنید.</p></aside>
    <div class="stage06-calendar-main"><p data-error role="alert"></p><p data-loading role="status">در حال دریافت برنامه…</p><div id="stage06-daypilot"></div><div id="stage06-month" hidden></div></div>
  </div>
</section>

@endsection
@push('scripts')<script defer src="{{ asset('js/calendar-focus.js').'?v=0.34.1' }}"></script><script src="{{ asset('assets/vendors/daypilot/daypilot-javascript.min.js').'?v=0.35.1' }}"></script><script src="{{ asset('js/stage06-scheduler.js').'?v=0.35.1' }}"></script>@endpush
