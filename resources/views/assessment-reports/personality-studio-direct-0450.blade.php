@extends('layouts.app',['title'=>'گزارش شخصیت‌شناسی من و مردم'])
@push('head')<link rel="stylesheet" href="{{ asset('css/studio.css') }}?v=0.44.10"><style>
.personality-report-direct{max-width:1240px;margin:auto;direction:rtl}.personality-report-direct .direct-actions{display:flex;gap:10px;flex-wrap:wrap;justify-content:space-between;margin-bottom:14px}.personality-report-direct .direct-actions a,.personality-report-direct .direct-actions button{border:1px solid #cfd5df;padding:7px 12px;border-radius:6px;background:white}.personality-report-direct .direct-diagnostics{background:#fffdf4;border:1px solid #e1d39c;padding:13px 16px;border-radius:8px;margin-bottom:14px}.personality-report-direct .direct-diagnostics ul{padding-inline-start:22px;list-style:disc}.personality-report-direct .report-paper{margin:0 auto;max-width:100%}@media print{.personality-report-direct .direct-actions,.personality-report-direct .direct-diagnostics{display:none!important}}
</style>@endpush
@section('content')
<div class="personality-report-direct">
  <div class="direct-actions">
    <a href="{{ url()->previous() }}">بازگشت به صفحه قبل</a>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a href="{{ route('personality437.short',$client) }}">گزارش مختصر</a>
      <a href="{{ route('personality437.detailed',$client) }}">گزارش مفصل</a>
      <button type="button" onclick="window.print()">چاپ / ذخیره PDF</button>
    </div>
  </div>
  @if(!($snapshot['readiness']['ready']??false))
  <div class="direct-diagnostics" role="alert"><strong>پاسخ‌های لازم برای محاسبه کامل نیستند.</strong>
    <p>تیپ {{ $type }}: تیپ اصلی {{ substr($type,0,1) }} با {{ $percent }}٪ و تیپ فرعی {{ substr($type,1,1) }} با {{ 100-(int)$percent }}٪ شناسایی شد.</p>
    <ul>
      @foreach(['self'=>'من','people'=>'مردم'] as $key=>$title)
        @php($diag=$snapshot['answer_diagnostics'][$key]??[])
        <li>آزمون {{ $title }}: {{ $diag['defined_questions']??0 }} سؤال در نسخه آزمون، {{ $diag['stored_responses']??0 }} پاسخ ثبت‌شده، {{ $diag['recognized_answers']??0 }} پاسخ عددی شناسایی‌شده؛ {{ $diag['required_source_questions']??75 }} سؤال منبع در فرمول موردنیاز است.
          @if(!empty($diag['missing_source_questions'])) شماره‌های ناقص: {{ implode('، ',array_slice($diag['missing_source_questions'],0,15)) }}{{ count($diag['missing_source_questions'])>15?' و ...':'' }} @endif
        @if(!empty($diag['unrecognized_questions'])) <strong>پاسخ‌هایی با مقیاس ناشناخته:</strong> {{ implode('، ',array_slice($diag['unrecognized_questions'],0,12)) }}. @endif
          @if(!empty($diag['duplicate_numbers'])) <strong>شماره‌های تکراری:</strong> {{ implode('، ',array_slice($diag['duplicate_numbers'],0,12)) }}. @endif
        </li>
      @endforeach
    </ul>
    <p>تا رفع نقص نگاشت یا تکمیل پاسخ‌ها، نمره‌های نامعتبر عمداً خالی می‌مانند.</p>
  </div>
  @endif
  <main class="report-paper" id="studio-personality-output"></main>
</div>
<script id="personality-report-snapshot" type="application/json">{!! json_encode($snapshot, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) !!}</script>
@endsection
@push('scripts')<script src="{{ asset('js/report-visuals.js') }}?v=0.44.10"></script><script src="{{ asset('js/report-renderer.js') }}?v=0.44.10"></script>
<script>const d=JSON.parse(document.getElementById('personality-report-snapshot').textContent);EnshaReport.render(document.getElementById('studio-personality-output'),d);</script>@endpush
