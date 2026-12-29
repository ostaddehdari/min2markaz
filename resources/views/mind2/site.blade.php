<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $site->publicSettings()['title'] }}</title>
@php
  $manifestFile=public_path(\App\Support\Mind2ReleaseAssets::buildDirectory().'/manifest.json');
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
<link rel="stylesheet" href="{{ asset(\App\Support\Mind2ReleaseAssets::buildDirectory().'/'.$style) }}">
@endforeach
@endif
<link rel="stylesheet" href="{{ asset('css/jalali-datepicker.css').'?v=1.0.3' }}">\n</head>
<body>
<div id="mind2-site"
  data-title="{{ $site->publicSettings()['title'] }}"
  data-base="{{ $base ?? parse_url(route('mind2.site.show',['slug'=>$site->slug]),PHP_URL_PATH) }}"
  data-catalog="{{ $catalog ?? route('mind2.api.catalog',['slug'=>$site->slug]) }}"
  data-session="{{ $session ?? route('mind2.site.session',['slug'=>$site->slug]) }}"
  data-media-base="{{ $mediaBase ?? '' }}"
  data-preview="{{ !empty($preview)?'1':'' }}"
  data-login="{{ route('mind2.portal.entry',['slug'=>$site->slug]) }}">
  <main><h1>{{ $site->publicSettings()['title'] }}</h1><p>{{ $entry?'در حال بارگذاری سایت…':'نسخه نمایشی فرانت هنوز ساخته نشده است.' }}</p></main>
</div>
@if($entry)
<script type="module" src="{{ asset(\App\Support\Mind2ReleaseAssets::buildDirectory().'/'.$entry['file']) }}"></script>
@endif
<script src="{{ asset('js/jalali-datepicker.js').'?v=1.0.3' }}" defer></script>\n</body>
</html>
