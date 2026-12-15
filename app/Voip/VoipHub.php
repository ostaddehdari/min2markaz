<?php
namespace App\Voip;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class VoipHub
{
    /** Lock the centre row so two concurrent calls cannot lease the same SIP account. */
    public function prewarm(int $centreId, int $appointmentId, int $advisorId, string $endsAt): ?int
    {
        return DB::transaction(function () use ($centreId,$appointmentId,$advisorId,$endsAt) {
            $center = DB::table('voip_centre_settings')->where('centre_id',$centreId)->lockForUpdate()->first();
            if (!$center || !$center->enabled || !DB::table('voip_lines')->where('centre_id',$centreId)->where('enabled',true)->exists()) return null;
            if (!app(CounselorAvailability::class)->isFree($centreId,$advisorId,$appointmentId)) return null;
            $states=['reserved','ringing','answered'];
            $existing = DB::table('voip_call_leases')->where('centre_id',$centreId)
                ->where('appointment_id',$appointmentId)->whereIn('state',$states)->first();
            if ($existing) return (int)$existing->id;
            $otherForAdvisor = DB::table('voip_call_leases')->where('centre_id',$centreId)
                ->where('advisor_user_id',$advisorId)->whereIn('state',$states)->exists();
            if ($otherForAdvisor) return null;
            $activeAccountIds = DB::table('voip_call_leases')->where('centre_id',$centreId)
                ->whereIn('state',$states)->pluck('sip_account_id')->all();
            // Five shared logical users for appointment_5, with no permanent advisor binding.
            $pool=DB::table('voip_sip_accounts')->where('centre_id',$centreId)
                ->where('enabled',true)->get(['id','extension'])
                ->sortBy(fn($row)=>(int)$row->extension)->take(5)->pluck('id')->all();
            $available = DB::table('voip_sip_accounts')->whereIn('id',$pool)
                ->when($activeAccountIds,fn($q)=>$q->whereNotIn('id',$activeAccountIds))
                ->orderBy('extension')->first();
            if (!$available) return null;
            $expiry = CarbonImmutable::parse($endsAt, config('ensha_voip.timezone'))->addMinutes(10);
            return DB::table('voip_call_leases')->insertGetId([
                'centre_id'=>$centreId,'appointment_id'=>$appointmentId,
                'advisor_user_id'=>$advisorId,'sip_account_id'=>$available->id,
                'state'=>'reserved','expires_at'=>$expiry,'created_at'=>now(),'updated_at'=>now(),
            ]);
        },3);
    }

    public function claimForCall(int $centreId, array $appointment, string $callId, string $callerPhone, int $lineId): ?string
    {
        return DB::transaction(function () use ($centreId,$appointment,$callId,$callerPhone,$lineId) {
            $center=DB::table('voip_centre_settings')->where('centre_id',$centreId)->lockForUpdate()->first();
            $line=DB::table('voip_lines')->where('id',$lineId)->where('centre_id',$centreId)
                ->where('enabled',true)->first();
            if (!$center || !$center->enabled || !$callId || !$line || $line->scenario!=='appointment_5') return null;
            $existing = DB::table('voip_call_leases')->where('centre_id',$centreId)->where('call_id',$callId)->first();
            if ($existing) {
                if ((int)$existing->line_id !== $lineId) return null;
                $acct=DB::table('voip_sip_accounts')->where('centre_id',$centreId)->find($existing->sip_account_id);
                return in_array($existing->state,['ringing','answered'],true) ? $acct?->extension : null;
            }
            $lease=DB::table('voip_call_leases')->where('centre_id',$centreId)
                ->where('appointment_id',$appointment['appointment_id'])
                ->where('advisor_user_id',$appointment['advisor_id'])->where('state','reserved')->first();
            if (!$lease || CarbonImmutable::parse($lease->expires_at)->lessThanOrEqualTo(now()) || !$lease->mobile_ready_at || CarbonImmutable::parse($lease->mobile_ready_at)->lt(
                    CarbonImmutable::now()->subSeconds(config('ensha_voip.ready_within_seconds')))) return null;
            if (!app(CounselorAvailability::class)->isFree($centreId,$appointment['advisor_id'],$appointment['appointment_id'])) return null;
            $busyCount=DB::table('voip_call_leases')->where('centre_id',$centreId)
                ->whereIn('state',['ringing','answered'])->count();
            if ($center->max_channels !== null && $busyCount >= $center->max_channels) return null;
            $busyOnLine=DB::table('voip_call_leases')->where('line_id',$lineId)
                ->whereIn('state',['ringing','answered'])->count();
            if ($line->max_channels !== null && $busyOnLine >= $line->max_channels) return null;
            $acct=DB::table('voip_sip_accounts')->where('centre_id',$centreId)->find($lease->sip_account_id);
            if (!$acct || !$acct->enabled) return null;
            DB::table('voip_call_leases')->where('id',$lease->id)->update([
                'line_id'=>$lineId,'call_id'=>$callId,'caller_phone'=>$callerPhone,'state'=>'ringing','ring_started_at'=>now(),'updated_at'=>now()]);
            return $acct->extension;
        },3);
    }

    public function expireOldReservations(): int
    {
        $released=DB::table('voip_call_leases')->where('state','reserved')
            ->where('expires_at','<',now())->update(['state'=>'released','ended_at'=>now(),'updated_at'=>now()]);
        // Fail-safe: free stale ringing calls if PBX event delivery was interrupted.
        // NEVER classify this as a 30-second no_answer; no SMS is generated.
        $released+=DB::table('voip_call_leases')->where('state','ringing')
            ->where('ring_started_at','<',now()->subMinutes(10))
            ->update(['state'=>'unavailable','ended_at'=>now(),'updated_at'=>now()]);
        // Long-running answered calls are only freed after a conservative four-hour event gap.
        $released+=DB::table('voip_call_leases')->where('state','answered')
            ->where('answered_at','<',now()->subHours(4))
            ->update(['state'=>'released','ended_at'=>now(),'updated_at'=>now()]);
        return $released;
    }
}
