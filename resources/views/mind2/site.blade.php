<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $site->publicSettings()['title'] }}</title>
@php
  $manifestFile=public_path('mind2-build/manifest.json');
  $entry=is_file($manifestFile)?(json_decode(file_get_contents($manifestFile),true)['resources/mind2-builder/frontend/main.jsx']??null):null;
@endphp
@if($entry)
@foreach($entry['css']??[] as $style)
<link rel="stylesheet" href="{{ asset('mind2-build/'.$style) }}">
@endforeach
@endif
</head>
<body>
<div id="mind2-site"
  data-title="{{ $site->publicSettings()['title'] }}"
  data-base="{{ parse_url(route('mind2.site.show',['slug'=>$site->slug]),PHP_URL_PATH) }}"
  data-catalog="{{ route('mind2.api.catalog',['slug'=>$site->slug]) }}"
  data-session="{{ route('mind2.site.session',['slug'=>$site->slug]) }}"
  data-login="{{ route('login') }}">
  <main><h1>{{ $site->publicSettings()['title'] }}</h1><p>{{ $entry?'در حال بارگذاری سایت…':'نسخه نمایشی فرانت هنوز ساخته نشده است.' }}</p></main>
</div>
@if($entry)
<script type="module" src="{{ asset('mind2-build/'.$entry['file']) }}"></script>
@endif
</body>
</html>
