<?php
namespace App\Voip;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Snapshot counselor duty at configurable shift boundaries, in Ensha's local timezone. */
final class ShiftRoster
{
    public function activeShift(int $centreId, ?CarbonImmutable $now=null): ?array
    {
        $now ??= CarbonImmutable::now(config('ensha_voip.timezone'));
        $starts=DB::table('voip_shift_schedules')->where('centre_id',$centreId)
            ->where('enabled',true)->orderBy('starts_at')->get();
        if ($starts->isEmpty()) return null;
        $pick=null;
        foreach ($starts as $shift) {
            $start=CarbonImmutable::parse($now->format('Y-m-d').' '.substr($shift->starts_at,0,8),config('ensha_voip.timezone'));
            if ($start->greaterThan($now)) $start=$start->subDay();
            if ($pick===null || $start->greaterThan($pick['start'])) $pick=['shift'=>$shift,'start'=>$start];
        }
        $next=null;
        foreach ($starts as $shift) {
            $candidate=CarbonImmutable::parse($pick['start']->format('Y-m-d').' '.substr($shift->starts_at,0,8),config('ensha_voip.timezone'));
            if ($candidate->lessThanOrEqualTo($pick['start'])) $candidate=$candidate->addDay();
            if ($next===null || $candidate->lessThan($next)) $next=$candidate;
        }
        return $pick+['end'=>$next];
    }

    public function refresh(int $centreId, ?CarbonImmutable $now=null): int
    {
        $now ??= CarbonImmutable::now(config('ensha_voip.timezone'));
        $active=$this->activeShift($centreId,$now);
        if (!$active) return 0;
        $shift=$active['shift']; $start=$active['start']; $end=$active['end'];
        $rows=DB::table('appointments as a')->join('users as u','u.id','=','a.counselor_id')
            ->where('a.centre_id',$centreId)->where('u.is_active',true)
            ->whereNull('u.deleted_at')->whereNull('a.deleted_at')
            ->where('a.mode','phone')->whereIn('a.status',['confirmed','arrived','in_session'])
            ->where('a.starts_at','<',$end->format('Y-m-d H:i:s'))
            ->where('a.ends_at','>',$start->format('Y-m-d H:i:s'))
            ->select('a.counselor_id',DB::raw('COUNT(*) as total'),DB::raw('MIN(a.starts_at) as next_time'))
            ->groupBy('a.counselor_id')->get();
        DB::transaction(function()use($centreId,$shift,$start,$rows){
            DB::table('voip_shift_roster')->where('centre_id',$centreId)
                ->where('shift_id',$shift->id)->where('shift_date',$start->toDateString())->delete();
            foreach($rows as $r) DB::table('voip_shift_roster')->insert([
                'centre_id'=>$centreId,'shift_id'=>$shift->id,'shift_date'=>$start->toDateString(),
                'advisor_user_id'=>$r->counselor_id,'appointments_count'=>$r->total,
                'next_appointment_at'=>$r->next_time,'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
        return $rows->count();
    }

    /** Shift start occurs once per minute. Allows any two or more configurable shift times. */
    public function due(int $centreId, ?CarbonImmutable $now=null): bool
    {
        $now ??= CarbonImmutable::now(config('ensha_voip.timezone'));
        return DB::table('voip_shift_schedules')->where('centre_id',$centreId)
            ->where('enabled',true)->where('starts_at','like',$now->format('H:i').'%')->exists();
    }
}
