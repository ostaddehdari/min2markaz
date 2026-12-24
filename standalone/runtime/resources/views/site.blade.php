<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $site['title'] }}</title>
@php
  $manifestFile=public_path('mind2-build/manifest.json');
  $manifest=is_file($manifestFile)?(json_decode(file_get_contents($manifestFile),true)??[]):[];
  $entry=$manifest['resources/mind2-builder/frontend/main.jsx']??null;
  $styles=[];$seen=[];
  $collect=function($chunk) use (&$collect,&$styles,&$seen,$manifest) {
      foreach($chunk['imports']??[] as $import) {
          if(isset($seen[$import]))continue;
          $seen[$import]=true;$collect($manifest[$import]??[]);
      }
      foreach($chunk['css']??[] as $style)$styles[$style]=$style;
  };
  if($entry)$collect($entry);
@endphp
@if($entry)
@foreach($styles as $style)
<link rel="stylesheet" href="{{ asset('mind2-build/'.$style) }}">
@endforeach
@endif
</head>
<body>
<div id="mind2-site"
  data-title="{{ $site['title'] }}"
  data-base=""
  data-catalog="/catalog"
  data-session="/session"
  data-media-base=""
  data-preview=""
  data-login="/auth/start">
  <main><h1>{{ $site['title'] }}</h1><p>{{ $entry?'در حال بارگذاری سایت…':'نسخه نمایشی فرانت هنوز ساخته نشده است.' }}</p></main>
</div>
<form action="/auth/logout" method="post" style="text-align:center">@csrf<button>خروج از حساب</button></form>
@if($entry)
<script type="module" src="{{ asset('mind2-build/'.$entry['file']) }}"></script>
@endif
</body>
</html>
