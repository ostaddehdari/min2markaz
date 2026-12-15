@extends('layouts.app',['title'=>'تحلیل آزمون مراجعه‌کننده'])
@push('head')<link rel="stylesheet" href="{{ asset('css/studio.css') }}?v=0.44.6"><link rel="stylesheet" href="{{ asset('css/report-layout-04413.css') }}?v=0.44.13"><link rel="stylesheet" href="{{ asset('css/assessment-insights-04420.css') }}?v=0.44.20">@endpush
@section('content')
<div class="insight-shell">
  <div class="insight-heading"><div><span class="insight-eyebrow">گزارش امن آزمون</span><h2>{{ $assignment->assessment?->title ?: 'آزمون' }}</h2><p>مراجعه‌کننده: {{ \App\Support\CounselorPrivacy::name($assignment->client?->user) }} · وضعیت: {{ $assignment->status==='submitted'?'ثبت نهایی شده':($assignment->status==='in_progress'?'در حال پاسخگویی':'شروع نشده') }}</p></div><a href="{{ $appointment ? route('counselor.clients.show',$appointment) : url()->previous() }}" class="ensha-secondary-btn">بازگشت</a></div>
  <div class="insight-metrics"><div><span>وضعیت آزمون</span><b>{{ $assignment->status==='submitted'?'تکمیل‌شده':'تکمیل‌نشده' }}</b></div><div><span>نمره ثبت‌شده</span><b>{{ $assignment->score ?? 'در انتظار نمره‌گذاری' }}</b></div><div><span>نتیجه</span><b>{{ $assignment->result_label ?: 'هنوز تعیین نشده' }}</b></div></div>
  @if($assignment->status!=='submitted')<div class="insight-notice">آزمون هنوز ثبت نهایی نشده است؛ تحلیل نهایی در دسترس نیست.</div>@endif
  @if($assignment->status==='submitted')
    @foreach(($assignment->result_payload['groups'] ?? []) as $group)<div class="insight-group"><strong>{{ $group['name'] ?? 'گروه' }}</strong><span>{{ $group['score'] ?? '—' }} · {{ $group['label'] ?? '' }}</span></div>@endforeach
    @if($document)
      <div class="insight-report"><header><div><h3>{{ $document->title }}</h3><p>تحلیل ثبت‌شده گزارش‌ساز</p></div><button type="button" onclick="window.print()">چاپ گزارش</button></header><div id="insight-report-body" class="report-paper"></div></div>
    @else<div class="insight-notice">پاسخ‌ها ثبت شده‌اند، اما سند تحلیل گزارش‌ساز هنوز آماده نیست. اگر این آزمون نیازمند بررسی مسئول تست است، پس از نمره‌گذاری تحلیل تولید می‌شود.</div>@endif
  @endif
</div>
@if($document)
<script type="application/json" id="insight-report-json">{!! json_encode($document->snapshot,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) !!}</script>
<script src="{{ asset('js/report-visuals.js') }}?v=0.36.0"></script><script src="{{ asset('js/report-renderer.js') }}?v=0.44.13"></script>
<script>document.addEventListener('DOMContentLoaded',()=>{try{const data=JSON.parse(document.getElementById('insight-report-json').textContent);EnshaReport.render(document.getElementById('insight-report-body'),data);}catch(error){document.getElementById('insight-report-body').textContent='نمایش گرافیکی گزارش با مشکل مواجه شده است. لطفاً به مسئول آزمون اطلاع دهید.';}});</script>
@endif
@endsection
