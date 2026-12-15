@extends('layouts.app', ['title' => 'ویرایش پروفایل '.$user->display_name])
@push('head')<link rel="stylesheet" href="{{ asset('css/user-profile-0475.css') }}?v=0.47.5">@endpush
@section('content')
<div class="ensha-page-heading"><div><a class="ensha-back-crumb" href="{{ $canAccount ? route('users.show',$user) : route('staff.index') }}">بازگشت</a><h2>پروفایل {{ $user->display_name }}</h2><p>اطلاعات حساب، معرفی‌نامهٔ سایت و قراردادهای مشاور در همین صفحه مدیریت می‌شوند.</p></div></div>
@if(session('success'))<div class="ensha-status success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ensha-status danger"><strong>ذخیره انجام نشد:</strong> {{ $errors->first() }}</div>@endif
<div class="ensha-profile-tabs" role="tablist" aria-label="بخش‌های پروفایل" data-profile-initial="{{ old('section')==='public'?'introduction':'profile' }}">
    <button type="button" data-profile-tab="profile" role="tab" aria-selected="true">پروفایل</button>
    @if($canStaff && $counselorCentres->isNotEmpty())<button type="button" data-profile-tab="introduction" role="tab" aria-selected="false">معرفی‌نامهٔ سایت</button><button type="button" data-profile-tab="contracts" role="tab" aria-selected="false">قراردادها</button>@endif
</div>
<section class="ensha-profile-pane" data-profile-pane="profile" role="tabpanel">
    <div class="ensha-card ensha-profile-block"><h3>تصویر کاربر</h3><div class="ensha-profile-avatar-row">@if($user->avatar_url)<img src="{{ $user->avatar_url }}" alt="عکس {{ $user->display_name }}" width="96" height="96">@else<span class="ensha-avatar-placeholder" aria-hidden="true">{{ mb_substr($user->display_name,0,1) }}</span>@endif
    <form method="POST" enctype="multipart/form-data" action="{{ route('users.avatar',$user) }}">@csrf<label>بارگذاری عکس JPG، PNG یا WebP (حداکثر ۲ مگابایت)<input class="kt-input" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required></label><button type="submit" class="ensha-secondary-btn">ذخیره عکس</button></form></div></div>
    @if($canAccount)
    <form method="POST" action="{{ route('users.update',$user) }}" class="ensha-card ensha-profile-block">@csrf @method('PUT')<h3>اطلاعات هویتی و نقش</h3>@include('users.partials.form')<div class="ensha-profile-actions"><button class="ensha-primary-btn" type="submit">ذخیره مشخصات حساب</button></div></form>
    @endif
    @if($canStaff)
    <form method="POST" action="{{ route('staff.update',$user) }}" class="ensha-card ensha-profile-block">@csrf @method('PUT')<input type="hidden" name="section" value="employment"><h3>اطلاعات همکاری و پرسنلی</h3>
        <div class="ensha-admin-grid">
            <label>کد پرسنلی<input class="kt-input" name="employee_code" maxlength="60" value="{{ old('employee_code',$user->staffProfile?->employee_code) }}"></label>
            <label>عنوان شغلی<input class="kt-input" name="job_title" maxlength="120" value="{{ old('job_title',$user->staffProfile?->job_title) }}"></label>
            <label>واحد سازمانی<input class="kt-input" name="department" maxlength="120" value="{{ old('department',$user->staffProfile?->department) }}"></label>
            <label>نوع همکاری<select class="kt-input" name="employment_type">@foreach(['contract'=>'قراردادی','employee'=>'استخدامی','part_time'=>'پاره‌وقت','volunteer'=>'داوطلب'] as $key=>$label)<option value="{{ $key }}" @selected(old('employment_type',$user->staffProfile?->employment_type ?? 'contract')===$key)>{{ $label }}</option>@endforeach</select></label>
            <label>شروع همکاری<input class="kt-input" type="date" name="start_date" value="{{ old('start_date',$user->staffProfile?->start_date?->format('Y-m-d')) }}"></label>
            <label>پایان همکاری<input class="kt-input" type="date" name="end_date" value="{{ old('end_date',$user->staffProfile?->end_date?->format('Y-m-d')) }}"></label>
            <label>ایمیل کاری<input class="kt-input" type="email" name="work_email" value="{{ old('work_email',$user->staffProfile?->work_email) }}"></label>
            <label>داخلی<input class="kt-input" name="extension" maxlength="20" value="{{ old('extension',$user->staffProfile?->extension) }}"></label>
            <label>تخصص<input class="kt-input" name="specialty" maxlength="180" value="{{ old('specialty',$user->staffProfile?->specialty) }}"></label>
            <label>شماره پروانه<input class="kt-input" name="license_number" maxlength="80" value="{{ old('license_number',$user->staffProfile?->license_number) }}"></label>
            <label class="ensha-full">یادداشت داخلی<textarea class="kt-input" name="internal_notes" maxlength="3000" rows="3">{{ old('internal_notes',$user->staffProfile?->internal_notes) }}</textarea></label>
        </div>
        <h4>محدودهٔ فعالیت هر نقش</h4><div class="ensha-admin-grid">@foreach($staffAssignments as $assignment)<label>{{ $assignment->role?->name }} · {{ $assignment->centre?->name }}<select class="kt-input" name="assignment_branches[{{ $assignment->id }}]"><option value="">همهٔ شعب مرکز</option>@foreach($branches->get($assignment->centre_id,collect()) as $branch)<option value="{{ $branch->id }}" @selected((int)old('assignment_branches.'.$assignment->id,$assignment->branch_id)===$branch->id)>{{ $branch->name }}{{ $branch->is_default?' (پیش‌فرض)':'' }}</option>@endforeach</select></label>@endforeach</div>
        <div class="ensha-profile-actions"><button class="ensha-primary-btn" type="submit">ذخیره همکاری</button></div>
    </form>
    @if($counselorCentres->isNotEmpty() && auth()->user()->hasPermission('appointments.view'))
    <div class="ensha-card ensha-profile-block"><h3>زمان‌های قابل رزرو مشاور</h3><p>برای نمایش ساعت‌های آزاد در وردپرس، ابتدا برنامهٔ هفتگی را ثبت کنید و برای موضوعی که شیوهٔ «تلفنی» آن فعال است، اسلات تلفنی بسازید. صرف تخصیص مشاور به تخصص، ساعت آزاد ایجاد نمی‌کند.</p>
        <div class="ensha-profile-links">@foreach($counselorCentres as $centre)<a class="ensha-secondary-btn" href="{{ route('centres.work-hours',$centre) }}">برنامهٔ کاری · {{ $centre->name }}</a>@endforeach
        <a class="ensha-primary-btn" href="{{ route('appointments.slots.index',['counselor_id'=>$user->id,'mode'=>'phone']) }}#generate">انتشار ساعت‌های تلفنی</a></div>
    </div>
    @endif
    @endif
