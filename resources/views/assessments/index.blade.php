@extends('layouts.app', ['title'=>'آزمون‌ساز'])
@push('head')<link rel="stylesheet" href="{{ asset('css/assessments.css').'?v=0.48.0' }}"><link rel="stylesheet" href="{{ asset('css/assessment-commerce.css') }}?v=0.48.0">@endpush
@section('content')
<div class="ensha-page-heading"><a class="ensha-secondary-btn" href="{{ route('assessment-commerce.index',['centre_id'=>request('centre_id',auth()->user()->centre_id)]) }}">بسته‌ها، فروش و تنظیمات مشاوره</a><a class="ensha-primary-btn" href="{{ route('assessment-reports.index') }}">گزارش‌ساز پیشرفته ←</a><a class="ensha-secondary-btn" href="{{ route('assessment-workspace.index') }}">میز کار نتایج ←</a></div>
<div class="ensha-page-heading assessment-heading">
    <div><span class="ensha-eyebrow">ENSHA / ASSESSMENT STUDIO</span><h2>آزمون‌ساز و گزارش‌ساز انشا</h2><p>آزمون را منتشر کنید و شناسه اتصال آن را در محصول WooCommerce قرار دهید؛ نسخه خریداری‌شده ثابت و قابل استناد می‌ماند.</p></div>
    <span class="assessment-security"><i class="ki-filled ki-shield-tick"></i> نسخه منتشرشده تغییرناپذیر</span>
</div>

<nav class="assessment-tabs" aria-label="بخش‌های آزمون‌ساز"><button type="button" data-assessment-tab="tests" class="is-active" aria-selected="true">آزمون‌ها</button><button type="button" data-assessment-tab="categories" aria-selected="false">دسته‌بندی آزمون‌ها</button></nav>
<div data-assessment-pane="tests">
<div class="assessment-actions">
    @if(auth()->user()->hasPermission('tests.manage'))<button type="button" class="ensha-primary-btn" data-creation-toggle="new" aria-expanded="false">＋ آزمون جدید</button><button type="button" class="ensha-secondary-btn" data-creation-toggle="ai" aria-expanded="false">ساخت آزمون با کمک هوش مصنوعی</button><button type="button" class="ensha-secondary-btn" data-creation-toggle="gravity" aria-expanded="false">ورود آزمون‌های گراویتی‌فرم</button>@endif
</div>
@if(auth()->user()->hasPermission('tests.manage'))
<section class="ensha-card assessment-section" data-creation-panel="new" hidden>
    <div class="assessment-section-head"><div><h3>ساخت آزمون جدید</h3><p>با ثبت این فرم، نسخه ۱ به‌صورت پیش‌نویس ایجاد می‌شود.</p></div></div>
    <form method="POST" action="{{ route('assessments.store') }}" class="assessment-form">@csrf
        @if(auth()->user()->isSuperAdmin())
            <label>مرکز<select name="centre_id" required><option value="">انتخاب مرکز</option>@foreach($centres as $centre)<option value="{{ $centre->id }}" @selected(old('centre_id')==$centre->id)>{{ $centre->name }}</option>@endforeach</select></label>
        @endif
        <label>کد آزمون<input name="code" dir="ltr" value="{{ old('code') }}" placeholder="BDI-II" required maxlength="80"><small>فقط حروف انگلیسی، عدد، خط تیره و نقطه</small></label>
        <label>عنوان<input name="title" value="{{ old('title') }}" required maxlength="200" placeholder="عنوان فارسی آزمون"></label>
        <label>دسته‌بندی<select name="category" data-category-path><option value="">بدون دسته</option></select><small>دسته و زیر‌دسته را همین پایین مدیریت کنید.</small></label>
        <label class="wide">توضیحات<textarea name="description" rows="3" maxlength="5000">{{ old('description') }}</textarea></label>
        <div class="wide"><button class="ensha-primary-btn"><i class="ki-filled ki-plus"></i> ساخت پیش‌نویس</button></div>
    </form>
