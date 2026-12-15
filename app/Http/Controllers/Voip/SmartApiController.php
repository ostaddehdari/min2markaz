<?php
namespace App\Http\Controllers\Voip;

use App\Http\Controllers\Controller;
use App\Voip\{AppointmentResolver,PhoneNumbers,SmartApiPayload,SmartCommands,VoipHub,VoipWebhookGuard,VoipWebhookLogger};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Log};

/** Per-line tokenless URL. Must only be reachable by allowed PBX IPs. */
final class SmartApiController extends Controller
{
    public function __invoke(Request $request, int $lineId, AppointmentResolver $resolver,
                             VoipHub $hub, VoipWebhookLogger $logger)
    {
        $start=hrtime(true);
        $line=DB::table('voip_lines')->find($lineId);
        if (!$line) abort(404);
        $centreId=(int)$line->centre_id;
        if (!VoipWebhookGuard::allows($request,$line)) {
            $logger->record($request,$centreId,$lineId,'smart_api','ip_denied',403,$start);
            abort(403);
        }
        $payload=SmartApiPayload::fromRequest($request);
        $phase=$payload['phase']==='ensha_entry'?'entry':$payload['phase'];
        $status='error'; $http=200;
        try {
            if($line->scenario!=='appointment_5') {
                $status='disabled'; $answer=SmartCommands::playAndExit('ensha-unavailable');
            } elseif($phase==='busy' || $phase==='no_answer' || $phase==='unavailable') {
                // Audio phase must be reached ONLY through a VERIFIED PBX dialplan branch.
                $status='play_'.$phase;
                $answer=SmartCommands::playAndExit(['busy'=>'ensha-busy','no_answer'=>'ensha-no-answer',
                    'unavailable'=>'ensha-unavailable'][$phase]);
            } elseif($phase!=='entry') {
                $status='bad_phase'; $answer=SmartCommands::playAndExit('ensha-error');
            } elseif(!PhoneNumbers::variants($payload['src']) || !preg_match('/^[a-zA-Z0-9_.:\-]{1,150}$/D',$payload['unique_id'])) {
                $status='bad_payload'; $answer=SmartCommands::playAndExit('ensha-error');
            } else {
                $lookup=$resolver->match($centreId,$payload['src']);
                if($lookup['state']==='not_yet') {$status='not_yet';$answer=SmartCommands::playAndExit('ensha-not-yet');}
                elseif($lookup['state']==='ambiguous') {$status='ambiguous';$answer=SmartCommands::playAndExit('ensha-unavailable');}
                elseif($lookup['state']!=='valid') {$status='not_found';$answer=SmartCommands::playAndExit('ensha-no-appointment');}
                else {
                    $ext=$hub->claimForCall($centreId,$lookup['appointment'],$payload['unique_id'],$payload['src'],$lineId);
                    $status=$ext?'routed':'no_ready_extension';
                    $answer=$ext?SmartCommands::routeTo($ext):SmartCommands::playAndExit('ensha-unavailable');
                }
            }
        } catch (\Throwable $e) {
            Log::error('VOIP line request failed',['line_id'=>$lineId,'exception'=>get_class($e)]);
            $status='exception';$answer=SmartCommands::playAndExit('ensha-error');
        }
        $logger->record($request,$centreId,$lineId,'smart_api',$status,$http,$start,$payload['unique_id']);
        return response()->json($answer)->header('Cache-Control','no-store');
    }
}
