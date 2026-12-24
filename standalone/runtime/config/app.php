<?php
return ['name'=>'Mind2 Site','env'=>env('APP_ENV','production'),'debug'=>false,'url'=>env('APP_URL','https://localhost'),'timezone'=>'UTC','locale'=>'fa','fallback_locale'=>'en','faker_locale'=>'en_US','cipher'=>'AES-256-CBC','key'=>\App\Services\RuntimeConfig::key(),'previous_keys'=>[],'maintenance'=>['driver'=>'file']];