</section>
<section class="ensha-card assessment-section" data-creation-panel="ai" hidden><h3>ساخت آزمون با کمک هوش مصنوعی</h3><p>فایل راهنما شامل همه فیلدها و تنظیمات را به هوش مصنوعی بدهید و JSON خروجی آن را وارد کنید. آزمون به‌صورت پیش‌نویس ساخته می‌شود.</p><a href="{{ route('assessments.ai-contract') }}" class="ensha-secondary-btn">دریافت JSON راهنمای هوش مصنوعی</a><form data-ai-create data-url="{{ route('assessments.import-json') }}">@csrf @if(auth()->user()->isSuperAdmin())<label>مرکز<select name="centre_id" required>@foreach($centres as $centre)<option value="{{ $centre->id }}">{{ $centre->name }}</option>@endforeach</select></label>@endif<label>فایل JSON<input type="file" accept="application/json,.json" data-ai-file></label><label>یا JSON را بچسبانید<textarea data-ai-json rows="8" dir="ltr" placeholder='{"schema":"ensha-assessment-v2","state":{...}}'></textarea></label><button class="ensha-primary-btn" type="submit">ایمپورت و ساخت پیش‌نویس</button><p data-ai-status role="status"></p></form></section>
@endif
@if(auth()->user()->hasPermission('tests.manage'))
<section class="ensha-card assessment-section" data-creation-panel="gravity" hidden style="padding:20px;margin-bottom:20px"><h3>سه آزمون گراویتی‌فرم</h3><p>تست شخصیت(من)، تست شخصیت(مردم) و تست الفت — هرکدام ۷۵ سؤال. ورود تکراری، نسخه موجود را تغییر نمی‌دهد.</p><form method="POST" action="{{ route('assessments.import-gravity') }}">@csrf
@if(auth()->user()->isSuperAdmin())<label>مرکز<select name="centre_id" required>@foreach($centres as $centre)<option value="{{ $centre->id }}">{{ $centre->name }}</option>@endforeach</select></label>@endif
<button class="ensha-primary-btn">واردکردن سه آزمون</button></form></section>
@endif

