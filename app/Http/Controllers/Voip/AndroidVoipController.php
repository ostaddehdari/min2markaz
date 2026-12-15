<?php
namespace App\Http\Controllers\Voip;

use App\Http\Controllers\Controller;
use App\Voip\DeviceAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt,DB};

final class AndroidVoipController extends Controller
{
    public function assignment(Request $request)
    {
        $device=DeviceAuth::resolve($request);
        if (!DB::table('voip_centre_settings')->where('centre_id',$device->centre_id)
            ->where('enabled',true)->exists()) return response()->json(['active'=>false])->header('Cache-Control','no-store');
        $leases=DB::table('voip_call_leases as l')
            ->join('voip_sip_accounts as s','s.id','=','l.sip_account_id')
            ->where('l.centre_id',$device->centre_id)->where('l.advisor_user_id',$device->user_id)
            ->whereIn('l.state',['reserved','ringing','answered'])
            ->where('l.expires_at','>',now())->where('s.enabled',true)
            ->select('l.*','s.sip_host','s.sip_username','s.sip_password_enc',
                     's.extension','s.transport')->limit(2)->get();
        if ($leases->count()>1) return response()->json(['error'=>'conflicting_assignments'],409);
        if ($leases->isEmpty()) {
            $active=app(\App\Voip\ShiftRoster::class)->activeShift((int)$device->centre_id);
            $standby=$active && DB::table('voip_shift_roster')->where('centre_id',$device->centre_id)
                ->where('shift_id',$active['shift']->id)->where('shift_date',$active['start']->toDateString())
                ->where('advisor_user_id',$device->user_id)->exists();
            return response()->json(['active'=>false,'standby'=>(bool)$standby,
                'message'=>$standby?'شما در فهرست این شیفت هستید؛ در انتظار آزاد شدن داخلی':'در این شیفت داخلی تخصیص نیافته است'])
                ->header('Cache-Control','no-store');
        }
        $lease=$leases[0];
        return response()->json([
            'active'=>true,'lease_id'=>$lease->id,'centre_id'=>$lease->centre_id,
            'extension'=>$lease->extension,'sip_host'=>$lease->sip_host,
            'sip_username'=>$lease->sip_username,'sip_password'=>Crypt::decryptString($lease->sip_password_enc),
            'transport'=>$lease->transport,'expires_at'=>$lease->expires_at,
            'state'=>$lease->state,
        ])->header('Cache-Control','no-store');
    }

    public function ready(Request $request)
    {
        $device=DeviceAuth::resolve($request);
        abort_unless(DB::table('voip_centre_settings')->where('centre_id',$device->centre_id)
            ->where('enabled',true)->exists(),403);
        $data=$request->validate(['lease_id'=>'required|integer|min:1']);
        $lease=DB::table('voip_call_leases')->where('id',$data['lease_id'])
            ->where('centre_id',$device->centre_id)->where('advisor_user_id',$device->user_id)
            ->where('expires_at','>',now())->whereIn('state',['reserved','ringing','answered'])->first();
        abort_unless($lease,404);
        DB::table('voip_call_leases')->where('id',$lease->id)->update(['mobile_ready_at'=>now(),'updated_at'=>now()]);
        return response()->json(['ok'=>true]);
    }
}
