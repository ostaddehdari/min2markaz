<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Centre;
use App\Models\CentreBranch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        if($user->role==='client')return app(ClientPortalController::class)->home($request);
        if($user->role==='test_manager'&&$user->hasPermission('tests.manage'))return app(AssessmentWorkspaceController::class)->index($request);
        if (\App\Support\CounselorPrivacy::isCounselor($user)) return app(CounselorPortalController::class)->home($request,app(\App\Services\JalaliDate::class));
        if ($user->role === 'secretary' && $user->hasPermission('appointments.view')) {
            return app(SecretaryCalendarController::class)->index($request);
        }
        if (in_array($user->assignedRole?->slug ?? $user->role, ['manager','finance'], true) && $user->hasPermission('finance.analytics.view')) {
            return app(FinancialReportController::class)->dashboard($request, app(\App\Services\FinancialReportingService::class));
        }

        $centreContext = $user->centre_id ? Centre::query()->withCount(['branches', 'roleAssignments'])->find($user->centre_id) : null;
        $staffAtCentre = fn () => User::query()
            ->where('is_active', true)->where('status', 'active')
            ->whereHas('roleAssignments', fn ($assignment) => $assignment
                ->where('centre_id', $user->centre_id)
                ->whereHas('role', fn ($role) => $role->where('slug', '!=', 'client')))
            ->count();
        $activeUsersAtCentre = fn (?string $role = null) => User::query()
            ->where('is_active', true)
            ->where('status', 'active')
            ->whereHas('roleAssignments', fn ($assignment) => $assignment
                ->where('centre_id', $user->centre_id)
                ->whereHas('role', fn ($roleQuery) => $roleQuery
                    ->where('is_active', true)
                    ->when($role, fn ($query) => $query->where('slug', $role))))
            ->count();
        $ownClients=\App\Models\Client::where('user_id',$user->id)->where('centre_id',$user->centre_id)->select('id');
        $testScope=\App\Models\AssessmentAssignment::where('centre_id',$user->centre_id);
        $metrics = match ($user->role) {
            'super_admin' => [
                ['label' => 'مرکز فعال', 'value' => Centre::where('is_active', true)->count(), 'icon' => 'ki-filled ki-geolocation', 'tone' => 'blue'],
                ['label' => 'شعب فعال', 'value' => CentreBranch::where('is_active', true)->count(), 'icon' => 'ki-filled ki-map', 'tone' => 'emerald'],
                ['label' => 'کاربران فعال', 'value' => User::where('is_active', true)->where('status', 'active')->count(), 'icon' => 'ki-filled ki-people', 'tone' => 'amber'],
                ['label' => 'رویدادهای امروز', 'value' => AuditLog::whereDate('created_at', today())->count(), 'icon' => 'ki-filled ki-chart-line-up', 'tone' => 'rose'],
            ],
            'manager' => [
                ['label' => 'کاربران مرکز', 'value' => $activeUsersAtCentre(), 'icon' => 'ki-filled ki-people', 'tone' => 'blue'],
                ['label' => 'کارکنان فعال', 'value' => $staffAtCentre(), 'icon' => 'ki-filled ki-profile-user', 'tone' => 'emerald'],
                ['label' => 'شعب فعال', 'value' => CentreBranch::where('centre_id', $user->centre_id)->where('is_active', true)->count(), 'icon' => 'ki-filled ki-geolocation', 'tone' => 'amber'],
                ['label' => 'مشاور فعال', 'value' => $activeUsersAtCentre('counselor'), 'icon' => 'ki-filled ki-security-user', 'tone' => 'violet'],
            ],
            'secretary' => [
                ['label' => 'کارکنان مرکز', 'value' => $staffAtCentre(), 'icon' => 'ki-filled ki-profile-user', 'tone' => 'blue'],
                ['label' => 'مراجعین فعال', 'value' => $activeUsersAtCentre('client'), 'icon' => 'ki-filled ki-people', 'tone' => 'emerald'],
                ['label' => 'شعب فعال', 'value' => CentreBranch::where('centre_id', $user->centre_id)->where('is_active', true)->count(), 'icon' => 'ki-filled ki-geolocation', 'tone' => 'amber'],
                ['label' => 'مشاور فعال', 'value' => $activeUsersAtCentre('counselor'), 'icon' => 'ki-filled ki-security-user', 'tone' => 'violet'],
            ],
            'finance' => [
                ['label' => 'صندوق و دریافت‌ها', 'value' => 'فعال', 'icon' => 'ki-filled ki-wallet', 'tone' => 'blue'],
                ['label' => 'مرکز', 'value' => $user->centre?->name ?? '—', 'icon' => 'ki-filled ki-geolocation', 'tone' => 'emerald'],
                ['label' => 'مراجعین فعال', 'value' => $activeUsersAtCentre('client'), 'icon' => 'ki-filled ki-people', 'tone' => 'amber'],
                ['label' => 'مشاور فعال', 'value' => $activeUsersAtCentre('counselor'), 'icon' => 'ki-filled ki-security-user', 'tone' => 'violet'],
            ],
            'counselor' => [
                ['label' => 'نوبت‌های امروز', 'value' => '—', 'icon' => 'ki-filled ki-calendar-tick', 'tone' => 'blue'],
                ['label' => 'مراجعین من', 'value' => '—', 'icon' => 'ki-filled ki-people', 'tone' => 'emerald'],
                ['label' => 'ساعات قابل رزرو', 'value' => '—', 'icon' => 'ki-filled ki-time', 'tone' => 'amber'],
                ['label' => 'کارکرد ماه', 'value' => '—', 'icon' => 'ki-filled ki-chart-line-up', 'tone' => 'violet'],
            ],
            'test_manager' => [
                ['label' => 'تست‌های فعال', 'value' => \App\Models\Assessment::where('centre_id',$user->centre_id)->where('status','published')->count(), 'icon' => 'ki-filled ki-book-open', 'tone' => 'blue'],
                ['label' => 'ارسال‌های امروز', 'value' => (clone $testScope)->whereDate('submitted_at',today())->count(), 'icon' => 'ki-filled ki-send', 'tone' => 'emerald'],
                ['label' => 'نتیجه آماده', 'value' => (clone $testScope)->where('status','submitted')->whereNotNull('score')->count(), 'icon' => 'ki-filled ki-chart-simple', 'tone' => 'amber'],
                ['label' => 'نیازمند بررسی', 'value' => (clone $testScope)->where('status','submitted')->whereNull('score')->count(), 'icon' => 'ki-filled ki-information-2', 'tone' => 'rose'],
            ],
            'client' => [
                ['label' => 'نوبت‌های آینده', 'value' => \App\Models\Appointment::whereIn('client_id',clone $ownClients)->where('starts_at','>',now())->whereNotIn('status',['cancelled','completed','no_show'])->count(), 'icon' => 'ki-filled ki-calendar-tick', 'tone' => 'blue'],
                ['label' => 'آزمون‌های من', 'value' => \App\Models\AssessmentAssignment::whereIn('client_id',clone $ownClients)->count(), 'icon' => 'ki-filled ki-notepad-edit', 'tone' => 'emerald'],
                ['label' => 'پرونده‌های من', 'value' => (clone $ownClients)->count(), 'icon' => 'ki-filled ki-folder', 'tone' => 'amber'],
                ['label' => 'پرداخت‌های من', 'value' => \App\Models\PaymentTransaction::whereIn('client_id',clone $ownClients)->where('kind','payment')->where('status','posted')->count(), 'icon' => 'ki-filled ki-wallet', 'tone' => 'violet'],
            ],
            default => [
                ['label' => 'نقش فعال', 'value' => $user->role_label, 'icon' => 'ki-filled ki-security-user', 'tone' => 'blue'],
                ['label' => 'مجوزهای من', 'value' => $user->assignedRole?->permissions()->where('permissions.is_active', true)->count() ?? 0, 'icon' => 'ki-filled ki-shield-tick', 'tone' => 'emerald'],
                ['label' => 'مرکز', 'value' => $user->centre?->name ?? 'سراسری', 'icon' => 'ki-filled ki-geolocation', 'tone' => 'amber'],
                ['label' => 'وضعیت حساب', 'value' => $user->status_label, 'icon' => 'ki-filled ki-check-circle', 'tone' => 'violet'],
            ],
        };

        $permissionBySlug = collect(config('panels.permission_menus', []))->pluck('permission', 'slug');
        $quickModules = collect(config('panels.menus.'.$user->role, []))
            ->filter(fn ($item) => isset($item['label']))
            ->filter(function ($item) use ($user, $permissionBySlug) {
                $slug = $item['slug'] ?? null;

                return ! $slug || ! $permissionBySlug->has($slug) || $user->hasPermission($permissionBySlug->get($slug));
            })
            ->merge(collect(config('panels.permission_menus', []))->filter(fn ($item) => $user->hasPermission($item['permission'])))
            ->reject(fn ($item) => $user->isSuperAdmin() && in_array($item['slug'] ?? '', ['staff','work-hours','fees','appointments','branches','centre-settings','monitoring','reports','finance-cashier','compensation-rules','settlements','payroll-reports','assessments','integrations','cases','client-duplicates','direct-payments','assessment-reports','assessment-workspace','clients'], true))
            ->unique('slug')
            ->take(6)
            ->values()
            ->all();

        $recentPeople = $user->isSuperAdmin() ? User::query()->with(['assignedRole', 'centre'])->latest()->limit(6)->get() : collect();

        $recentLogs = $user->role === 'super_admin'
            ? AuditLog::with('actor')->latest()->limit(8)->get()
            : collect();

        return view('dashboard.index', compact('user', 'metrics', 'recentLogs', 'recentPeople', 'quickModules', 'centreContext'));
    }

    public function module(Request $request, string $module): View
    {
        $user = $request->user();
        if (\App\Support\CounselorPrivacy::isCounselor($user)) return app(CounselorPortalController::class)->home($request,app(\App\Services\JalaliDate::class));
        $permissionBySlug = collect(config('panels.permission_menus', []))->pluck('permission', 'slug');
        $allowedMenus = collect(array_merge(
            config('panels.menus.common', []),
            config('panels.menus.'.$user->role, []),
            collect(config('panels.permission_menus', []))->filter(fn ($item) => $user->hasPermission($item['permission']))->all(),
        ))->filter(function ($item) use ($user, $permissionBySlug) {
            $slug = $item['slug'] ?? null;

            return ! $slug || ! $permissionBySlug->has($slug) || $user->hasPermission($permissionBySlug->get($slug));
        });
        $menu = $allowedMenus->first(fn ($item) => is_array($item) && ($item['slug'] ?? null) === $module);
        abort_unless($menu, 403, 'شما مجوز دسترسی به این بخش را ندارید.');
        $label = $menu['label'] ?? 'صفحه سامانه';

        return view('pages.placeholder', ['module' => $module, 'label' => $label]);
    }
}
