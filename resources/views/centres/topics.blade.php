@extends('layouts.app', ['title' => 'موضوعات و تعرفه — '.$centre->name])

@push('head')
<link rel="stylesheet" href="{{ asset('css/centre-topics-04417.css') }}?v=0.47.3">
@endpush

@section('content')
<div class="ct-page" id="centre-topic-manager" data-category-url="{{ route('centres.operations.category', $centre) }}" data-topic-url="{{ route('centres.operations.topic', $centre) }}" data-csrf="{{ csrf_token() }}">
    <div class="ct-heading">
        <div><span class="ct-eyebrow">مدیریت مرکز / {{ $centre->name }}</span><h1>موضوعات و تعرفه</h1><p>دسته‌بندی درختی، تعرفه و شیوه ارائه، و تخصیص موضوع به مشاوران در یک صفحه</p></div>
        <div class="ct-stats"><span><strong>{{ $categories->count() }}</strong> دسته</span><span><strong>{{ $topics->count() }}</strong> موضوع</span><span><strong>{{ $mappings->where('is_active', 1)->count() }}</strong> تخصیص فعال</span></div>
    </div>

    @if(session('success'))<div class="ct-alert" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="ct-alert ct-alert-danger" role="alert"><strong>ثبت تغییرات انجام نشد:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="ct-tabs" role="tablist" aria-label="مدیریت موضوعات">
        <button type="button" class="ct-tab active" data-topic-tab="topics" role="tab" aria-selected="true"><i class="ki-filled ki-category"></i> دسته‌ها و موضوعات</button>
        <button type="button" class="ct-tab" data-topic-tab="assignments" role="tab" aria-selected="false"><i class="ki-filled ki-profile-user"></i> تخصص مشاوران <span class="ct-tab-count">{{ $mappings->count() }}</span></button>
        <button type="button" class="ct-tab" data-topic-tab="assessment-assignments" role="tab" aria-selected="false"><i class="ki-filled ki-notepad-edit"></i> تخصیص آزمون <span class="ct-tab-count">{{ $autoBundleRules->count() }}</span></button>
    </div>

    <section data-topic-pane="topics" class="ct-pane">
        <div class="ct-toolbar">
            <div class="ct-toolbar-search"><i class="ki-filled ki-magnifier"></i><input type="search" id="ct-search" placeholder="جست‌وجوی دسته یا موضوع…" aria-label="جست‌وجوی دسته یا موضوع"></div>
            <label class="ct-filter"><input type="checkbox" id="ct-show-inactive"> نمایش موضوعات غیرفعال</label>
            @if($canManage)
            <div class="ct-toolbar-actions"><button type="button" class="ct-btn ct-btn-outline" data-new-category><i class="ki-filled ki-folder-added"></i> دسته جدید</button><button type="button" class="ct-btn ct-btn-primary" data-new-topic><i class="ki-filled ki-plus"></i> موضوع جدید</button></div>
            @endif
        </div>
        <p class="ct-hint"><i class="ki-filled ki-information-2"></i> برای انتقال موضوع به دسته دیگر، ردیف موضوع را بکشید و روی ردیف دسته مقصد رها کنید. همچنین می‌توانید دسته را در فرم ویرایش موضوع عوض کنید.</p>
        <div class="ct-table-scroll">
        <table class="ct-table" aria-label="جدول درختی دسته‌ها و موضوعات" data-tree-table>
            <thead><tr><th><button type="button" class="ct-sort" data-tree-sort="name">دسته / موضوع ↕</button></th><th><button type="button" class="ct-sort" data-tree-sort="price">تعرفه ↕</button></th><th><button type="button" class="ct-sort" data-tree-sort="duration">مدت و نوع ارائه ↕</button></th><th><button type="button" class="ct-sort" data-tree-sort="status">وضعیت ↕</button></th><th>عملیات</th></tr></thead>
            <tbody>
            @php($roots = $categories->filter(fn ($c) => $c->parent_id === null))
            @foreach($roots as $category)
                @include('centres.partials.topic-category-row', ['category' => $category, 'depth' => 0])
            @endforeach
            @if($categories->isEmpty())<tr><td colspan="5" class="ct-empty">دسته‌ای ثبت نشده است.</td></tr>@endif
            </tbody>
        </table>
        </div>
        <div class="ct-footnote"><i class="ki-filled ki-shield-tick"></i> حذف دسته، موضوعات را به «عمومی» منتقل می‌کند. حذف یک موضوع، برای حفظ سوابق نوبت و مالی، آن را بایگانی و غیرفعال می‌کند.</div>
    </section>

    <section data-topic-pane="assignments" class="ct-pane" hidden>
        <div class="ct-section-head"><div><h2>تخصص مشاوران</h2><p>چند مشاور را هم‌زمان به یک موضوع تخصیص دهید؛ هر ردیف را جداگانه ویرایش یا حذف کنید.</p></div></div>
        <div class="ct-toolbar"><div class="ct-toolbar-search"><i class="ki-filled ki-magnifier"></i><input type="search" data-table-search="mappings" placeholder="جست‌وجوی مشاور یا موضوع…" aria-label="جست‌وجوی تخصص‌ها"></div>@if($canMap)<div class="ct-toolbar-actions"><button type="button" class="ct-btn ct-btn-primary" data-new-mapping>+ تخصیص جدید</button></div>@endif</div>
        @if($canMap)
        <form method="POST" action="{{ route('centres.appointments-settings.mappings.store', $centre) }}" data-create-action="{{ route('centres.appointments-settings.mappings.store', $centre) }}" data-update-base="{{ route('centres.operations.assign', $centre) }}" class="ct-mapping-form" id="ct-mapping-form" hidden>
            @csrf <input type="hidden" name="_method" value="PUT" disabled><input type="hidden" name="counselor_id" disabled><h3 data-mapping-form-title>تخصیص جدید</h3>
            <div class="ct-form-grid">
                <fieldset class="ct-counselor-picker"><legend>مشاوران <small data-mapping-help>چند نفر را انتخاب کنید.</small></legend><input type="search" data-counselor-search placeholder="جست‌وجوی مشاور…" aria-label="جست‌وجوی مشاور"><div class="ct-counselor-options">@foreach($counselors as $c)<label data-counselor-name="{{ mb_strtolower($c->name) }}"><input type="checkbox" name="counselor_ids[]" value="{{ $c->id }}"> {{ $c->name }}</label>@endforeach</div><button type="button" class="ct-link" data-select-all-counselors>انتخاب همهٔ نتایج</button></fieldset>
                <label>موضوع<select name="topic_id" required>@foreach($topics as $t)<option value="{{ $t->id }}">{{ $t->category_name }} / {{ $t->name }}{{ $t->is_active?'':' (غیرفعال)' }}</option>@endforeach</select></label>
                <label>تعرفه اختصاصی (ریال)<input type="number" name="price_override" min="0" placeholder="خالی = تعرفه عمومی"></label>
                <label>مدت اختصاصی (دقیقه)<input type="number" name="duration_override" min="1" max="1440" placeholder="خالی = مدت پیش‌فرض"></label>
                <label>معتبر از<input type="date" name="valid_from"></label>
                <label>معتبر تا<input type="date" name="valid_until"></label>
            </div>
            <div class="ct-mapping-actions"><label class="ct-switch"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> تخصیص فعال باشد</label><div class="ct-toolbar-actions"><button type="button" class="ct-btn ct-btn-outline" data-cancel-mapping>انصراف</button><button type="submit" class="ct-btn ct-btn-primary" data-mapping-submit>ثبت تخصیص‌ها</button></div></div>
        </form>
        @else
        <p class="ct-hint">برای ویرایش تخصیص‌ها، دسترسی مدیریت نوبت‌دهی مرکز لازم است.</p>
        @endif
        <div class="ct-table-scroll"><table class="ct-table" data-sortable-table="mappings"><thead><tr><th><button type="button" class="ct-sort" data-sort-col="0">مشاور ↕</button></th><th><button type="button" class="ct-sort" data-sort-col="1">موضوع ↕</button></th><th><button type="button" class="ct-sort" data-sort-col="2">تعرفه ↕</button></th><th><button type="button" class="ct-sort" data-sort-col="3">مدت ↕</button></th><th><button type="button" class="ct-sort" data-sort-col="4">اعتبار ↕</button></th><th><button type="button" class="ct-sort" data-sort-col="5">وضعیت ↕</button></th><th>عملیات</th></tr></thead><tbody>
        @forelse($mappings as $mapping)
        <tr data-table-row><td><strong>{{ $mapping->counselor_name }}</strong></td><td>{{ $mapping->topic_name }}</td><td data-sort-value="{{ $mapping->price_override ?? -1 }}">{{ $mapping->price_override!==null ? number_format($mapping->price_override).' ریال':'تعرفه عمومی' }}</td><td data-sort-value="{{ $mapping->duration_override ?? -1 }}">{{ $mapping->duration_override ? $mapping->duration_override.' دقیقه':'پیش‌فرض' }}</td><td>{{ $mapping->valid_from ?: 'همیشگی' }}{{ $mapping->valid_until ? ' تا '.$mapping->valid_until : '' }}</td><td data-sort-value="{{ $mapping->is_active ? 1 : 0 }}"><span class="ct-status {{ $mapping->is_active ? 'is-active':'is-inactive' }}">{{ $mapping->is_active ? 'فعال':'غیرفعال' }}</span></td><td><div class="ct-actions">@if($canMap)<button type="button" class="ct-link" data-edit-mapping data-counselor-id="{{ $mapping->user_id }}" data-topic-id="{{ $mapping->topic_id }}" data-price="{{ $mapping->price_override }}" data-duration="{{ $mapping->duration_override }}" data-from="{{ $mapping->valid_from }}" data-until="{{ $mapping->valid_until }}" data-active="{{ $mapping->is_active ? 1 : 0 }}">ویرایش</button><form method="POST" action="{{ route('centres.operations.mapping.delete',[$centre,$mapping->user_id,$mapping->topic_id]) }}" data-confirm="تخصص {{ $mapping->topic_name }} از {{ $mapping->counselor_name }} حذف شود؟ نوبت‌های ثبت‌شده باقی می‌مانند.">@csrf @method('DELETE')<button type="submit" class="ct-link ct-link-danger">حذف</button></form>@endif</div></td></tr>
        @empty<tr><td colspan="7" class="ct-empty">هنوز موضوعی به مشاوران تخصیص داده نشده است.</td></tr>@endforelse
        </tbody></table></div>
    </section>

    <section data-topic-pane="assessment-assignments" class="ct-pane" hidden>
        <div class="ct-section-head"><div><h2>تخصیص آزمون</h2><p>برای هر موضوع، یک آزمون تکی یا بستهٔ آزمون پس از ثبت نوبت فعال می‌شود. منشی می‌تواند آزمون تکی منتشرشده را مستقلاً نیز برای مراجع فعال کند.</p></div></div>
        <div class="ct-toolbar"><div class="ct-toolbar-search"><i class="ki-filled ki-magnifier"></i><input type="search" data-table-search="assessments" placeholder="جست‌وجوی موضوع، آزمون یا بسته…" aria-label="جست‌وجوی تخصیص آزمون"></div>@if($canManage)<div class="ct-toolbar-actions"><button type="button" class="ct-btn ct-btn-primary" data-new-bundle>+ تخصیص جدید</button></div>@endif</div>
        @if($canManage)
        <form method="POST" action="{{ route('centres.operations.auto-bundle',$centre) }}" class="ct-mapping-form" id="ct-bundle-form" hidden>@csrf<input type="hidden" name="old_topic_id" value="">
            <h3 data-bundle-form-title>تخصیص آزمون جدید</h3><p class="ct-hint">برای نوبت منشی فعال می‌شود؛ نوبت پرداختی پس از تأیید پرداخت فعال خواهد شد.</p>
            <div class="ct-form-grid">
                <label>موضوع مشاوره<select name="topic_id" required>@foreach($topics as $t)<option value="{{ $t->id }}">{{ $t->category_name }} / {{ $t->name }}</option>@endforeach</select></label>
                <label>نوع تخصیص<select data-assignment-kind><option value="test">آزمون تکی</option><option value="bundle">بسته آزمون</option></select></label>
                <label data-bundle-choice>بسته آزمون<select name="assessment_bundle_id"><option value="">انتخاب بسته</option>@foreach($availableBundles as $b)<option value="{{ $b->id }}">{{ $b->title }}</option>@endforeach</select></label>
                <label data-test-choice hidden>آزمون تکی<select name="assessment_id" disabled><option value="">انتخاب آزمون منتشرشده</option>@foreach($availableAssessments as $a)<option value="{{ $a->id }}">{{ $a->title }} · {{ $a->code }}</option>@endforeach</select></label>
                <label data-bundle-delivery>شیوه ارسال لینک بسته<select name="delivery_mode"><option value="all">همه لینک‌ها در یک پیام</option><option value="first">لینک آزمون اول</option></select></label>
            </div>
            <div class="ct-mapping-actions"><div><label class="ct-switch"><input type="checkbox" name="auto_assign" value="1" checked> فعال‌سازی خودکار</label><label class="ct-switch"><input type="checkbox" name="include_second_client" value="1" checked> تخصیص به مراجعه‌کننده دوم در مشاوره ازدواج</label></div><div class="ct-toolbar-actions"><button type="button" class="ct-btn ct-btn-outline" data-cancel-bundle>انصراف</button><button type="submit" class="ct-btn ct-btn-primary">ذخیره تخصیص آزمون</button></div></div>
        </form>
        @endif
        <div class="ct-table-scroll"><table class="ct-table" data-sortable-table="assessments"><thead><tr><th><button type="button" class="ct-sort" data-sort-col="0">موضوع ↕</button></th><th><button type="button" class="ct-sort" data-sort-col="1">آزمون یا بسته ↕</button></th><th><button type="button" class="ct-sort" data-sort-col="2">ارسال ↕</button></th><th><button type="button" class="ct-sort" data-sort-col="3">وضعیت ↕</button></th><th>عملیات</th></tr></thead><tbody>
        @forelse($autoBundleRules as $rule)
        <tr data-table-row><td>{{ $topics->firstWhere('id',$rule->topic_id)?->name??'موضوع حذف‌شده' }}</td><td>{{ $rule->assessment_id ? 'آزمون تکی: '.($availableAssessments->firstWhere('id',$rule->assessment_id)?->title??'آزمون غیرفعال') : 'بسته: '.($availableBundles->firstWhere('id',$rule->assessment_bundle_id)?->title??'بسته غیرفعال') }}</td><td>{{ $rule->assessment_id ? 'یک لینک' : ($rule->delivery_mode==='first'?'لینک اول':'همه لینک‌ها') }}</td><td data-sort-value="{{ $rule->auto_assign ? 1 : 0 }}"><span class="ct-status {{ $rule->auto_assign?'is-active':'is-inactive' }}">{{ $rule->auto_assign?'فعال':'غیرفعال' }}</span></td><td><div class="ct-actions">@if($canManage)<button type="button" class="ct-link" data-edit-bundle data-topic-id="{{ $rule->topic_id }}" data-bundle-id="{{ $rule->assessment_bundle_id }}" data-assessment-id="{{ $rule->assessment_id }}" data-delivery-mode="{{ $rule->delivery_mode }}" data-auto="{{ $rule->auto_assign ? 1 : 0 }}" data-second="{{ $rule->include_second_client ? 1 : 0 }}">ویرایش</button><form method="POST" action="{{ route('centres.operations.auto-bundle.delete',[$centre,$rule->topic_id]) }}" data-confirm="تخصیص خودکار این موضوع حذف شود؟ آزمون‌های قبلاً اختصاص‌یافته باقی می‌مانند.">@csrf @method('DELETE')<button type="submit" class="ct-link ct-link-danger">حذف</button></form>@endif</div></td></tr>
        @empty<tr><td colspan="5" class="ct-empty">هنوز آزمون یا بسته‌ای به موضوع مشاوره تخصیص داده نشده است.</td></tr>@endforelse
        </tbody></table></div>
    </section>


    @if($canManage)
    <dialog id="ct-category-dialog" class="ct-dialog" aria-labelledby="ct-category-title"><div class="ct-dialog-header"><div><span class="ct-eyebrow">دسته‌بندی درختی</span><h2 id="ct-category-title">دسته جدید</h2></div><button type="button" class="ct-close" data-close-dialog aria-label="بستن">×</button></div>
        <form method="POST" id="ct-category-form" action="{{ route('centres.operations.category', $centre) }}" class="ct-dialog-form">@csrf<input type="hidden" name="_method" value="POST" disabled>
            <label>نام دسته<input type="text" name="name" maxlength="120" required placeholder="مثلاً مشاوره فردی"></label>
            <label>دسته مادر<select name="parent_id"><option value="">دسته اصلی (بدون والد)</option>@foreach($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach</select></label>
            <p class="ct-hint">دسته‌ها می‌توانند چند سطح زیرمجموعه داشته باشند. انتقال به زیرمجموعه خود دسته مجاز نیست.</p>
            <div class="ct-dialog-footer"><button type="button" class="ct-btn ct-btn-outline" data-close-dialog>انصراف</button><button type="submit" class="ct-btn ct-btn-primary">ذخیره دسته</button></div>
        </form>
    </dialog>

    <dialog id="ct-topic-dialog" class="ct-dialog ct-dialog-wide" aria-labelledby="ct-topic-title"><div class="ct-dialog-header"><div><span class="ct-eyebrow">خدمت و تعرفه</span><h2 id="ct-topic-title">موضوع جدید</h2></div><button type="button" class="ct-close" data-close-dialog aria-label="بستن">×</button></div>
        <form method="POST" id="ct-topic-form" action="{{ route('centres.operations.topic', $centre) }}" class="ct-dialog-form">@csrf<input type="hidden" name="_method" value="POST" disabled>
        <div class="ct-form-grid">
            <label>دسته<select name="category_id" required>@foreach($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach</select></label>
            <label>نام موضوع<input type="text" name="name" maxlength="120" placeholder="مثلاً مشاوره استعدادیابی" required></label>
            <label>حداقل زمان (دقیقه)<input type="number" name="minimum_minutes" value="15" min="1" max="1440" required></label>
            <label>مدت جلسه (دقیقه)<input type="number" name="session_minutes" value="60" min="1" max="1440" required></label>
            <label>استراحت بین جلسات (دقیقه)<input type="number" name="break_minutes" value="0" min="0" max="240" required></label>
            <label>ظرفیت<input type="number" name="capacity" value="1" min="1" max="100" required></label>
            <label>تعرفه (ریال)<input type="number" name="price" value="0" min="0" required></label>
            <label>رنگ موضوع<input type="color" name="color" value="#2563eb" required></label>
        </div>
        <fieldset class="ct-fieldset"><legend>شیوه‌های مجاز نوبت</legend><label><input type="checkbox" name="allowed_modes[]" value="in_person" checked> حضوری</label><label><input type="checkbox" name="allowed_modes[]" value="phone"> تلفنی</label><label><input type="checkbox" name="allowed_modes[]" value="video"> ویدیویی</label></fieldset>
        <div class="ct-form-extras"><label class="ct-switch"><input type="hidden" name="requires_room" value="0"><input type="checkbox" name="requires_room" value="1" checked> جلسه حضوری نیازمند اتاق است</label><label class="ct-switch"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> موضوع فعال باشد</label></div>
        <div class="ct-dialog-footer"><button type="button" class="ct-btn ct-btn-outline" data-close-dialog>انصراف</button><button type="submit" class="ct-btn ct-btn-primary">ذخیره موضوع و تعرفه</button></div>
        </form>
    </dialog>
    @endif

    <script type="application/json" id="ct-categories-json">@json($categories)</script>
    <script type="application/json" id="ct-topics-json">@json($topics)</script>
</div>
@endsection

@push('scripts')<script src="{{ asset('js/centre-topics-04417.js') }}?v=0.48.3" defer></script>@endpush
