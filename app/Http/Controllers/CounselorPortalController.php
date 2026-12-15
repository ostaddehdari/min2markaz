<?php
namespace App\Http\Controllers;
use App\Models\Appointment;
use App\Models\AssessmentAssignment;
use App\Models\CentreBranch;
use App\Models\SessionReport;
use App\Models\ServiceTopic;
use App\Support\CounselorPrivacy;
use App\Support\Audit;
use App\Services\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
class CounselorPortalController extends Controller
{
    private function actor(Request $request) { $u=$request->user(); abort_unless(CounselorPrivacy::isCounselor($u) && $u->centre_id,403); return $u; }
    private function base(Request $r) { $u=$this->actor($r); return Appointment::where('centre_id',$u->centre_id)->where('counselor_id',$u->id); }
    public function home(Request $request,JalaliDate $jalali)
    {
        $user=$this->actor($request); [$begin,$finish,$key]=$jalali->currentMonthRange();
        $month=$this->base($request)->whereBetween('starts_at',[$begin,$finish]);
        $metrics=[['label'=>'نوبت‌های انجام‌شده ماه','value'=>(clone $month)->where('status','completed')->count()],
            ['label'=>'نوبت‌های انجام‌نشده ماه تا امروز','value'=>(clone $month)->where('starts_at','<=',now())->where('status','!=','completed')->count()],
            ['label'=>'نوبت‌های پیشِ رو در ماه','value'=>(clone $month)->where('starts_at','>',now())->whereNotIn('status',['cancelled','no_show','completed'])->count()],
            ['label'=>'گزارش‌های در انتظار تکمیل','value'=>(clone $month)->where('status','completed')->whereDoesntHave('sessionReport',fn($q)=>$q->where('status','finalized'))->count()]];
        $upcoming=$this->base($request)->with(['client.user:id,first_name,last_name','topic'])->where('starts_at','>=',now())->whereNotIn('status',['cancelled','no_show','completed'])->orderBy('starts_at')->limit(6)->get();
        $settlements=DB::table('counselor_settlements')->where('centre_id',$user->centre_id)->where('counselor_id',$user->id)->latest('id')->limit(5)->get();
        $activity=DB::table('staff_work_sessions')->where('staff_id',$user->id)->where('centre_id',$user->centre_id)->where('status','open')->first();
        $monthLabel=$jalali->monthLabel($key);
        return view('counselor.home',compact('metrics','upcoming','settlements','activity','monthLabel'));
    }
    public function calendar(Request $request)
    {
        $user=$this->actor($request); abort_unless($user->hasPermission('appointments.view'),403);
        $counselors=collect([$user]); $counselorCalendar=true;
        $topics=ServiceTopic::whereHas('category',fn($q)=>$q->where('centre_id',$user->centre_id))->where('is_active',true)->get();
        $statuses=DB::table('appointment_statuses')->where('centre_id',$user->centre_id)->where('is_active',true)->get();
        $branches=CentreBranch::where('centre_id',$user->centre_id)->where('is_active',true)->get();
        $defaultBranchId=null; $calendarTimezone=$user->centre?->timezone ?: config('app.timezone'); $discounts=collect();
        return view('counselor.calendar',compact('counselorCalendar','counselors','topics','statuses','branches','defaultBranchId','calendarTimezone','discounts'));
    }
    public function resources(Request $request)
    {
        $user=$this->actor($request); abort_unless($user->hasPermission('appointments.view'),403);
        return response()->json([['id'=>$user->id,'name'=>CounselorPrivacy::name($user),'hours'=>'برنامه من']]);
    }
    public function events(Request $request,JalaliDate $jalali)
    {
        $data=$request->validate(['start'=>'required|date','end'=>'required|date|after:start','mode'=>'nullable|in:in_person,video,phone,virtual','topic_id'=>'nullable|integer','status'=>'nullable|string|max:30','branch_id'=>'nullable|integer']);
        abort_if(Carbon::parse($data['start'])->diffInDays(Carbon::parse($data['end']))>42,422);
        $user=$this->actor($request); abort_unless($user->hasPermission('appointments.view'),403);
        $branch=!empty($data['branch_id'])?CentreBranch::where('centre_id',$user->centre_id)->where('is_active',true)->findOrFail($data['branch_id']):null;
        $tz=$branch?->effectiveTimezone() ?: ($user->centre?->timezone ?: config('app.timezone'));
        $rows=$this->base($request)->with(['client.user:id,first_name,last_name','topic'])
            ->where('starts_at','<',Carbon::parse($data['end'],$tz)->timezone(config('app.timezone')))
            ->where('ends_at','>',Carbon::parse($data['start'],$tz)->timezone(config('app.timezone')))
            ->when($data['mode']??null,fn($q,$v)=>$v==='virtual'?$q->whereIn('mode',['video','phone']):$q->where('mode',$v))
            ->when($data['topic_id']??null,fn($q,$v)=>$q->where('topic_id',$v))
            ->when($data['status']??null,fn($q,$v)=>$q->where('status',$v))
            ->when($data['branch_id']??null,fn($q,$v)=>$q->where('branch_id',$v))->get();
        return response()->json($rows->map(fn($a)=>['id'=>$a->id,'resourceId'=>$user->id,
            'start'=>$a->starts_at->copy()->timezone($tz)->format('Y-m-d\TH:i:s'),'end'=>$a->ends_at->copy()->timezone($tz)->format('Y-m-d\TH:i:s'),
            'title'=>CounselorPrivacy::name($a->client?->user).' · '.$a->topic?->name,'status'=>$a->status,'mode'=>$a->mode,
            'jalaliDate'=>$jalali->format($a->starts_at->copy()->timezone($tz)),'timezone'=>$tz,'color'=>$a->topic?->color ?: '#2563eb','statusColor'=>'#ffffff',
            'url'=>route('counselor.clients.show',$a)])->values())->header('Cache-Control','private, no-store');
    }
    public function client(Request $request,Appointment $appointment)
    {
        $user=$this->actor($request);
        abort_unless($user->hasPermission('appointments.view'),403);
        // Scalar key prevents version-dependent model-to-key coercion in query builders.
        abort_unless($this->base($request)->whereKey($appointment->getKey())->exists(),404);
        $appointment->loadMissing(['client.user','topic']);
        $client=$appointment->client;
        abort_unless($client && (int)$client->centre_id===(int)$user->centre_id,404);
        $name=CounselorPrivacy::name($client->user);
        $sectionWarnings=[];
        $profileFields=collect();
        $reports=new \Illuminate\Pagination\LengthAwarePaginator([],0,10,1,['path'=>$request->url()]);
        $tests=collect();
        try {
            // Old/merged clients can have incomplete profile records. Do not lose the appointment.
            if($client->user) $profileFields=CounselorPrivacy::fields($client,$user);
        } catch (\Throwable $exception) {
            report($exception);
            $sectionWarnings[]='نمایش بخشی از مشخصات پرونده فعلاً ممکن نیست.';
        }
        try {
            $reports=SessionReport::with('template')->where('centre_id',$user->centre_id)
                ->where('client_id',$client->id)->where('counselor_id',$user->id)->latest()->paginate(10);
        } catch (\Throwable $exception) {
            report($exception);
            $sectionWarnings[]='بخشی از سوابق گزارش جلسه فعلاً قابل دریافت نیست.';
        }
        try {
            // Never loosen explicit assessment permissions because a report was submitted.
            $tests=AssessmentAssignment::with('assessment:id,title')->where('centre_id',$user->centre_id)
                ->where('client_id',$client->id)
                ->whereExists(fn($q)=>$q->selectRaw('1')->from('counselor_assessment_access as access')
                    ->whereColumn('access.assignment_id','assessment_assignments.id')
                    ->where('access.counselor_id',$user->id)->where('access.centre_id',$user->centre_id))
                ->latest()->get(['id','assessment_id','status','score','result_label','submitted_at','public_id']);
        } catch (\Throwable $exception) {
            report($exception);
            $sectionWarnings[]='فهرست آزمون‌های مجاز فعلاً قابل دریافت نیست.';
        }
        try {
            return response()->view('counselor.client',compact('appointment','name','profileFields','reports','tests','sectionWarnings'))
                ->header('Cache-Control','private, no-store');
        } catch (\Throwable $exception) {
            // A corrupt legacy encrypted report must not make the whole appointment inaccessible.
            report($exception);
            return response()->view('counselor.client-safe',compact('appointment','name'))
                ->header('Cache-Control','private, no-store');
        }
    }
    public function testResult(Request $request,Appointment $appointment,AssessmentAssignment $assignment)
    {
        $user=$this->actor($request);abort_unless($user->hasPermission('appointments.view'),403);
        abort_unless($this->base($request)->whereKey($appointment->getKey())->exists() && (int)$assignment->client_id===(int)$appointment->client_id && (int)$assignment->centre_id===(int)$user->centre_id,404);
        abort_unless(DB::table('counselor_assessment_access')->where('centre_id',$user->centre_id)->where('assignment_id',$assignment->id)->where('counselor_id',$user->id)->exists(),404);
        $client=$appointment->client;$name=CounselorPrivacy::name($client->user);
        $answers=$assignment->responses()->with('question.options')->get()->filter(fn($r)=>$r->question && !preg_match('/phone|national|contact|تلفن|تماس|همراه|کد\s*ملی|شناسنامه|ایمیل/iu',$r->question->prompt) && !($r->question->settings['sensitive']??false))
            ->map(function($r) use($client){
                $values=collect($r->answer??[])->map(fn($v)=>$r->question->options->firstWhere('value',(string)$v)?->label ?? (string)$v)->join('، ');
                $private=collect([$client->user?->phone,$client->user?->national_id])->filter()->flatMap(fn($v)=>[$v,strtr($v,array_combine(range(0,9),['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹']))])->all();
                return ['prompt'=>$r->question->prompt,'answer'=>str_replace($private,'[خصوصی]',$values)];
            });
        return response()->view('counselor.test-result',compact('appointment','assignment','name','answers'))->header('Cache-Control','private, no-store');
    }
    public function grants(Request $request,\App\Models\Client $client)
    {
        $u=$request->user(); abort_unless($u->isSuperAdmin() || (($u->assignedRole?->slug ?? $u->role)==='manager' && (int)$u->centre_id===(int)$client->centre_id),403);
        $assignments=AssessmentAssignment::with('assessment')->where('client_id',$client->id)->where('centre_id',$client->centre_id)->latest()->get();
        $counselors=\App\Models\User::whereHas('roleAssignments',fn($q)=>$q->where('centre_id',$client->centre_id)->whereHas('role',fn($r)=>$r->where('slug','counselor')))->get();
        $grants=DB::table('counselor_assessment_access')->where('centre_id',$client->centre_id)->whereIn('assignment_id',$assignments->pluck('id'))->get();
        return view('clients.test-access',compact('client','assignments','counselors','grants'));
    }
    public function saveGrants(Request $request,\App\Models\Client $client)
    {
        $u=$request->user(); abort_unless($u->isSuperAdmin() || (($u->assignedRole?->slug ?? $u->role)==='manager' && (int)$u->centre_id===(int)$client->centre_id),403);
        $d=$request->validate(['assignment_id'=>'required|integer','counselor_ids'=>'nullable|array|max:100','counselor_ids.*'=>'integer|distinct']);
        AssessmentAssignment::where('centre_id',$client->centre_id)->where('client_id',$client->id)->findOrFail($d['assignment_id']);
        foreach($d['counselor_ids']??[] as $id) abort_unless(\App\Models\User::whereKey($id)->whereHas('roleAssignments',fn($q)=>$q->where('centre_id',$client->centre_id)->whereHas('role',fn($r)=>$r->where('slug','counselor')))->exists(),422);
        DB::transaction(function()use($d,$u,$client){
            DB::table('assessment_assignments')->where('id',$d['assignment_id'])->lockForUpdate()->first();
            DB::table('counselor_assessment_access')->where('centre_id',$client->centre_id)->where('assignment_id',$d['assignment_id'])->delete();
            foreach($d['counselor_ids']??[] as $id) DB::table('counselor_assessment_access')->insert(['centre_id'=>$client->centre_id,'assignment_id'=>$d['assignment_id'],'counselor_id'=>$id,'granted_by'=>$u->id,'created_at'=>now(),'updated_at'=>now()]);
        });
        Audit::record('تغییر دسترسی مشاور به آزمون',$request,'info',['client_id'=>$client->id,'assignment_id'=>$d['assignment_id']],null,'assessment.access.changed');
        return back()->with('success','دسترسی آزمون ذخیره شد.');
    }
}
