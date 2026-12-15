<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class DemoBoundary {
    public function handle(Request $r,Closure $next){
        $user=$r->user();
        if($user && ($user->metadata['demo_account']??false)){
            abort_unless($user->centre_id && \App\Models\Centre::whereKey($user->centre_id)->where('is_demo',true)->where('is_active',true)->exists(),403);
            if(!$r->isMethodSafe() && !$r->routeIs('logout')) abort(403,'این محیط نمایشی فقط برای مشاهده امکانات است.');
            if($r->is('admin/*','centres/*/integrations*','centres/*/auth-sms*','centres/*/messengers*','centres/*/wordpress*','voip/*','direct-payments/*')) abort(403,'اتصالات واقعی در محیط نمایشی غیرفعال است.');
        }
        return $next($r);
    }
}
