<?php
namespace App\Http\Middleware;
use Closure;
use App\Support\CounselorPrivacy;
use Illuminate\Http\Request;
class CounselorBoundary
{
 public function handle(Request $r,Closure $next)
 {
  if ($r->user() && CounselorPrivacy::isCounselor($r->user())) {
   if ($r->routeIs('clients.*','cases.*','stage06.clients.*','users.*','staff.*','assessments.*','appointments.calendar*','centres.*','finance.*','reports.*','roles.*','permissions.*','profile-fields.*','admin.*','operations.*','private-files.*','recordings.retention.*','settlements.store','settlements.approve','settlements.pay','settlements.cancel','attendance.correct','attendance.pay-rules')) abort(403,'از پرونده اختصاصی مشاور استفاده کنید.');
   if (!$r->isMethod('GET') && $r->routeIs('appointments.*','schedule-exceptions.*')) abort(403);
  }
  return $next($r);
 }
}
