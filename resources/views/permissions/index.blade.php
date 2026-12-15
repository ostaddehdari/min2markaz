@extends('layouts.app', ['title' => 'کاتالوگ مجوزها'])

@section('content')
<div class="ensha-page-heading"><div><a class="ensha-back-crumb" href="{{ route('roles.index') }}"><i class="ki-filled ki-arrow-right"></i> نقش‌ها و دسترسی‌ها</a><h2>کاتالوگ مجوزهای سامانه</h2><p>این صفحه مرجع مجوزهای عملیاتی است؛ تخصیص آن‌ها از صفحه ویرایش هر نقش انجام می‌شود.</p></div></div>
<div class="portal34-tabs" role="tablist">@foreach($permissions as $key=>$items)<button type="button" role="tab" data-catalog-tab="{{ $key }}" aria-selected="{{ $loop->first?'true':'false' }}">{{ $items->first()->group_name }} ({{ $items->count() }})</button>@endforeach</div><div>
    @foreach($permissions as $groupKey => $items)
    <section class="ensha-card ensha-catalog-card" data-catalog-panel="{{ $groupKey }}" @unless($loop->first) hidden @endunless>
        <div class="ensha-card-head"><div><span class="ensha-eyebrow">{{ $groupKey }}</span><h3>{{ $items->first()->group_name }}</h3></div><span class="ensha-badge-soft">{{ $items->count() }} مجوز</span></div>
        <div class="ensha-catalog-list">
            @foreach($items as $permission)
            <div><span class="ensha-audit-icon info"><i class="ki-filled ki-shield-tick"></i></span><div><strong>{{ $permission->name }}</strong><p>{{ $permission->description }}</p><code>{{ $permission->slug }}</code><small>نقش‌ها: {{ $permission->roles->pluck('name')->join('، ') ?: 'تخصیص‌نیافته' }}</small></div></div>
            @endforeach
        </div>
    </section>
    @endforeach
</div>
@endsection

@push('head')<link rel="stylesheet" href="{{ asset('css/portal34.css') }}">@endpush
@push('scripts')<script>document.querySelectorAll('[data-catalog-tab]').forEach(b=>b.onclick=()=>{document.querySelectorAll('[data-catalog-tab]').forEach(t=>t.setAttribute('aria-selected',String(t===b)));document.querySelectorAll('[data-catalog-panel]').forEach(p=>p.hidden=p.dataset.catalogPanel!==b.dataset.catalogTab);});</script>@endpush
