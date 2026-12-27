@php
    $role = auth()->user()->role;
    $menus = config('panels.menus');
    $permissionBySlug = collect(config('panels.permission_menus', []))->pluck('permission', 'slug');
    $items = collect(array_merge($menus['common'] ?? [], $menus[$role] ?? []))
        ->reject(fn ($item) => $role === 'super_admin' && in_array($item['slug'] ?? '', ['profile', 'staff', 'work-hours', 'fees', 'appointments'], true))
        ->filter(function ($item) use ($permissionBySlug) {
            $slug = $item['slug'] ?? null;
            return ! $slug || ! $permissionBySlug->has($slug) || auth()->user()->hasPermission($permissionBySlug->get($slug));
        })->values()->all();
    $existingSlugs = collect($items)->pluck('slug')->filter();
    $permissionItems = collect(config('panels.permission_menus', []))
        ->filter(fn ($item) => auth()->user()->hasPermission($item['permission']))
        ->reject(fn ($item) => $role === 'super_admin' && in_array($item['slug'] ?? '', ['staff', 'work-hours', 'fees', 'appointments'], true))
        ->reject(fn ($item) => $existingSlugs->contains($item['slug']))
        ->values()->all();
    if ($permissionItems) {
        $items[] = ['section' => 'دسترسی‌های مجاز'];
        $items = array_merge($items, $permissionItems);
    }
    $hidden = ['branches','cases','client-duplicates'];
    if ($role === 'super_admin') $hidden=array_merge($hidden,['centre-settings','monitoring','reports','finance-cashier','compensation-rules','settlements','payroll-reports','assessments','integrations','audio-retention','fees','work-hours','appointments','direct-payments','assessment-reports','assessment-workspace','clients']);
    if ($role === 'manager') $hidden=array_merge($hidden,['centres','operations','fees','monitoring','reports']);
    if ($role === 'secretary') $hidden=array_merge($hidden,['operations','centres','fees','centre-operations','finance-cashier','direct-payments','clients','staff','appointments','attendance']);
    if ($role === 'counselor') $hidden=['appointments','centres','branches','clients','client-duplicates','centre-settings','fees','work-hours','monitoring','reports','users','staff','profile-fields','roles','permissions','assessments','assessment-reports','assessment-workspace'];
    $items=collect($items)->reject(fn($i)=>in_array($i['slug']??'',$hidden,true))->values()->all();
    if ($role==='super_admin') {
        $items=collect($items)->reject(fn($i)=>($i['slug']??'')==='financial-reports')->values()->all();
        $items[]=['section'=>'مالی'];$items[]=['label'=>'گزارش‌های مالی','slug'=>'system-finance','route'=>'admin.financial.index','icon'=>'ki-filled ki-chart-line-up'];
    }
    if ($role==='manager') {
        $settings=collect($items)->firstWhere('slug','appointments-settings');
        $items=collect($items)->reject(fn($i)=>($i['slug']??'')==='appointments-settings')->values()->all();
        foreach($items as $i=>$item) if(($item['section']??'')==='نوبت‌دهی' && $settings){array_splice($items,$i+1,0,[$settings]);break;}
    }
    $items=\App\Support\SidebarNavigation::arrange($items,$role,
        $role==='manager' && (bool)auth()->user()->centre_id && auth()->user()->hasPermission('integrations.manage'));
    if ($role==='manager' && auth()->user()->centre_id) {
        $items=array_merge([['section'=>'مدیریت وب‌سایت مرکز'],
            ...array_map(fn($section,$label)=>['slug'=>'website-'.$section,'label'=>$label,'website'=>$section,'icon'=>'ki-filled ki-element-11'],
                ['overview','pages','headers','footers','templates','menus','ai','export'],
                ['نمایش سایت','مدیریت برگه‌ها','هدرساز','فوترساز','سازنده قالب و دمو','منوساز','راهنمای هوش مصنوعی و JSON','دانلود فرانت مستقل'])],$items);
    }
    $activeFor = function (string $slug): bool {
        if(str_starts_with($slug,'website-'))return request()->routeIs('mind2.website') && ($slug==='website-'.(request()->route('section')??'overview'));
        return match ($slug) {
            'dashboard' => request()->routeIs('dashboard'),
            'audit-logs' => request()->routeIs('audit-logs.*'),
            'global-messengers' => request()->routeIs('admin.messengers.*'),
            'centre-messengers' => request()->routeIs('centres.messengers.*'),
            'auth-sms' => request()->routeIs('centres.auth-sms.*'),
            'system-finance' => request()->routeIs('admin.financial.*'),
            'profile' => request()->routeIs('profile.*'),
            'users' => request()->routeIs('users.*'),
            'roles' => request()->routeIs('roles.*'),
            'permissions' => request()->routeIs('permissions.*'),
            'profile-fields' => request()->routeIs('profile-fields.*'),
            'centres' => request()->routeIs('centres.index','centres.show','centres.details','centres.create','centres.edit'),
            'staff' => request()->routeIs('staff.*'),
            'clients' => request()->routeIs('clients.*'),
            'cases' => request()->routeIs('cases.*'),
            'client-duplicates' => request()->routeIs('clients.duplicates') || request()->routeIs('clients.merge'),
            'branches' => request()->routeIs('centres.branches.*'),
            'centre-settings' => request()->routeIs('centres.settings.*'),
            'centre-operations' => request()->routeIs('centres.operations*') || request()->routeIs('centres.topics'),
            'work-hours' => request()->routeIs('module.work-hours') || request()->routeIs('centres.work-hours'),
            'holidays' => request()->routeIs('module.holidays') || request()->routeIs('centres.holidays'),
            'leaves' => request()->routeIs('module.leaves') || request()->routeIs('centres.leaves'),
            'rooms' => request()->routeIs('module.rooms') || request()->routeIs('centres.rooms'),
            'appointments-settings' => request()->routeIs('centres.appointments-settings.*'),
            'finance-cashier' => request()->routeIs('finance.cashier.*') || request()->routeIs('finance.cash-register.*') || request()->routeIs('finance.payments.*') || request()->routeIs('finance.transactions.*'),
            'compensation-rules' => request()->routeIs('centres.compensation-rules.*'),
            'settlements' => request()->routeIs('settlements.*'),
            'financial-reports' => request()->routeIs('reports.financial.*'),
            'payroll-reports' => request()->routeIs('reports.payroll.*'),
            'integrations' => request()->routeIs('centres.integrations.*','centres.telephone-integrations.*','voip.*'),
            'audio-retention' => request()->routeIs('recordings.retention.*'),
            'demo-requests' => request()->routeIs('admin.demo-requests.*'),
            'deployment' => request()->routeIs('admin.deployment.*'),
            'assessments' => request()->routeIs('assessments.*'),
            'assessment-reports' => request()->routeIs('assessment-reports.*'),
            'assessment-workspace','my-assessments' => request()->routeIs('assessment-workspace.*'),
            'counselor-workspace' => request()->routeIs('counselor.workspace') || request()->routeIs('counselor.reports.*') || request()->routeIs('counselor.sessions.*'),
            'appointments', 'my-appointments', 'my-calendar', 'new-appointment' => request()->routeIs('appointments.*'),
            default => request()->routeIs('module') && request()->route('module') === $slug,
        };
    };
