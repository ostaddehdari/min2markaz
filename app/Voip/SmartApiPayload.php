<?php
namespace App\Voip;

use Illuminate\Http\Request;

/** Accepts Simotel JSON/form with app_data or flat fields; never executes supplied code. */
final class SmartApiPayload
{
    public static function fromRequest(Request $request): array
    {
        $outer=$request->all();
        $nested=$outer['app_data']??[];
        if (is_string($nested)) {
            $decoded=json_decode($nested,true);
            $nested=is_array($decoded)?$decoded:[];
        }
        if (!is_array($nested)) $nested=[];
        $all=array_merge($outer,$nested);
        $phase=$all['phase']??$all['app_name']??'entry';
        $rawSrc=$all['src']??$all['caller_id']??'';
        $rawCall=$all['unique_id']??$all['uniqueid']??$all['call_id']??'';
        return [
            'phase'=>is_string($phase)?$phase:'invalid',
            'src'=>is_scalar($rawSrc)?trim((string)$rawSrc):'',
            'unique_id'=>is_scalar($rawCall)?trim((string)$rawCall):'',
        ];
    }
}
