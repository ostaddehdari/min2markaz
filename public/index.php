<?php

use Illuminate\Http\Request;

if (!is_file(__DIR__.'/../.env') && is_file(__DIR__.'/../INSTALL-KEY.txt')) {
    header('Location: /install.php', true, 302); exit;
}
define('LARAVEL_START', microtime(true));

require __DIR__.'/../vendor/autoload.php';

$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