@endphp

<div class="kt-sidebar bg-background border-e border-e-border fixed top-0 bottom-0 z-20 hidden lg:flex flex-col items-stretch shrink-0 [--kt-drawer-enable:true] lg:[--kt-drawer-enable:false] ensha-light-sidebar" data-kt-drawer="true" data-kt-drawer-class="kt-drawer kt-drawer-start top-0 bottom-0" id="sidebar">
    <div class="kt-sidebar-header hidden lg:flex items-center relative justify-between px-3 lg:px-6 shrink-0" id="sidebar_header">
        <div class="kt-sidebar-logo min-w-0"><a class="ensha-kt-brand" href="{{ route('dashboard') }}"><span class="ensha-kt-brand-mark">م۲</span><span class="ensha-kt-brand-copy"><strong>مغز دوم</strong><small>مرکز مشاوره</small></span></a></div>
        <button class="kt-btn kt-btn-outline kt-btn-icon size-[30px] absolute start-full top-2/4 z-40 -translate-x-2/4 -translate-y-2/4 rtl:translate-x-2/4" data-kt-toggle="body" data-kt-toggle-class="kt-sidebar-collapse" id="sidebar_toggle" type="button"><i class="ki-filled ki-black-left-line kt-toggle-active:rotate-180 transition-all duration-300 rtl:translate rtl:rotate-180 rtl:kt-toggle-active:rotate-0"></i></button>
    </div>
    <div class="kt-sidebar-content flex grow shrink-0 py-5 pe-2" id="sidebar_content">
        <div class="kt-scrollable-y-hover grow shrink-0 flex ps-2 lg:ps-5 pe-1 lg:pe-3" data-kt-scrollable="true" data-kt-scrollable-dependencies="#sidebar_header, #sidebar_footer" data-kt-scrollable-height="auto" data-kt-scrollable-offset="0px" data-kt-scrollable-wrappers="#sidebar_content" id="sidebar_scrollable">
            <div class="kt-menu flex flex-col grow gap-1" data-kt-menu="true" data-kt-menu-accordion-expand-all="false" id="sidebar_menu">
                <div class="kt-menu-item pt-2.25 pb-px"><span class="kt-menu-heading uppercase text-xs font-medium text-muted-foreground ps-[10px] pe-[10px]">پنل عملیاتی</span></div>
                @if(session()->has('admin_centre_id'))
                <form method="post" action="{{ route('admin.centre.exit') }}">@csrf<button class="ensha-primary-btn" style="width:100%;margin-bottom:12px" type="submit">بازگشت به داشبورد ادمین</button></form>
                @endif
                @foreach($items as $item)
                    @if(isset($item['section']))
                        <div class="kt-menu-item pt-2.25 pb-px"><span class="kt-menu-heading uppercase text-xs font-medium text-muted-foreground ps-[10px] pe-[10px]">{{ $item['section'] }}</span></div>
                        @continue
                    @endif
                    @php
                        $href = '#';
                        if (isset($item['website'])) $href=route('mind2.website',[auth()->user()->centre_id,$item['website']]);
                        elseif (($item['slug'] ?? '') === 'dashboard') $href = route('dashboard');
                        elseif (($item['slug'] ?? '') === 'profile') $href = route('profile.show');
                        elseif (($item['slug'] ?? '') === 'users') $href = route('users.index');
                        elseif (($item['slug'] ?? '') === 'roles') $href = route('roles.index');
                        elseif (($item['slug'] ?? '') === 'permissions') $href = route('permissions.index');
                        elseif (($item['slug'] ?? '') === 'profile-fields') $href = route('profile-fields.index');
                        elseif (($item['slug'] ?? '') === 'centres') $href = route('centres.index');
                        elseif (($item['slug'] ?? '') === 'centre-operations') $href = route('centres.operations', auth()->user()->centre_id);
                        elseif (($item['slug'] ?? '') === 'work-hours') $href = route('module.work-hours');
                        elseif (($item['slug'] ?? '') === 'fees') $href = route('module.fees');
                        elseif (($item['slug'] ?? '') === 'holidays') $href = route('module.holidays');
                        elseif (($item['slug'] ?? '') === 'leaves') $href = route('module.leaves');
                        elseif (($item['slug'] ?? '') === 'rooms') $href = route('module.rooms');
                        elseif (in_array(($item['slug'] ?? ''), ['appointments', 'my-appointments', 'my-calendar'], true)) $href = $role==='client'?route('client-portal.home') : ($role === 'counselor' ? route(($item['slug'] ?? '') === 'my-calendar' ? 'counselor.week' : 'counselor.calendar') : route('appointments.index'));
                        elseif (($item['slug'] ?? '') === 'new-appointment') $href = route('appointments.create');
                        elseif (($item['slug'] ?? '') === 'staff') $href = route('staff.index');
                        elseif (($item['slug'] ?? '') === 'clients') $href = route('clients.index');
                        elseif (($item['slug'] ?? '') === 'cases') $href = $role==='counselor'?route('counselor.workspace'):route('cases.index');
                        elseif (($item['slug'] ?? '') === 'client-duplicates') $href = route('clients.duplicates');
                        elseif (($item['slug'] ?? '') === 'branches') $href = auth()->user()->centre_id ? route('centres.branches.index', auth()->user()->centre_id) : route('centres.index');
                        elseif (($item['slug'] ?? '') === 'centre-settings') $href = auth()->user()->centre_id ? route('centres.settings.edit', auth()->user()->centre_id) : route('centres.index');
                        elseif (($item['slug'] ?? '') === 'appointments-settings') $href = auth()->user()->centre_id ? route('centres.appointments-settings.index', auth()->user()->centre_id) : route('centres.index');
                        elseif (($item['slug'] ?? '') === 'finance-cashier') $href = route('finance.cashier.index');
                        elseif (($item['slug'] ?? '') === 'compensation-rules') $href = auth()->user()->centre_id ? route('centres.compensation-rules.index', auth()->user()->centre_id) : route('centres.index');
                        elseif (($item['slug'] ?? '') === 'settlements') $href = route('settlements.index');
                        elseif (($item['slug'] ?? '') === 'financial-reports') $href = route('reports.financial.index');
                        elseif (($item['slug'] ?? '') === 'payroll-reports') $href = route('reports.payroll.index');
                        elseif (($item['slug'] ?? '') === 'integrations') $href = auth()->user()->centre_id ? route('centres.integrations.index',auth()->user()->centre_id) : route('centres.index');
                        elseif (($item['slug'] ?? '') === 'audio-retention') $href = route('recordings.retention.index');
                        elseif (($item['slug'] ?? '') === 'demo-requests') $href = route('admin.demo-requests.index');
                        elseif (($item['slug'] ?? '') === 'deployment') $href = route('admin.deployment.index');
                        elseif (in_array(($item['slug'] ?? ''),['assessment-workspace','my-assessments'],true)) $href = route('assessment-workspace.index');
                        elseif (($item['slug'] ?? '') === 'assessment-reports') $href = route('assessment-reports.index');
                        elseif (($item['slug'] ?? '') === 'direct-payments') $href=route('direct-payments.index');
                        elseif (($item['slug'] ?? '') === 'assessments') $href = route('assessments.index');
                        elseif (($item['slug'] ?? '') === 'audit-logs') $href=route('audit-logs.index');
                        elseif (($item['slug'] ?? '') === 'sms-centres') $href=route('admin.auth-sms.index');
                        elseif (($item['slug'] ?? '') === 'global-messengers') $href=route('admin.messengers.index');
                        elseif (($item['slug'] ?? '') === 'centre-messengers') $href=route('centres.messengers.index',auth()->user()->centre_id);
                        elseif (($item['slug'] ?? '') === 'auth-sms') $href=route('centres.auth-sms.index',auth()->user()->centre_id);
                        elseif (($item['slug'] ?? '') === 'system-finance') $href=route('admin.financial.index');
                        elseif (($item['slug'] ?? '') === 'counselor-workspace') $href = route('counselor.workspace');
                        elseif (!($item['fake'] ?? false)) $href = route('module', ['module' => $item['slug']]);
                        $isActive = $activeFor($item['slug'] ?? '');
                    @endphp
                    <div class="kt-menu-item {{ $isActive ? 'active' : '' }}"><a class="kt-menu-link border border-transparent items-center grow kt-menu-item-active:bg-accent/60 kt-menu-item-active:rounded-lg hover:bg-accent/60 hover:rounded-lg gap-[10px] ps-[10px] pe-[10px] py-[8px] {{ $isActive ? 'active bg-accent/60 rounded-lg' : '' }}" href="{{ $href }}" @if($item['fake'] ?? false) data-kt-drawer-toggle="#{{ $item['slug'] === 'chat' ? 'chat_drawer' : 'notifications_drawer' }}" @endif><span class="kt-menu-icon items-start text-muted-foreground w-[20px]"><i class="{{ $item['icon'] ?? 'ki-filled ki-element-11' }} text-lg"></i></span><span class="kt-menu-title text-sm font-medium text-foreground kt-menu-item-active:text-primary">{{ $item['label'] }}</span>@if($item['fake'] ?? false)<span class="kt-menu-badge me-[-5px]"><span class="kt-badge kt-badge-xs kt-badge-light">نمایشی</span></span>@endif</a></div>
                @endforeach
            </div>
        </div>
    </div>
    <div class="kt-sidebar-footer border-t border-border p-4" id="sidebar_footer"><form method="POST" action="{{ route('logout') }}">@csrf<button class="kt-btn kt-btn-outline w-full justify-center" type="submit"><i class="ki-filled ki-exit-right"></i> خروج از سامانه</button></form></div>
</div>
