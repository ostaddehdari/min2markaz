<?php
return ['driver'=>'file','lifetime'=>120,'expire_on_close'=>false,'encrypt'=>true,'files'=>storage_path('framework/sessions'),'cookie'=>'mind2_site_session','path'=>'/','secure'=>true,'http_only'=>true,'same_site'=>'lax','lottery'=>[2,100]];
