<?php
namespace App\Services;
use App\Models\AppointmentSlot;
use App\Models\CentreBranch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class CounselorWorkingTime
{
    /** Load once per requested range, never once per calendar cell. */
    private function snapshot(int $centreId, ?int $branchId, array $ids, Carbon $from, Carbon $to): array
    {
        $dates=[$from->toDateString(),$to->copy()->subSecond()->toDateString()];
        $branchScope=fn($q)=>$q->whereNull('branch_id')->orWhere('branch_id',$branchId);
        return [
            'shifts'=>DB::table('counselor_shifts')->where('centre_id',$centreId)->whereIn('user_id',$ids)->where('is_active',true)->where($branchScope)->get()->groupBy('user_id'),
            'exceptions'=>DB::table('schedule_exceptions')->where('centre_id',$centreId)->whereIn('user_id',$ids)->where($branchScope)->whereBetween('exception_date',$dates)->get()->groupBy('user_id'),
            'leaves'=>DB::table('counselor_leaves')->where('centre_id',$centreId)->whereIn('user_id',$ids)->where('starts_at','<',$to->copy()->timezone(config('app.timezone')))->where('ends_at','>',$from->copy()->timezone(config('app.timezone')))->get()->groupBy('user_id'),
            'holidays'=>DB::table('official_holidays')->where('is_active',true)->whereBetween('gregorian_date',$dates)->pluck('gregorian_date')->all(),
            'closures'=>DB::table('centre_closures')->where('centre_id',$centreId)->where('starts_on','<=',$dates[1])->where('ends_on','>=',$dates[0])->get(),
        ];
    }
    public static function subtract(array $windows, array $blocked): array
    {
        foreach($blocked as [$a,$b]){
            if($a>=$b)continue;$next=[];
            foreach($windows as [$start,$end]){
                if($b<=$start||$a>=$end){$next[]=[$start,$end];continue;}
                if($a>$start)$next[]=[$start,min($a,$end)];
                if($b<$end)$next[]=[max($b,$start),$end];
            }
            $windows=$next;
        }
        usort($windows,fn($a,$b)=>$a[0]<=>$b[0]);return $windows;
    }
    private function windows(array $data, int $counselor, Carbon $day): array
    {
        $date=$day->toDateString();$tz=$day->getTimezone()->getName();
        if(in_array($date,$data['holidays'],true)||$data['closures']->contains(fn($c)=>$c->starts_on<=$date&&$c->ends_on>=$date))return [];
        $windows=[];$blocked=[];
        foreach($data['shifts']->get($counselor,collect()) as $shift){
            if((int)$shift->weekday!==$day->dayOfWeek)continue;
            $windows[]=[Carbon::parse($date.' '.$shift->starts_at,$tz)->timestamp,Carbon::parse($date.' '.$shift->ends_at,$tz)->timestamp];
        }
        foreach($data['exceptions']->get($counselor,collect()) as $e){
            if($e->exception_date!==$date)continue;
            $interval=[$e->starts_at?Carbon::parse($date.' '.$e->starts_at,$tz)->timestamp:$day->timestamp,$e->ends_at?Carbon::parse($date.' '.$e->ends_at,$tz)->timestamp:$day->copy()->addDay()->timestamp];
            if($e->type==='override')$windows[]=$interval;elseif($e->type==='unavailable')$blocked[]=$interval;
        }
        foreach($data['leaves']->get($counselor,collect()) as $leave)$blocked[]=[Carbon::parse($leave->starts_at)->timestamp,Carbon::parse($leave->ends_at)->timestamp];
        // Preserve each configured interval; a booking cannot cross a split shift.
        return self::subtract(array_values(array_filter($windows,fn($w)=>$w[0]<$w[1])),$blocked);
    }
    public function assertWithinSchedule(AppointmentSlot $slot,string $timezone): void
    {
        $from=$slot->starts_at->copy()->timezone($timezone)->startOfDay();$to=$from->copy()->addDay();
        $data=$this->snapshot((int)$slot->centre_id,$slot->branch_id? (int)$slot->branch_id:null,[(int)$slot->counselor_id],$from,$to);
        $start=$slot->starts_at->timestamp;$end=$slot->ends_at->timestamp;
        foreach($this->windows($data,(int)$slot->counselor_id,$from) as [$a,$b])if($start>=$a&&$end<=$b)return;
        throw ValidationException::withMessages(['slot_id'=>'این زمان خارج از برنامه مجاز مشاور است یا با تعطیلی، مرخصی یا عدم حضور هم‌پوشانی دارد.']);
    }
    public function calendar(int $centreId,CentreBranch $branch,array $ids,Carbon $from,Carbon $to,?int $topicId=null,?string $mode=null): array
    {
        if(!$ids)return [];$tz=$branch->effectiveTimezone();$data=$this->snapshot($centreId,$branch->id,$ids,$from,$to);
        $topics=DB::table('counselor_topics as ct')->join('service_topics as t','t.id','=','ct.topic_id')->join('service_categories as category','category.id','=','t.category_id')
            ->where('category.centre_id',$centreId)->whereIn('ct.user_id',$ids)->where('ct.is_active',true)->where('t.is_active',true)
            ->where(fn($q)=>$q->whereNull('ct.centre_id')->orWhere('ct.centre_id',$centreId))
            ->when($topicId,fn($q)=>$q->where('t.id',$topicId))->select('ct.user_id','ct.valid_from','ct.valid_until','t.allowed_modes','t.break_minutes')->get()->groupBy('user_id');
        $startDb=$from->copy()->timezone(config('app.timezone'));$endDb=$to->copy()->timezone(config('app.timezone'));
        $blockedSlots=DB::table('appointment_slots')->where('centre_id',$centreId)->where('branch_id',$branch->id)->whereIn('counselor_id',$ids)->where('status','blocked')->where('starts_at','<',$endDb)->where('ends_at','>',$startDb)->get()->groupBy('counselor_id');
        $appointments=DB::table('appointments as a')->leftJoin('service_topics as t','t.id','=','a.topic_id')->leftJoin('appointment_slots as s','s.id','=','a.slot_id')
            ->whereIn('a.counselor_id',$ids)->whereNotIn('a.status',['cancelled','no_show'])->where('a.starts_at','<',$endDb->copy()->addDay())->where('a.ends_at','>',$startDb->copy()->subDay())
            ->select('a.centre_id','a.branch_id','a.topic_id','a.mode','a.counselor_id','a.starts_at','a.ends_at','t.break_minutes','s.capacity','s.booked_count','s.status as slot_status')->get()->groupBy('counselor_id');
        $policy=BookingPolicy::forCentre($centreId);$result=[];
        foreach($ids as $id){
            $all=[];
            for($day=$from->copy();$day->lt($to);$day->addDay()){
                $date=$day->toDateString();
                $services=$topics->get($id,collect())->filter(fn($t)=>(!$t->valid_from||$t->valid_from<=$date)&&(!$t->valid_until||$t->valid_until>=$date)&&(!$mode||in_array($mode,json_decode($t->allowed_modes??'[]',true)?:['in_person'],true)));
                if($services->isEmpty())continue;
                $windows=$this->windows($data,$id,$day);$blocked=[];$candidateBreak=$topicId?min(1440,max(0,(int)$services->first()->break_minutes)):0;
                foreach($blockedSlots->get($id,collect()) as $s)$blocked[]=[Carbon::parse($s->starts_at)->timestamp,Carbon::parse($s->ends_at)->timestamp];
                foreach($appointments->get($id,collect()) as $a){
                    // Shared slots with remaining capacity are checked again by the draft and final booking paths.
                    if((int)$a->centre_id===$centreId&&(int)$a->branch_id===(int)$branch->id&&(!$topicId||(int)$a->topic_id===$topicId)&&(!$mode||$a->mode===$mode)&&(int)($a->capacity??1)>(int)($a->booked_count??1)&&$a->slot_status==='available')continue;
                    $blocked[]=[Carbon::parse($a->starts_at)->subMinutes($candidateBreak)->timestamp,Carbon::parse($a->ends_at)->addMinutes(min(1440,max(0,(int)$a->break_minutes)))->timestamp];
                }
                if(!$policy->allow_past_bookings)$blocked[]=[0,now()->timestamp];
                foreach(self::subtract($windows,$blocked) as [$a,$b]) {
                    $a=(int)(ceil($a/60)*60);
                    if($b-$a<900)continue;
                    $all[]=['start'=>Carbon::createFromTimestamp($a,$tz)->format('Y-m-d\TH:i:s'),'end'=>Carbon::createFromTimestamp($b,$tz)->format('Y-m-d\TH:i:s')];
                }
            }
            $result[]=['counselor_id'=>$id,'windows'=>$all];
        }
        return $result;
    }
}