</div>
<div data-assessment-pane="categories" hidden>
<div class="assessment-actions"><button type="button" class="ensha-primary-btn" data-new-category>＋ دسته جدید</button></div>
<section class="ensha-card assessment-section" data-category-manager data-url="{{ url('/assessment-categories') }}" data-centre="{{ request('centre_id',auth()->user()->centre_id) }}"><h3>دسته‌بندی آزمون‌ها</h3><p>دسته و زیر‌دسته بسازید؛ انتخاب دسته والد، آزمون‌های زیر‌دسته‌های آن را هم نمایش می‌دهد.</p>
@if(auth()->user()->isSuperAdmin())<label>مرکز مدیریت دسته‌ها<select data-category-centre>@foreach($centres as $c)<option value="{{ $c->id }}" @selected(request('centre_id',auth()->user()->centre_id)==$c->id)>{{ $c->name }}</option>@endforeach</select></label>@endif
<div class="category-layout"><div data-category-tree role="tree" aria-label="درخت دسته‌بندی"></div><form data-category-editor><input type="hidden" name="id"><label>نام دسته<input name="name" maxlength="100" required></label><label>دسته والد<select name="parent_id"><option value="">دسته اصلی</option></select></label><div><button class="ensha-primary-btn">ذخیره دسته</button><button type="button" data-category-reset class="ensha-secondary-btn">دسته جدید</button></div></form></div><p role="status" data-category-status></p></section>
</div>
<div data-assessment-pane="tests">
<section class="ensha-card assessment-section" data-assessment-list>
    <div class="assessment-section-head"><div><h3>فهرست آزمون‌ها</h3><p>{{ number_format($assessments->total()) }} آزمون در محدوده دسترسی شما</p></div>
        <form method="GET" class="assessment-filter" data-list-filter><input type="hidden" name="centre_id" value="{{ request('centre_id',auth()->user()->centre_id) }}"><select name="category_id" data-category-filter><option value="">همه دسته‌ها</option></select><input name="q" value="{{ request('q') }}" placeholder="جست‌وجوی عنوان یا کد"><select name="status"><option value="">همه وضعیت‌ها</option><option value="draft" @selected(request('status')==='draft')>پیش‌نویس</option><option value="published" @selected(request('status')==='published')>منتشرشده</option></select><button class="ensha-secondary-btn">جست‌وجو</button></form>
    </div>
    <div class="overflow-x-auto"><table class="ensha-table"><thead><tr>
    @foreach(['title'=>'آزمون','code'=>'کد','status'=>'وضعیت','updated_at'=>'آخرین تغییر'] as $column=>$label)
        <th><a class="assessment-sort" href="{{ route('assessments.index', array_merge(request()->except('page'), ['sort'=>$column,'direction'=>request('sort')===$column && request('direction','desc')==='asc'?'desc':'asc'])) }}">{{ $label }} @if(request('sort')===$column){{ request('direction','desc')==='asc'?'↑':'↓' }}@else ↕ @endif</a></th>
    @endforeach
    <th>مرکز</th><th>دسته</th><th>نسخه‌ها</th><th>نسخه فعال</th><th>قیمت خرید</th><th>عملیات</th></tr></thead><tbody>
    @forelse($assessments as $assessment)
        <tr><td><strong>{{ $assessment->title }}</strong></td><td><code dir="ltr">{{ $assessment->code }}</code></td><td><span class="assessment-badge {{ $assessment->status }}">{{ $assessment->status==='published'?'منتشرشده':'پیش‌نویس' }}</span></td><td><time datetime="{{ $assessment->updated_at?->toIso8601String() }}">{{ $assessment->updated_at?->format('Y-m-d') }}</time></td><td>{{ $assessment->centre->name }}</td><td><select data-test-category-id data-id="{{ $assessment->id }}" data-centre="{{ $assessment->centre_id }}" data-current="{{ $assessment->category_id }}" aria-label="دسته آزمون {{ $assessment->title }}"><option value="{{ $assessment->category_id }}">{{ $assessment->category ?: 'بدون دسته' }}</option></select></td><td>{{ $assessment->versions_count }}</td><td>{{ $assessment->currentVersion ? 'نسخه '.$assessment->currentVersion->version_number : '—' }}</td><td class="assessment-price-cell">{{ number_format($assessment->sale_price) }} {{ $assessment->currency==='IRT'?'تومان':'ریال' }}<small>{{ $assessment->sale_enabled?'فروش فعال':'فروش غیرفعال' }}</small><button type="button" data-price="{{ json_encode(["url"=>route("assessments.commerce",$assessment),"centre_id"=>$assessment->centre_id,"title"=>$assessment->title,"sale_price"=>$assessment->sale_price,"currency"=>$assessment->currency,"sale_enabled"=>$assessment->sale_enabled,"report_template_id"=>$assessment->report_template_id,"deliver_report"=>$assessment->deliver_report],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) }}">قیمت و تحلیل</button></td><td class="assessment-row-actions"><a class="ensha-secondary-btn" href="{{ route('assessments.show',$assessment) }}">بازکردن سازنده</a>@if(auth()->user()->hasPermission('tests.manage') && $assessment->assignments_count===0)<form method="POST" action="{{ route('assessments.destroy',$assessment) }}" onsubmit="return confirm('آزمون بدون سابقه حذف شود؟')">@csrf @method('DELETE')<button type="submit" class="assessment-delete">حذف</button></form>@else <small>دارای سابقهٔ تست</small>@endif</td></tr>
    @empty<tr><td colspan="10" class="assessment-empty">هنوز آزمونی ثبت نشده است.</td></tr>@endforelse
    </tbody></table></div>
    {{ $assessments->links() }}
</section>
</div>
<dialog class="commerce-dialog" data-price-dialog><header><h3 data-price-title>قیمت و تحلیل آزمون</h3><button type="button" data-price-close>×</button></header><form method="post" data-price-form>@csrf<input type="hidden" name="centre_id">@include('assessments.partials.commerce-fields')<p>پس از ذخیره، همگام‌سازی محصولات و قیمت‌های وردپرس خودکار انجام می‌شود.</p><button class="ensha-primary-btn">ذخیره تنظیمات</button></form></dialog>
@endsection
@push('scripts')<script src="{{ asset('js/assessment-categories.js') }}?v=0.48.0"></script><script src="{{ asset('js/assessment-index.js') }}?v=0.48.0"></script>@endpush
