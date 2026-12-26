@php
  $manifestFile=public_path('mind2-build/manifest.json');
  $manifest=is_file($manifestFile)?(json_decode(file_get_contents($manifestFile),true)??[]):[];
  $entry=$manifest['resources/mind2-builder/frontend/'.($mind2Entry??'editor').'.jsx']??null;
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
@foreach($styles as $style)<link rel="stylesheet" href="{{ asset('mind2-build/'.$style) }}">@endforeach
@endif
