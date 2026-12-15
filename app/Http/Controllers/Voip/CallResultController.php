<?php
namespace App\Http\Controllers\Voip;

use App\Http\Controllers\Controller;
use App\Voip\{VoipAlerts,VoipWebhookGuard,VoipWebhookLogger};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Ingest NORMALIZED and VERIFIED call outcomes from the PBX event adapter. */
final class CallResultController extends Controller
{
    public function __invoke(Request $request,int $lineId,VoipAlerts $alerts,VoipWebhookLogger $logger)
    {
        $start=hrtime(true);
        $line=DB::table('voip_lines')->find($lineId);
        if(!$line) abort(404);
        $centreId=(int)$line->centre_id;
        if(!VoipWebhookGuard::allows($request,$line)) {
            $logger->record($request,$centreId,$lineId,'event','ip_denied',403,$start);
            abort(403);
        }
        try { $v=$request->validate([
            'call_id'=>'required|string|max:150',
            'event'=>'required|in:answered,completed,busy,no_answer,caller_abandoned,unavailable',
            'ring_seconds'=>'nullable|integer|min:0|max:86400',
            'disconnect_reason'=>'nullable|in:timeout,caller_hangup,callee_busy,normal,network_error',
        ]); } catch (ValidationException $e) {
            $logger->record($request,$centreId,$lineId,'call_event','invalid_payload',422,$start);
            throw $e;
        }
        $result=DB::transaction(function()use($centreId,$lineId,$v,$alerts){
            DB::table('voip_centre_settings')->where('centre_id',$centreId)->lockForUpdate()->first();
            $lease=DB::table('voip_call_leases')->where('centre_id',$centreId)
                ->where('line_id',$lineId)->where('call_id',$v['call_id'])->lockForUpdate()->first();
            if(!$lease) return ['ok'=>false,'reason'=>'unknown_call'];
            if(in_array($lease->state,['completed','busy','no_answer','caller_abandoned','unavailable','released'],true))
                return ['ok'=>true,'already_processed'=>true];
            $event=$v['event'];
            if($event==='no_answer' && (($v['ring_seconds']??0)<30 ||
                ($v['disconnect_reason']??'')!=='timeout' || !$lease->ring_started_at ||
                now()->diffInSeconds(\Carbon\Carbon::parse($lease->ring_started_at),true)<28))
                return ['ok'=>false,'reason'=>'timeout_not_verified'];
            if($event==='busy' && ($v['disconnect_reason']??'')!=='callee_busy')
                return ['ok'=>false,'reason'=>'busy_not_verified'];
            if(in_array($event,['busy','no_answer'],true) && $lease->state==='answered')
                return ['ok'=>false,'reason'=>'answered_call_cannot_fail'];
            if($event==='completed' && $lease->state!=='answered')
                return ['ok'=>false,'reason'=>'completed_without_answered_event'];
            if($event==='answered') DB::table('voip_call_leases')->where('id',$lease->id)->update([
                'state'=>'answered','answered_at'=>now(),'updated_at'=>now(),
            ]);
            else {
                DB::table('voip_call_leases')->where('id',$lease->id)->update([
                    'state'=>$event,'ended_at'=>now(),'updated_at'=>now(),
                ]);
                if(in_array($event,['busy','no_answer'],true)) $alerts->prepare($lease,$event);
            }
            return ['ok'=>true,'event'=>$event];
        },3);
        $status=$result['ok']?200:422;
        $logger->record($request,$centreId,$lineId,'call_event',$result['event']??$result['reason']??'duplicate',
            $status,$start,$v['call_id']);
        return response()->json($result,$status)->header('Cache-Control','no-store');
    }
}
