<?php
namespace App\Voip;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class VoipWebhookLogger
{
    /** Only operational metadata: never retain raw caller phone, passwords or request body. */
    public function record(Request $request, int $centreId, ?int $lineId, string $kind,
                           string $result, int $status, int $startedAt, ?string $callId=null): void
    {
        try {
            $keys=array_slice(array_keys($request->all()),0,18);
            DB::table('voip_webhook_logs')->insert([
                'centre_id'=>$centreId,'line_id'=>$lineId,'kind'=>$kind,
                'call_id'=>is_string($callId)?mb_substr($callId,0,150):null,
                'client_ip'=>mb_substr((string)$request->ip(),0,45),
                'result'=>mb_substr($result,0,50),'http_status'=>$status,
                'duration_ms'=>max(0,(int)((hrtime(true)-$startedAt)/1_000_000)),
                'metadata_json'=>json_encode(['method'=>$request->method(),'keys'=>$keys],JSON_UNESCAPED_UNICODE),
                'created_at'=>now(),
            ]);
        } catch (\Throwable $e) {
            // Never let audit storage failures block emergency audio fallback or complete a call.
            \Illuminate\Support\Facades\Log::warning('voip webhook log failed',['centre_id'=>$centreId,'kind'=>$kind]);
        }
    }
}
