@extends('layouts.app', ['title'=>'جزئیات نوبت'])
@push('head')<link rel="stylesheet" href="{{ asset('css/stage09-finance.css').'?v=0.21.0' }}"><link rel="stylesheet" href="{{ asset('css/appointment-tests-04420.css') }}?v=0.44.20">@endpush
@section('content')
@include('appointments.partials.nav')
<div class="ensha-page-heading"><div><span class="ensha-eyebrow" dir="ltr">{{ $appointment->public_id ?: $appointment->appointment_number }}</span><h2>{{ $appointment->client?->user?->display_name }}</h2><p>{{ $appointment->topic_name_snapshot ?: $appointment->topic?->name }} با {{ $appointment->counselor?->display_name }}</p></div></div>
<section class="ensha-card" style="padding:22px"><div class="grid gap-4 md:grid-cols-3"><div><strong>شروع</strong><p>{{ $appointment->starts_at->format('Y-m-d H:i') }}</p></div><div><strong>پایان</strong><p>{{ $appointment->ends_at->format('Y-m-d H:i') }}</p></div><div><strong>وضعیت</strong><p>{{ $appointment->status_snapshot ?: $appointment->status }}</p></div><div><strong>شیوه</strong><p>{{ ['in_person'=>'حضوری','phone'=>'تلفنی','video'=>'ویدیویی'][$appointment->mode] ?? $appointment->mode }}</p></div><div><strong>اتاق</strong><p>{{ $appointment->slot?->room?->name ?: '—' }}</p></div><div><strong>قیمت پایه / نهایی</strong><p>{{ number_format($appointment->base_price) }} / {{ number_format($appointment->final_price) }} ریال</p></div><div><strong>پرداخت / مانده</strong><p>{{ number_format($appointment->paid_amount) }} / {{ number_format($appointment->balance_amount) }} ریال</p></div><div><strong>پرونده</strong><p>@if($appointment->client?->profile_state==='minimal')<a href="{{ route('stage06.clients.edit',$appointment->client) }}">⚠ ناقص؛ تکمیل کنید</a>@else کامل @endif</p></div></div></section>
@if($canManageTestLinks)
<section class="ensha-card ap-test-section" id="appointment-tests">
<div class="ap-test-head"><div><span>مدیریت آزمون‌ها</span><h3>آزمون‌ها و تحلیل‌های مراجعه‌کننده</h3><p>لینک‌های خصوصی تنها با دکمه کپی یا ارسال در دسترس هستند.</p></div><div class="ap-test-summary"><strong>{{ $appointmentTests->where('status','submitted')->count() }}</strong><small>آزمون تکمیل‌شده از {{ $appointmentTests->count() }}</small></div></div>
<div class="ap-test-grid">
@forelse($appointmentTests as $test)
@php($testUrl=$appointmentTestUrls->get($test->public_id))
<article class="ap-test-card {{ $test->status==='submitted'?'is-complete':'' }}">
  <div class="ap-test-card-head"><div><small>{{ $test->client?->user?->display_name }}</small><h4>{{ $test->assessment?->title }}</h4></div><span class="ap-test-status">{{ ['not_started'=>'شروع‌نشده','in_progress'=>'در حال انجام','submitted'=>'✓ تکمیل‌شده','expired'=>'منقضی'][$test->status]??$test->status }}</span></div>
  @if($test->status==='submitted')<p class="ap-test-score">نمره: <b>{{ $test->score??'در انتظار بررسی' }}</b> · {{ $test->result_label?:'تحلیل نهایی هنوز آماده نیست' }}</p>@endif
  <div class="ap-test-actions">
    @if($testUrl)
      <button type="button" data-copy-test-link="{{ $testUrl }}">کپی لینک</button>
      <form method="POST" action="{{ route('assessment-links.send',$test) }}" data-assessment-sender data-message="{{ 'لینک آزمون «'.($test->assessment?->title??'آزمون').'»: '.$testUrl }}">@csrf
        <label>روش ارسال<select data-delivery-method>@if(\App\Services\Messengers\EitaaDelivery::enabled((int)$appointment->centre_id,'assessment_single'))<option value="eitaa">ارسال از طریق ایتا</option>@endif<option value="copy">کپی برای ارسال دستی</option><option value="whatsapp">اشتراک در واتساپ</option><option value="telegram">اشتراک در تلگرام</option>@if($appointmentSmsProviders)<option value="sms">ارسال پیامک</option>@endif</select></label>
        @if($appointmentSmsProviders)<label data-sms-provider hidden>سامانه پیامک<select name="delivery_driver">@foreach($appointmentSmsProviders as $driver=>$label)<option value="{{ $driver }}">{{ $label }}</option>@endforeach</select></label>@endif
        <button class="ap-test-primary">ارسال / کپی</button>
      </form>
    @else<small>آدرس صفحه آزمون وردپرس تنظیم نشده است.</small>@endif
    @if($test->status==='submitted')<a class="ap-test-analysis" href="{{ route('assessment-insights.staff',$test) }}">مشاهده تحلیل</a>@else<span class="ap-test-muted">نتیجه پس از ثبت نهایی ظاهر می‌شود.</span>@endif
  </div>
