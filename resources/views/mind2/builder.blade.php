<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>برگه‌ساز | {{ $site->publicSettings()['title'] }}</title>
@include('mind2.editor-assets')
@php $manifest=json_decode(@file_get_contents(public_path(\App\Support\Mind2ReleaseAssets::buildDirectory().'/manifest.json'))?:'{}',true);$entry=$manifest['resources/mind2-builder/frontend/editor.jsx']??null; @endphp
</head><body>
<a href="{{ route('mind2.delivery.index',$centre) }}" style="position:fixed;bottom:12px;left:12px;z-index:1000;padding:8px 12px;border-radius:8px;background:#125f5b;color:white">مدیریت انتشار و دانلود سایت</a>
<div id="mind2-editor" data-workspace="{{ route('mind2.website',[$centre,'pages','site'=>$site->id]) }}" data-api="{{ route('mind2.builder.editor',['centre'=>$centre->id,'site'=>$site->id]) }}" data-title="{{ $site->publicSettings()['title'] }}" data-public="{{ route('mind2.site.show',['slug'=>$site->slug]) }}" data-dashboard="{{ route('dashboard') }}" data-login="{{ route('login') }}"><p>{{ $entry?'در حال بارگذاری برگه‌ساز…':'بیلد فرانت هنوز آماده نشده است.' }}</p></div>
@if($entry)<script type="module" src="{{ asset(\App\Support\Mind2ReleaseAssets::buildDirectory().'/'.$entry['file']) }}"></script>@endif
</body></html>
