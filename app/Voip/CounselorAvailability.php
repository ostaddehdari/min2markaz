<?php
namespace App\Voip;

use Illuminate\Support\Facades\DB;

/** Do not require manually linking each counselor to any SIP account. */
final class CounselorAvailability
{
    public function isFree(int $centreId, int $userId, int $excludeAppointmentId): bool
    {
        $hasRole=DB::table('user_role_centres as ur')
            ->join('roles as r','r.id','=','ur.role_id')
            ->join('users as u','u.id','=','ur.user_id')
            ->where('ur.centre_id',$centreId)->where('ur.user_id',$userId)
            ->where('r.slug','counselor')->where('u.is_active',true)->whereNull('u.deleted_at')->exists();
        if (!$hasRole) return false;
        $now=now(config('ensha_voip.timezone'))->format('Y-m-d H:i:s');
        return !DB::table('appointments')->where('centre_id',$centreId)
            ->where('counselor_id',$userId)->where('id','!=',$excludeAppointmentId)
            ->whereNull('deleted_at')->where('status','in_session')
            ->where('starts_at','<=',$now)->where('ends_at','>=',$now)->exists();
    }
}
