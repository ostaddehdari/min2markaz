<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="viewport" content="width=device-width, initial-scale=1">
@php
  $brand=$options['site']??[];
  $siteTitle=trim((string)($brand['name']??''))!==''?$brand['name']:$site['title'];
  $siteDescription=trim((string)($brand['description']??''))!==''?$brand['description']:($site['description']??'');
  $logoId=$brand['logoMediaId']??null;
  $logoUrl=is_string($logoId)&&isset($media[$logoId])?'/media/'.$logoId:null;
@endphp
<title>{{ $siteTitle }}</title>
<meta name="description" content="{{ $siteDescription }}">
<style>.mind2-global-logo{display:inline-block;max-width:150px;max-height:56px;object-fit:contain;vertical-align:middle;margin-inline-end:8px}</style>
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
  data-title="{{ $siteTitle }}" data-library-base="/mind2-libraries" data-library-static="1"
  data-base=""
  data-catalog="/catalog"
  data-session="/session"
  data-media-base=""
  data-preview=""
  data-login="/auth/start">
  <main><h1>{{ $siteTitle }}</h1><p>{{ $entry?'در حال بارگذاری سایت…':'نسخه نمایشی فرانت هنوز ساخته نشده است.' }}</p></main>
</div>
<form action="/auth/logout" method="post" style="text-align:center">@csrf<button>خروج از حساب</button></form>
<script>window.__MIND2_SITE_SETTINGS__={!! json_encode(['title'=>$siteTitle,'description'=>$siteDescription,'logoUrl'=>$logoUrl,'fontName'=>$brand['fontName']??null,'fontData'=>$brand['fontData']??null,'fontMime'=>$brand['fontMime']??null,'customCss'=>$brand['customCss']??'','customJs'=>$brand['customJs']??'','allowCustomJs'=>true,'preview'=>false,'base'=>''],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) !!};</script>
@if($entry)
<script type="module" src="{{ asset('mind2-build/'.$entry['file']) }}"></script>
@endif
<script defer src="{{ asset('mind2-build/assets/site-settings-runtime-v1.0.5.js') }}"></script>
</body>
</html>