</article>
@empty <div class="ap-test-empty">برای این مراجعه‌کننده هنوز آزمونی فعال نشده است.</div>
@endforelse
</div>
@if($appointmentBundles->count())<h4 class="ap-test-subtitle">بسته‌های آزمون</h4><div class="ap-test-bundles">@foreach($appointmentBundles as $bundle)
@php($bundleMessageAll=$linkService->bundleMessage($bundle,'all'))
@php($bundleMessageFirst=$linkService->bundleMessage($bundle,'first'))
<article class="ap-test-bundle"><div><small>بسته آزمون</small><h4>{{ $bundle->snapshot['title']??'آزمون' }}</h4><p>ارسال تمام لینک‌ها یا فقط اولین آزمون باقی‌مانده</p></div>
<form method="POST" action="{{ route('assessment-links.bundle-send',$bundle) }}" data-assessment-sender data-message-all="{{ $bundleMessageAll }}" data-message-first="{{ $bundleMessageFirst }}">@csrf
<label>لینک‌های ارسالی<select name="delivery_mode"><option value="all">همه آزمون‌ها</option><option value="first">فقط اولین آزمون باقی‌مانده</option></select></label>
<label>روش ارسال<select data-delivery-method>@if(\App\Services\Messengers\EitaaDelivery::enabled((int)$appointment->centre_id,'assessment_bundle'))<option value="eitaa">ارسال از طریق ایتا</option>@endif<option value="copy">کپی برای ارسال دستی</option><option value="whatsapp">اشتراک در واتساپ</option><option value="telegram">اشتراک در تلگرام</option>@if($appointmentSmsProviders)<option value="sms">ارسال پیامک</option>@endif</select></label>
@if($appointmentSmsProviders)<label data-sms-provider hidden>سامانه پیامک<select name="delivery_driver">@foreach($appointmentSmsProviders as $driver=>$label)<option value="{{ $driver }}">{{ $label }}</option>@endforeach</select></label>@endif
<button class="ap-test-primary">ارسال / کپی بسته</button>
</form></article>
@endforeach</div>@endif
</section>
@endif
@if(auth()->user()->hasPermission('session_reports.view'))<section class="ensha-card mt-4" style="padding:22px"><div class="flex items-center justify-between gap-3"><div><h3 class="text-lg font-semibold">گزارش جلسه</h3><p class="text-muted-foreground">ثبت گزارش متنی، فرم سریع و مشاهده سوابق این نوبت.</p></div><a class="ensha-primary-btn" href="{{ route('counselor.reports.show',$appointment) }}">بازکردن گزارش جلسه</a></div></section>@endif
@if(auth()->user()->hasPermission('payments.view'))@include('appointments.partials.payments')@endif
@if(auth()->user()->hasPermission('compensation_snapshots.view') && $appointment->compensationSnapshot)
<section class="ensha-card mt-4" style="padding:22px"><div class="flex items-center justify-between gap-3"><div><h3 class="text-lg font-semibold">Snapshot سهم جلسه</h3><p class="text-muted-foreground">این ارقام هنگام تکمیل جلسه قفل شده و با تغییر قانون یا تعرفه عوض نمی‌شوند.</p></div><span class="kt-badge kt-badge-success">قفل‌شده</span></div><div class="grid gap-4 md:grid-cols-4 mt-5"><div><strong>مبلغ مبنا</strong><p>{{ number_format($appointment->compensationSnapshot->gross_amount) }} ریال</p></div><div><strong>سهم مرکز</strong><p>{{ number_format($appointment->compensationSnapshot->centre_share_amount) }} ریال</p></div><div><strong>سهم مشاور</strong><p>{{ number_format($appointment->compensationSnapshot->counselor_share_amount) }} ریال</p></div><div><strong>قانون</strong><p>{{ data_get($appointment->compensationSnapshot->rule_snapshot,'name','قانون تاریخی') }} · نسخه {{ data_get($appointment->compensationSnapshot->rule_snapshot,'version','—') }}</p></div></div></section>
@endif
@if(auth()->user()->hasPermission('appointments.status'))<section class="ensha-card" style="padding:22px"><h3>تغییر وضعیت</h3><form method="POST" action="{{ route('appointments.transition',$appointment) }}" class="ensha-form-grid">@csrf @method('PATCH')<select name="status" required>@foreach($statuses as $status)@if($appointment->canTransitionTo($status->slug))<option value="{{ $status->slug }}">{{ $status->name }}</option>@endif @endforeach @foreach(\App\Models\Appointment::TRANSITIONS[$appointment->status] ?? [] as $slug)@if(!$statuses->contains('slug',$slug))<option value="{{ $slug }}">{{ $slug }}</option>@endif @endforeach</select><input name="reason" placeholder="دلیل / توضیح"><button class="ensha-primary-btn">ثبت وضعیت</button></form></section>@endif
<section class="ensha-card" style="padding:22px"><h3>تاریخچه وضعیت</h3><table class="ensha-table"><thead><tr><th>زمان</th><th>از</th><th>به</th><th>عامل</th><th>دلیل</th></tr></thead><tbody>@foreach($appointment->histories->sortByDesc('changed_at') as $history)<tr><td>{{ $history->changed_at?->format('Y-m-d H:i') }}</td><td>{{ $history->from_status ?: 'ایجاد' }}</td><td>{{ $history->to_status }}</td><td>{{ $history->actor?->display_name ?: 'سیستم' }}</td><td>{{ $history->reason ?: '—' }}</td></tr>@endforeach</tbody></table></section>
@endsection
@push('scripts')<script>
(()=>{const copy=async s=>{if(!s)return alert('لینک آزمون آماده نیست.');try{await navigator.clipboard.writeText(s);alert('لینک برای ارسال دستی کپی شد.');}catch(e){window.prompt('لینک را کپی کنید:',s);}};
document.querySelectorAll('[data-copy-test-link]').forEach(b=>b.addEventListener('click',()=>copy(b.dataset.copyTestLink)));
document.querySelectorAll('[data-assessment-sender]').forEach(f=>{
const selector=f.querySelector('[data-delivery-method]'),sms=f.querySelector('[data-sms-provider]');
const toggle=()=>{if(sms)sms.hidden=selector.value!=='sms';};selector.addEventListener('change',toggle);toggle();
f.addEventListener('submit',e=>{const method=selector.value;if(method==='eitaa'){e.preventDefault();const field=document.createElement('input');field.type='hidden';field.name='delivery_driver';field.value='eitaa';if(sms)sms.querySelector('select').disabled=true;f.append(field);f.submit();return;}if(method==='sms')return;e.preventDefault();const message=f.dataset.messageAll?(f.elements.delivery_mode?.value==='first'?f.dataset.messageFirst:f.dataset.messageAll):f.dataset.message;
if(method==='copy'){copy(message);return;}
const url=method==='whatsapp'?'https://api.whatsapp.com/send?text='+encodeURIComponent(message):'https://t.me/share/url?url='+encodeURIComponent('https://enshaa.ir/')+'&text='+encodeURIComponent(message);
window.open(url,'_blank','noopener,noreferrer');alert('صفحه اشتراک‌گذاری باز شد. ارسال نهایی را در پیام‌رسان تأیید کنید.');
});
});})();
</script><script src="{{ asset('js/stage07-clinical.js').'?v=0.19.0' }}"></script>@endpush