</section>
@if($canStaff && $counselorCentres->isNotEmpty())
<section class="ensha-profile-pane" data-profile-pane="introduction" role="tabpanel" hidden>
    <form method="POST" action="{{ route('staff.update',$user) }}" class="ensha-card ensha-profile-block" data-public-form>@csrf @method('PUT')<input type="hidden" name="section" value="public">
        <h3>معرفی‌نامهٔ قابل نمایش در وردپرس</h3><p class="ensha-muted">نام، عکس و متن‌های این تب فقط پس از فعال کردن نمایش عمومی به سایت ارسال می‌شوند. اطلاعات استخدامی و یادداشت داخلی منتشر نمی‌شوند.</p>
        <div class="ensha-admin-grid">
            <label>نشانی یکتا (انگلیسی)<input class="kt-input" dir="ltr" name="public_slug" maxlength="160" value="{{ old('public_slug',$user->staffProfile?->public_slug ?: 'counselor-'.$user->id) }}"></label>
            <label>عنوان نمایشی<input class="kt-input" name="public_title" maxlength="190" value="{{ old('public_title',$user->staffProfile?->public_title) }}"></label>
            <label>ترتیب نمایش<input class="kt-input" type="number" min="0" max="100000" name="public_sort_order" value="{{ old('public_sort_order',$user->staffProfile?->public_sort_order ?? 100) }}"></label>
            <label>ویدئوی معرفی<input class="kt-input" dir="ltr" type="url" name="intro_video_url" maxlength="500" value="{{ old('intro_video_url',$user->staffProfile?->intro_video_url) }}"></label>
            <label class="ensha-full">معرفی کوتاه<textarea class="kt-input" name="short_bio" maxlength="500" rows="3">{{ old('short_bio',$user->staffProfile?->short_bio) }}</textarea></label>
        </div>
        @foreach(['biography'=>'زندگی‌نامه و معرفی','education'=>'تحصیلات و گواهی‌ها','experience'=>'سوابق حرفه‌ای','therapeutic_approach'=>'رویکرد مشاوره','booking_notice'=>'توضیح پیش از رزرو'] as $field=>$label)
            @include('users.partials.rich-editor',['field'=>$field,'label'=>$label])
        @endforeach
        <div class="ensha-admin-grid">
            <label>زبان‌ها (هر مورد یک خط)<textarea class="kt-input" name="languages_text" rows="3">{{ old('languages_text',implode("\n",$user->staffProfile?->languages ?? [])) }}</textarea></label>
            <label>گروه‌های مخاطب<textarea class="kt-input" name="audiences_text" rows="3">{{ old('audiences_text',implode("\n",$user->staffProfile?->audiences ?? [])) }}</textarea></label>
            <label>شیوه‌های جلسه<textarea class="kt-input" name="session_modes_text" rows="3">{{ old('session_modes_text',implode("\n",$user->staffProfile?->session_modes ?? [])) }}</textarea></label>
        </div>
        <div class="ensha-profile-flags"><label><input type="hidden" name="is_public" value="0"><input type="checkbox" name="is_public" value="1" @checked(old('is_public',$user->staffProfile?->is_public))> نمایش عمومی در سایت</label><label><input type="hidden" name="is_featured" value="0"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured',$user->staffProfile?->is_featured))> مشاور منتخب در اسلایدر</label></div>
        <div class="ensha-profile-actions"><button class="ensha-primary-btn" type="submit">ذخیره معرفی‌نامه</button></div>
    </form>
