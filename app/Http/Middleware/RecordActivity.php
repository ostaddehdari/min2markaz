<?php
namespace App\Http\Middleware;
use Closure;
use App\Support\Audit;
use Illuminate\Http\Request;
class RecordActivity {
 public function handle(Request $r,Closure $next) {
  try {$response=$next($r);} catch(\Throwable $e) {
   if ($r->user()) Audit::record('خطای درخواست',$r,'error',['method'=>$r->method(),'type'=>class_basename($e)],null,'request.exception');
   $r->attributes->set('activity_error_recorded',true);throw $e;
  }
  if($r->user() && (!$r->routeIs('counselor.calendar.events','counselor.calendar.resources','appointments.calendar.api.*','audit-logs.client-error') || $response->getStatusCode()>=400) && !$r->is('assets/*','js/*','css/*','vendor/*','storage/*')) {
   $status=$response->getStatusCode();Audit::record($status>=400?'درخواست ناموفق':($r->isMethod('GET')?'مشاهده صفحه':'عملیات کاربر'),$r,$status>=500?'error':($status>=400?'warning':'info'),['method'=>$r->method(),'status'=>$status,'centre_id'=>$r->user()->centre_id],null,$r->isMethod('GET')?'page.view':'request.action');
  }
  return $response;
 }
}
