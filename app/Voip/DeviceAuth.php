<?php
namespace App\Voip;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Dedicated, revocable per-device token: no Sanctum dependency in Ensha. */
final class DeviceAuth
{
    public static function resolve(Request $request): object
    {
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/^evp1_[a-f0-9]{64}$/D', $token),401);
        $record = DB::table('voip_device_tokens as t')
            ->join('users as u','u.id','=','t.user_id')
            ->where('t.token_hash',hash('sha256',$token))
            ->whereNull('t.revoked_at')->whereNull('u.deleted_at')
            ->where('u.is_active',true)->whereColumn('u.centre_id','t.centre_id')
            ->select('t.*')->first();
        abort_unless($record,401);
        abort_unless(DB::table('user_role_centres as ur')->join('roles as r','r.id','=','ur.role_id')
            ->where('ur.centre_id',$record->centre_id)->where('ur.user_id',$record->user_id)
            ->where('r.slug','counselor')->exists(),403);
        DB::table('voip_device_tokens')->where('id',$record->id)->update(['last_used_at'=>now()]);
        return $record;
    }
}
