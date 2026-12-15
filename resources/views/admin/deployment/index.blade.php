@extends('layouts.app', ['title' => 'استقرار و نگهداری'])

@push('head')
<style>
    .deploy-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px}.deploy-stat{padding:18px;border:1px solid var(--tw-border-opacity,#e5e7eb);border-radius:14px;background:#fff}.deploy-stat small{display:block;color:#64748b;margin-bottom:7px}.deploy-stat strong{font-size:1.15rem}.deploy-status{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:.76rem;font-weight:700}.deploy-status.pass,.deploy-status.completed{background:#dcfce7;color:#166534}.deploy-status.warn,.deploy-status.running{background:#fef3c7;color:#92400e}.deploy-status.fail,.deploy-status.failed{background:#fee2e2;color:#991b1b}.deploy-checks{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:10px}.deploy-check{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:12px;border:1px solid #e5e7eb;border-radius:11px}.deploy-check p{margin:3px 0 0;color:#64748b;font-size:.78rem;overflow-wrap:anywhere}.deploy-actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:14px}.deploy-action{border:1px solid #e5e7eb;border-radius:14px;padding:16px}.deploy-action h4{font-weight:800;margin-bottom:6px}.deploy-action p{font-size:.82rem;color:#64748b;min-height:42px}.deploy-action input{width:100%;margin:10px 0}.deploy-code{direction:ltr;text-align:left;display:block;padding:12px;background:#0f172a;color:#dbeafe;border-radius:10px;overflow:auto;font:12px/1.8 monospace}.deploy-table{width:100%;border-collapse:collapse;min-width:820px}.deploy-table th,.deploy-table td{padding:11px;border-bottom:1px solid #e5e7eb;text-align:right;font-size:.8rem;vertical-align:top}.deploy-output{max-width:380px;white-space:pre-wrap;direction:ltr;text-align:left;font:11px/1.6 monospace;max-height:150px;overflow:auto}.deploy-danger{border-color:#fecaca;background:#fffafa}@media(max-width:720px){.deploy-action p{min-height:auto}}
</style>
@endpush

@section('content')
@php
    $source = $report['source'];
    $statusLabels = ['pass'=>'سالم','warn'=>'هشدار','fail'=>'خطا','completed'=>'موفق','running'=>'در حال اجرا','failed'=>'ناموفق'];
    $actionLabels = ['health'=>'سلامت','backup'=>'بکاپ','migrate'=>'Migration','cache'=>'Cache','apply'=>'استقرار','rollback'=>'بازگشت','pre_rollback_backup'=>'بکاپ پیش از بازگشت'];
    $schedulerCommand = '* * * * * '.$phpCli.' '.base_path('artisan').' schedule:run >> /dev/null 2>&1';
    $queueCommand = '* * * * * '.$phpCli.' '.base_path('artisan').' queue:work --stop-when-empty --max-time=50 --tries=3 >> /dev/null 2>&1';
@endphp

<div class="ensha-page-heading">
    <div><span class="ensha-eyebrow">فقط مدیر کل</span><h2>استقرار و نگهداری سامانه</h2><p>بکاپ، Migration، Cache، انتشار نسخه و بازگشت امن بدون اجرای دستور دلخواه.</p></div>
    <form method="POST" action="{{ route('admin.deployment.health') }}">@csrf<button class="ensha-secondary-btn" type="submit"><i class="ki-filled ki-pulse"></i> بررسی دوباره</button></form>
</div>

<section class="ensha-card mb-5">
    <section style="margin:12px 0;padding:16px;border:1px solid #dbeafe;border-radius:12px">
        <h3 style="font-weight:700;margin-bottom:8px">عیب‌یابی ورود پیامکی بدون ترمینال</h3>
        <p style="margin-bottom:10px">شماره واقعی فرم ورود را بررسی کنید؛ علت توقف درخواست OTP و آخرین مرحله آن بدون ارسال پیامک نمایش داده می‌شود.</p>
        <a class="ensha-primary-btn" href="{{ route('admin.deployment.otp-diagnostic') }}">بررسی شماره ورود OTP</a>
    </section>
    <div class="deploy-grid">
        <div class="deploy-stat"><small>نسخهٔ نصب‌شده</small><strong dir="ltr">{{ $source['current_version'] ?: 'نامشخص' }}</strong></div>
        <div class="deploy-stat"><small>نسخهٔ آماده در Git</small><strong dir="ltr">{{ $source['target_version'] ?: 'یافت نشد' }}</strong></div>
        <div class="deploy-stat"><small>سلامت حیاتی</small><span class="deploy-status {{ $report['ok'] ? 'pass' : 'fail' }}">{{ $report['ok'] ? 'آماده' : 'نیازمند رسیدگی' }}</span></div>
        <div class="deploy-stat"><small>Migration باقی‌مانده</small><strong>{{ count($report['pending_migrations']) }}</strong></div>
    </div>
</section>

<section class="ensha-card mb-5">
    <div class="report-card-head"><div><h3>وضعیت سامانه</h3><p>آخرین بررسی: {{ $report['checked_at']->format('Y-m-d H:i:s') }}</p></div></div>
    <div class="deploy-checks">
        @foreach($report['checks'] as $check)
            <div class="deploy-check">
                <div><strong>{{ $check['label'] }}</strong><p>{{ $check['detail'] }}</p></div>
                <span class="deploy-status {{ $check['status'] }}">{{ $statusLabels[$check['status']] ?? $check['status'] }}</span>
            </div>
        @endforeach
    </div>
</section>

<section class="ensha-card mb-5">
    <div class="report-card-head"><div><h3>عملیات مجاز</h3><p>برای هر عملیات تغییردهنده، رمز فعلی مدیر کل دوباره بررسی می‌شود.</p></div></div>
    <div class="deploy-actions">
        <form class="deploy-action" method="POST" action="{{ route('admin.deployment.backup') }}">@csrf
            <h4>تهیه بکاپ کامل</h4><p>دیتابیس، فایل‌های مدیریت‌شده و فایل محیطی را در فضای غیرعمومی ذخیره می‌کند.</p>
            <input class="kt-input" type="password" name="current_password" required autocomplete="current-password" placeholder="رمز فعلی مدیر کل">
            <button class="ensha-secondary-btn" type="submit">ساخت بکاپ</button>
        </form>
        <form class="deploy-action" method="POST" action="{{ route('admin.deployment.migrate') }}">@csrf
            <h4>اجرای Migration</h4><p>ابتدا بکاپ می‌گیرد، سپس Migrationهای باقی‌مانده را با rollback خودکار اجرا می‌کند.</p>
            <input class="kt-input" type="password" name="current_password" required autocomplete="current-password" placeholder="رمز فعلی مدیر کل">
            <button class="ensha-secondary-btn" type="submit">اجرای Migration</button>
        </form>
        <form class="deploy-action" method="POST" action="{{ route('admin.deployment.cache') }}">@csrf
            <h4>بازسازی Cache</h4><p>Cache تنظیمات، مسیرها، Viewها و رویدادها را پاک و دوباره بهینه می‌کند.</p>
            <input class="kt-input" type="password" name="current_password" required autocomplete="current-password" placeholder="رمز فعلی مدیر کل">
            <button class="ensha-secondary-btn" type="submit">بازسازی Cache</button>
        </form>
        <form class="deploy-action {{ $source['update_available'] ? '' : 'deploy-danger' }}" method="POST" action="{{ route('admin.deployment.apply') }}" data-deployment-confirm="نسخهٔ آماده پس از بکاپ کامل روی سایت زنده اعمال شود؟">@csrf
            <h4>اعمال نسخهٔ Git</h4><p>{{ ! $source['ready'] ? implode(' ', $source['errors']) : ($source['update_available'] ? 'نسخهٔ staging را نصب، Migration و Cache را اجرا و سلامت را کنترل می‌کند.' : 'نسخهٔ جدیدتری در staging وجود ندارد.') }}</p>
            <input class="kt-input" type="password" name="current_password" required autocomplete="current-password" placeholder="رمز فعلی مدیر کل">
            <button class="ensha-primary-btn" type="submit" @disabled(! $source['update_available'])>اعمال به‌روزرسانی</button>
        </form>
    </div>
</section>

<section class="ensha-card mb-5">
    <div class="report-card-head"><div><h3>تنظیم یک‌باره DirectAdmin</h3><p>Git نسخه را در staging می‌گذارد. این دو Cron، Scheduler و Queue را زنده نگه می‌دارند.</p></div></div>
    <p class="text-sm text-muted-foreground mb-2">مسیر staging در <code>DEPLOY_SOURCE_PATH</code>:</p>
    <code class="deploy-code">{{ $source['configured_path'] }}</code>
    <p class="text-sm text-muted-foreground mt-4 mb-2">Cron مربوط به Scheduler:</p>
    <code class="deploy-code">{{ $schedulerCommand }}</code>
    <p class="text-sm text-muted-foreground mt-4 mb-2">Cron مربوط به Queue در هاست اشتراکی:</p>
    <code class="deploy-code">{{ $queueCommand }}</code>
</section>

<section class="ensha-card">
    <div class="report-card-head"><div><h3>گزارش عملیات</h3><p>۲۵ عملیات اخیر همراه با نتیجه و امکان بازگشت کنترل‌شده.</p></div></div>
    <div class="overflow-auto">
        <table class="deploy-table">
            <thead><tr><th>#</th><th>عملیات</th><th>وضعیت</th><th>نسخه</th><th>کاربر/زمان</th><th>خروجی</th><th>بازگشت</th></tr></thead>
            <tbody>
            @forelse($runs as $run)
                <tr>
                    <td>{{ $run->id }}</td>
                    <td>{{ $actionLabels[$run->action] ?? $run->action }}</td>
                    <td><span class="deploy-status {{ $run->status }}">{{ $statusLabels[$run->status] ?? $run->status }}</span></td>
                    <td dir="ltr">{{ $run->from_version ?: '—' }} @if($run->target_version) → {{ $run->target_version }} @endif</td>
                    <td>{{ $run->user?->display_name ?: 'سیستم' }}<br><small dir="ltr">{{ optional($run->started_at)->format('Y-m-d H:i:s') }}</small></td>
                    <td><details><summary>مشاهده</summary><pre class="deploy-output">{{ $run->output ?: 'خروجی ثبت نشده است.' }}</pre></details></td>
                    <td>
                        @if($run->backup_path && $run->status === 'completed')
                            <form method="POST" action="{{ route('admin.deployment.rollback', $run) }}" data-deployment-confirm="دیتابیس و فایل‌ها به بکاپ عملیات #{{ $run->id }} برگردند؟ ابتدا یک بکاپ ایمنی جدید ساخته می‌شود.">@csrf
                                <input class="kt-input mb-2" type="password" name="current_password" required autocomplete="current-password" placeholder="رمز فعلی">
                                <button class="ensha-secondary-btn" type="submit">بازگشت</button>
                            </form>
                        @else — @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">هنوز عملیاتی ثبت نشده است.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-deployment-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
        if (!window.confirm(form.dataset.deploymentConfirm)) event.preventDefault();
    });
});
</script>
@endpush
