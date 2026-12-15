@extends('layouts.app',['title'=>'گزارش‌ساز آزمون‌ها'])
@push('head')
<style>
.report-home{max-width:1260px;margin:auto;direction:rtl}.report-home *{box-sizing:border-box}.rh-top{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:20px}.rh-top h1{font-weight:800;font-size:1.55rem;color:#1f304c;margin:0}.rh-muted{font-size:.83rem;color:#64748b;margin:5px 0 0}.rh-new{background:#1e3a5f;color:#fff!important;border-radius:12px;padding:12px 19px;text-decoration:none!important;font-weight:700;white-space:nowrap}.rh-actions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:18px 0 24px}.rh-action{display:flex;align-items:center;gap:13px;border:1px solid #e1e7ee;border-radius:13px;background:#fff;padding:15px 16px;text-decoration:none!important;color:#21334a!important;transition:border-color .15s}.rh-action:hover{border-color:#7995b6}.rh-icon{width:39px;height:39px;background:#f0f5fa;border-radius:11px;display:grid;place-items:center;font-size:1.3rem;color:#315d81;flex-shrink:0}.rh-action strong{display:block;font-size:.96rem}.rh-action small{display:block;color:#6d7b8c;margin-top:4px;font-size:.76rem}.rh-section{display:flex;align-items:center;justify-content:space-between;margin:20px 0 10px;gap:10px}.rh-section h2{font-size:1.12rem;font-weight:800;margin:0}.rh-count{font-size:.8rem;color:#64748b}.rh-table-wrap{border:1px solid #e2e8f0;background:#fff;border-radius:14px;overflow-x:auto}.rh-table{width:100%;border-collapse:collapse;text-align:right;min-width:620px}.rh-table th{background:#f7f9fc;color:#52647b;font-size:.8rem;padding:13px 16px;border-bottom:1px solid #e2e8f0}.rh-table td{padding:14px 16px;border-bottom:1px solid #edf1f5;font-size:.88rem;vertical-align:middle}.rh-table tr:last-child td{border-bottom:0}.rh-title{font-weight:700;color:#1f304c}.rh-link{color:#17638a!important;text-decoration:none!important;font-weight:700}.rh-del{background:#fff;color:#ad3434;border:1px solid #f0c7c7;border-radius:8px;padding:7px 12px;cursor:pointer}.rh-del:hover{background:#fff1f1}.rh-tools{display:flex;align-items:center;gap:9px;white-space:nowrap}.rh-filter{padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;margin-top:12px}.rh-empty{padding:30px;text-align:center;color:#64748b}.rh-success{background:#effbf3;color:#166534;border:1px solid #b8e2c4;padding:12px;border-radius:10px;margin-bottom:14px}@media(max-width:620px){.rh-actions{grid-template-columns:1fr}.rh-top h1{font-size:1.3rem}.rh-action{padding:13px}}
</style>
@endpush
@section('content')
<div class="report-home">
<div class="rh-top"><div><h1>گزارش‌ساز آزمون‌ها</h1><p class="rh-muted">مدیریت قالب‌های گزارش و دسترسی به پرونده‌های آزمون‌دهندگان</p></div>@if($centreId)<a class="rh-new" href="{{ route('assessment-reports.create',['centre_id'=>$centreId]) }}">＋ گزارش جدید</a>@endif</div>
@if($centres->isNotEmpty())<form method="GET" class="rh-filter"><label for="report-centre">مرکز فعال: </label><select id="report-centre" name="centre_id" onchange="this.form.submit()"><option value="">انتخاب مرکز</option>@foreach($centres as $c)<option value="{{ $c->id }}" @selected($centreId===$c->id)>{{ $c->name }}</option>@endforeach</select></form>@endif
@if($centreId)
<div class="rh-actions">
<a class="rh-action" href="{{ route('marriage.test-takers') }}"><span class="rh-icon">☷</span><span><strong>همه آزمون‌دهندگان</strong><small>آزمون‌های تکمیل‌شده، انتخاب و مشاهده گزارش</small></span></a>
<a class="rh-action" href="{{ route('marriage.index') }}"><span class="rh-icon">♡</span><span><strong>پرونده‌های مشاوره ازدواج</strong><small>پرونده زوج‌ها و وضعیت سه آزمون هر نفر</small></span></a>
</div>
@if(session('success'))<div class="rh-success">{{ session('success') }}</div>@endif
<div class="rh-section"><h2>قالب گزارشات</h2><span class="rh-count">{{ $templates->count() }} قالب</span></div>
<div class="rh-table-wrap"><table class="rh-table"><thead><tr><th>عنوان قالب گزارش</th><th>نسخه</th><th>آخرین تغییر</th><th>عملیات</th></tr></thead><tbody>
@forelse($templates as $t)
<tr><td><span class="rh-title">{{ $t->title }}</span></td><td>{{ $t->revision }}</td><td>{{ $t->updated_at?->format('Y/m/d') }}</td><td><div class="rh-tools"><a class="rh-link" href="{{ route('assessment-reports.edit',$t) }}">ویرایش</a><form method="POST" action="{{ route('assessment-reports.destroy',$t) }}" onsubmit="return confirm('آیا از حذف این قالب اطمینان دارید؟ گزارش‌های قبلاً ساخته‌شده حفظ می‌شوند.')">@csrf @method('DELETE')<button type="submit" class="rh-del">حذف</button></form></div></td></tr>
@empty<tr><td colspan="4" class="rh-empty">هنوز قالب گزارشی ساخته نشده است. با «گزارش جدید» شروع کنید.</td></tr>@endforelse
</tbody></table></div>
@endif
</div>
@endsection
