<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="viewport" content="width=device-width, initial-scale=1">
@php
  $publicSettings=$site->publicSettings();
  $savedOptions=app(\App\Services\Mind2\SiteDesignOptions::class)->get($site)['options'];
  $brand=$savedOptions['site']??[];
  $siteTitle=trim((string)($brand['name']??''))!==''?$brand['name']:$publicSettings['title'];
  $siteDescription=trim((string)($brand['description']??''))!==''?$brand['description']:$publicSettings['description'];
  $logoUrl=null;
  if(!empty($brand['logoMediaId'])) $logoUrl=!empty($preview)
    ? rtrim($mediaBase??route('mind2.builder.editor',[$site->centre_id,$site->id],false),'/').'/media/'.$brand['logoMediaId']
    : route('mind2.site.media',['slug'=>$site->slug,'media'=>$brand['logoMediaId']]);
  $manifestFile=public_path(\App\Support\Mind2ReleaseAssets::buildDirectory().'/manifest.json');
  $manifest=is_file($manifestFile)?(json_decode(file_get_contents($manifestFile),true)??[]):[];
  $entry=$manifest['resources/mind2-builder/frontend/main.jsx']??null;
  $styles=[];$seen=[];
  $collect=function($chunk) use (&$collect,&$styles,&$seen,$manifest) {
      foreach($chunk['imports']??[] as $import) { if(isset($seen[$import]))continue; $seen[$import]=true;$collect($manifest[$import]??[]); }
      foreach($chunk['css']??[] as $style)$styles[$style]=$style;
  };
  if($entry)$collect($entry);
@endphp
<title>{{ $siteTitle }}</title>
<meta name="description" content="{{ $siteDescription }}">
@if($entry)
@foreach($styles as $style)
<link rel="stylesheet" href="{{ asset(\App\Support\Mind2ReleaseAssets::buildDirectory().'/'.$style) }}">
@endforeach
@endif
<style>.mind2-global-logo{display:inline-block;max-width:150px;max-height:56px;object-fit:contain;vertical-align:middle;margin-inline-end:8px}.mind2-global-logo-custom{max-width:130px;max-height:54px}</style>
</head>
<body>
<div id="mind2-site"
  data-title="{{ $siteTitle }}" data-library-base="{{ !empty($preview)?'':url('/sites/'.$site->slug.'/libraries') }}"
  data-base="{{ $base ?? parse_url(route('mind2.site.show',['slug'=>$site->slug]),PHP_URL_PATH) }}"
  data-catalog="{{ $catalog ?? route('mind2.api.catalog',['slug'=>$site->slug]) }}"
  data-session="{{ $session ?? route('mind2.site.session',['slug'=>$site->slug]) }}"
  data-media-base="{{ $mediaBase ?? '' }}"
  data-preview="{{ !empty($preview)?'1':'' }}"
  data-login="{{ route('mind2.portal.entry',['slug'=>$site->slug]) }}">
  <main><h1>{{ $siteTitle }}</h1><p>{{ $entry?'در حال بارگذاری سایت…':'نسخه نمایشی فرانت هنوز ساخته نشده است.' }}</p></main>
</div>
<script>window.__MIND2_SITE_SETTINGS__={!! json_encode(['title'=>$siteTitle,'description'=>$siteDescription,'logoUrl'=>$logoUrl,'fontName'=>$brand['fontName']??null,'fontData'=>$brand['fontData']??null,'fontMime'=>$brand['fontMime']??null,'customCss'=>$brand['customCss']??'','customJs'=>empty($preview)?($brand['customJs']??''):'','preview'=>!empty($preview),'base'=>$base??''],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) !!};</script>
@if($entry)
<script type="module" src="{{ asset(\App\Support\Mind2ReleaseAssets::buildDirectory().'/'.$entry['file']) }}"></script>
@endif
<script defer src="{{ asset(\App\Support\Mind2ReleaseAssets::buildDirectory().'/assets/site-settings-runtime-v1.0.5.js') }}"></script>
</body>
</html>
