<?php

use App\Http\Middleware\ApplyActiveRole;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\PermissionMiddleware;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\TrackUserSession;
use App\Http\Middleware\VerifyWordPressBridgeRequest;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->validateCsrfTokens(except: ['payment-return/*']);
        $middleware->web(append: [
            \App\Http\Middleware\RecordActivity::class,
            ApplyActiveRole::class,
            \App\Http\Middleware\DemoBoundary::class,
            EnsureUserIsActive::class,
            TrackUserSession::class,
            \App\Http\Middleware\CounselorBoundary::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'password.changed' => EnsurePasswordIsChanged::class,
            'wordpress.bridge' => VerifyWordPressBridgeRequest::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['code','api_key','api_hash','eitaa_code','eitaa_password']);
        $exceptions->report(function (\Throwable $e) {
            $r=request();
            if ($r->user() && !$r->attributes->get('activity_error_recorded')) {
                \App\Support\Audit::record('خطای سرور',$r,'error',['type'=>class_basename($e)],null,'server.exception');
                $r->attributes->set('activity_error_recorded',true);
            }
        });
    })->create();