</section>
<section class="ensha-profile-pane" data-profile-pane="contracts" role="tabpanel" hidden>
    @if($canViewContracts)
    @foreach($counselorCentres as $centre)
    <section class="ensha-card ensha-profile-block"><h3>قرارداد و سهم مشاور · {{ $centre->name }}</h3><p class="ensha-muted">قانون سهم بر نوبت‌های مرکز در محدودهٔ موضوع و تاریخ مشخص‌شده اعمال می‌شود. نسخه‌های قبلی برای سوابق مالی حفظ می‌شوند.</p>
        @if($canManageContracts)
        <form method="POST" action="{{ route('centres.compensation-rules.store',$centre) }}" class="ensha-contract-form">@csrf<input type="hidden" name="return_user" value="{{ $user->id }}"><input type="hidden" name="counselor_id" value="{{ $user->id }}"><input type="hidden" name="beneficiary" value="counselor"><input type="hidden" name="calculation_type" value="percentage">
            <label>عنوان قرارداد<input class="kt-input" name="name" maxlength="150" required placeholder="مثلاً مشاوره فردی حضوری"></label>
            <label>موضوع مشاوره<select class="kt-input" name="topic_id"><option value="">همهٔ موضوع‌ها</option>@foreach($contractTopics->get($centre->id,collect()) as $topic)<option value="{{ $topic->id }}">{{ $topic->name }}</option>@endforeach</select></label>
            <label>سهم مشاور (درصد)<input class="kt-input" type="number" name="value" min="0.01" max="100" step="0.01" required placeholder="مثلاً ۷۰"></label>
            <label>شروع اعتبار<input class="kt-input" type="date" name="valid_from" value="{{ now()->toDateString() }}" required></label>
            <label>پایان اعتبار<input class="kt-input" type="date" name="valid_until"></label>
            <label class="ensha-full">سبک همکاری و شرایط تکمیلی<textarea class="kt-input" name="note" maxlength="2000" rows="3" placeholder="مثلاً حضوری، تلفنی، تعهدات و توضیحات توافق"></textarea></label>
            <p class="ensha-muted ensha-full">درصد باقی‌مانده سهم مرکز است. متن سبک همکاری توضیح قرارداد است؛ محاسبهٔ سهم بر اساس موضوع و تاریخ انجام می‌شود.</p>
            <div class="ensha-full"><button class="ensha-primary-btn" type="submit">ثبت نسخهٔ قرارداد</button></div>
        </form>@endif
        <div class="ensha-table-wrap"><table class="ensha-table"><thead><tr><th>عنوان و سبک</th><th>موضوع</th><th>سهم</th><th>اعتبار</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>@forelse($contractRules->where('centre_id',$centre->id) as $rule)<tr><td><strong>{{ $rule->name }}</strong><small>{{ $rule->note }}</small></td><td>{{ $rule->topic?->name ?: 'همهٔ موضوع‌ها' }}</td><td>{{ $rule->calculation_type==='percentage' ? number_format($rule->value/100,2).'٪ برای '.($rule->beneficiary==='counselor'?'مشاور':'مرکز') : number_format($rule->value).' ریال' }}</td><td>{{ $rule->valid_from?->format('Y-m-d') }} تا {{ $rule->valid_until?->format('Y-m-d') ?: 'نامحدود' }}</td><td>{{ $rule->is_active?'فعال':'غیرفعال' }}</td><td>@if($rule->is_active && $canManageContracts)<form method="POST" action="{{ route('centres.compensation-rules.retire',[$centre,$rule]) }}">@csrf @method('PATCH')<input type="hidden" name="return_user" value="{{ $user->id }}"><button class="ensha-secondary-btn" type="submit">پایان قرارداد</button></form>@endif</td></tr>@empty<tr><td colspan="6">هنوز قراردادی برای این مرکز ثبت نشده است.</td></tr>@endforelse</tbody></table></div>
    </section>
    @endforeach
    @else <div class="ensha-card ensha-profile-block">برای مشاهدهٔ قراردادها دسترسی قوانین سهم لازم است.</div> @endif
</section>
@endif
@endsection
@push('scripts')<script src="{{ asset('js/profile-fields-user.js') }}" defer></script><script src="{{ asset('js/user-profile-0475.js') }}?v=0.47.5" defer></script>@endpush
