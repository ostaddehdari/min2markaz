<?php

use Illuminate\Http\Request;

$root=dirname(__DIR__);
if(!is_file($root.'/.env')&&!is_file($root.'/storage/app/installed.lock')){
    header('Location: /install.php',true,302);exit;
}
// Avoid a generic Laravel 500 when the clean-install process has stopped halfway.
if(is_file($root.'/storage/app/install-in-progress.lock')&&!is_file($root.'/storage/app/installed.lock')){
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    exit('نصب در جریان است یا کامل نشده است. لاگ نصب را در هاست بررسی کنید.');
}
define('LARAVEL_START', microtime(true));
require $root.'/vendor/autoload.php';
$app = require_once $root.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
