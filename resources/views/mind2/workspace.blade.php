@extends('layouts.app', ['title'=>'مدیریت وب‌سایت مرکز'])
@push('head')
@if($site) @include('mind2.editor-assets',['mind2Entry'=>'management']) <link rel="stylesheet" href="{{ asset(\App\Support\Mind2ReleaseAssets::buildDirectory().'/assets/editor-enhancer-v1.0.3.css') }}"> @endif
@endpush
@section('content')
<div class="m2-admin">
<h1>مدیریت وب‌سایت {{ $centre->name }}</h1>
@if(!$site)
<p>هنوز سایتی برای مرکز ثبت نشده است.</p><a href="{{ route('mind2.delivery.index',$centre) }}">مدیریت و ایجاد سایت</a>
@else
<form method="get" class="m2-admin-site"><label>وب‌سایت <select name="site" onchange="this.form.submit()">@foreach($sites as $s)<option value="{{ $s->id }}" @selected($site->id===$s->id)>{{ $s->publicSettings()['title'] }}</option>@endforeach</select></label><button type="submit">انتخاب</button></form>
<nav class="m2-admin-nav" aria-label="مدیریت وب‌سایت">@foreach(['overview'=>'نمایش سایت','pages'=>'برگه‌ها','headers'=>'هدرها','footers'=>'فوترها','templates'=>'سازنده قالب و دمو','menus'=>'منوها','ai'=>'هوش مصنوعی و JSON','export'=>'دانلود مستقل'] as $key=>$label)<a @class(['current'=>$section===$key]) href="{{ route('mind2.website',[$centre,$key,'site'=>$site->id]) }}">{{ $label }}</a>@endforeach</nav>
<div id="mind2-management" data-section="{{ $section }}" data-api="{{ route('mind2.builder.editor',[$centre,$site->id]) }}" data-public="{{ route('mind2.site.show',$site->slug) }}" data-preview="{{ route('mind2.delivery.preview',[$centre,$site->id]) }}" data-export="{{ route('mind2.delivery.export',[$centre,$site->id]) }}" data-delivery="{{ route('mind2.delivery.index',$centre) }}" data-title="{{ $site->publicSettings()['title'] }}" data-published="{{ $site->status }}">در حال بارگذاری…</div>
@php $m2Manifest=json_decode(@file_get_contents(public_path(\App\Support\Mind2ReleaseAssets::buildDirectory().'/manifest.json'))?:'{}',true);$m2Entry=$m2Manifest['resources/mind2-builder/frontend/management.jsx']??null; @endphp
@if($m2Entry)<script type="module" src="{{ asset(\App\Support\Mind2ReleaseAssets::buildDirectory().'/'.$m2Entry['file']) }}"></script>@if($section==='menus')<script defer src="{{ asset(\App\Support\Mind2ReleaseAssets::buildDirectory().'/assets/editor-enhancer-v1.0.3.js') }}"></script>@endif@else<p>فایل‌های فرانت در دسترس نیستند.</p>@endif
@endif
</div>
@endsection
