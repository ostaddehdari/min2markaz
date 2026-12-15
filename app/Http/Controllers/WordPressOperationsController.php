<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\BranchIntegration;
use App\Models\Centre;
use App\Models\CentreBranch;
use App\Models\CommerceBookingIntent;
use App\Models\TelephonePaymentAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Signed server-to-server WordPress management API. Never return gateway or SIP secrets. */
class WordPressOperationsController extends Controller
{
    public function identity(Centre $centre)
    {
        $branch=CentreBranch::where('centre_id',$centre->id)->where('is_active',true)
            ->orderByDesc('is_default')->orderBy('id')->first();
        return response()->json(['id'=>$centre->id,'name'=>$centre->name,
            'is_active'=>(bool)$centre->is_active,
            'booking_branch_id'=>$branch?->id,
            'timezone'=>$branch?->effectiveTimezone() ?? ($centre->timezone ?: 'Asia/Tehran')])
            ->header('Cache-Control','private,no-store');
    }

    public function catalog(Centre $centre)
    {
        $categories=DB::table('service_categories')->where('centre_id',$centre->id)
            ->orderBy('sort_order')->orderBy('name')->get(['id','name','parent_id','is_general']);
        $topics=DB::table('service_topics as topic')
            ->join('service_categories as category','category.id','=','topic.category_id')
            ->where('category.centre_id',$centre->id)->where('topic.is_active',true)
            ->orderBy('topic.name')->get(['topic.id','topic.category_id','topic.name','topic.allowed_modes']);
        $people=DB::table('counselor_topics as mapping')
            ->join('users as person','person.id','=','mapping.user_id')
            ->leftJoin('staff_profiles as profile','profile.user_id','=','person.id')
            ->join('user_role_centres as assignment',function($join)use($centre){
                $join->on('assignment.user_id','=','person.id')->where('assignment.centre_id',$centre->id);
            })
            ->join('roles as role','role.id','=','assignment.role_id')
            ->where(fn($q)=>$q->where('mapping.centre_id',$centre->id)->orWhereNull('mapping.centre_id'))
            ->where('mapping.is_active',true)
            ->where('person.status','active')->where('person.is_active',true)
            ->where('role.slug','counselor')->where('role.is_active',true)
            ->distinct()->get(['mapping.topic_id','person.id','person.name','person.avatar_path',
                'profile.is_public','profile.public_slug','profile.public_title','profile.job_title','profile.specialty','profile.short_bio']);
        $byTopic=$people->groupBy('topic_id');
        $byCategory=$topics->groupBy('category_id');
        return response()->json(['categories'=>$categories->map(fn($c)=>[
            'id'=>$c->id,'name'=>$c->name,'parent_id'=>$c->parent_id,'is_general'=>(bool)$c->is_general,
            'topics'=>($byCategory->get($c->id)??collect())->map(fn($t)=>[
                'id'=>$t->id,'name'=>$t->name,
                'telephone'=>(bool)str_contains((string)$t->allowed_modes,'"phone"'),
                'counselors'=>($byTopic->get($t->id)??collect())->map(fn($p)=>[
                    'id'=>$p->id,'name'=>$p->name,'profile_public'=>(bool)$p->is_public,
                    'slug'=>$p->is_public ? $p->public_slug : null,
                    'avatar_url'=>$p->is_public && $p->avatar_path ? asset('storage/'.$p->avatar_path) : null,
                    'title'=>$p->is_public ? ($p->public_title ?: $p->job_title) : null,
                    'specialty'=>$p->is_public ? $p->specialty : null,
                    'short_bio'=>$p->is_public ? $p->short_bio : null])->values(),
            ])->values(),
        ])->values()])->header('Cache-Control','private,no-store');
    }
    public function bookings(Request $request, Centre $centre)
    {
        $d = $request->validate([
            'q'=>'nullable|string|max:100', 'branch_id'=>'nullable|integer|min:1',
            'status'=>'nullable|in:all,pending,confirmed,arrived,in_session,completed,cancelled,no_show',
            'payment'=>'nullable|in:all,paid,unpaid,review',
            'journey'=>'nullable|in:all,interested,booked',
            'mode'=>'nullable|in:all,phone,video,in_person',
            'page'=>'nullable|integer|min:1|max:10000',
        ]);
        if (!empty($d['branch_id'])) abort_unless(CentreBranch::where('centre_id',$centre->id)
            ->whereKey($d['branch_id'])->exists(),404);
        $query=Appointment::query()->where('centre_id',$centre->id)
            ->with(['client.user','branch','counselor','topic']);
        $query->when($d['branch_id']??null,fn($q,$id)=>$q->where('branch_id',$id))
            ->when(($d['status']??'all')!=='all',fn($q)=>$q->where('status',$d['status']))
            ->when(($d['mode']??'all')!=='all',fn($q)=>$q->where('mode',$d['mode']));
        if (($d['journey']??'all')==='interested') $query->whereHas('bookingIntent',
            fn($q)=>$q->where('status','pending')->orWhere('status','cancelled'));
        if (($d['journey']??'all')==='booked') $query->whereIn('status',
            ['confirmed','arrived','in_session','completed','no_show']);
        if (($d['payment']??'all')==='paid') $query->where('paid_amount','>',0);
        if (($d['payment']??'all')==='unpaid') $query->where('paid_amount','<=',0)
            ->whereDoesntHave('telephoneAttempt',fn($q)=>$q->whereIn('status',
                ['paid','paid_review','verified','verification_review','manual_review','request_unknown']));
        if (($d['payment']??'all')==='review') $query->whereHas('telephoneAttempt',
            fn($q)=>$q->whereIn('status',['paid_review','verified','verification_review','manual_review','request_unknown']));
        if (!empty($d['q'])) {
            $term=trim($d['q']);
            $query->where(fn($q)=>$q->where('appointment_number','like','%'.$term.'%')
                ->orWhereHas('client.user',fn($u)=>$u->where('name','like','%'.$term.'%')
                    ->orWhere('phone','like','%'.$term.'%')));
        }
        $page=$query->orderByDesc('created_at')->paginate(25);
        $ids=$page->getCollection()->pluck('id');
        $intents=CommerceBookingIntent::where('centre_id',$centre->id)
            ->whereIn('appointment_id',$ids)->orderByDesc('id')->get()->unique('appointment_id')->keyBy('appointment_id');
        $attempts=TelephonePaymentAttempt::where('centre_id',$centre->id)
            ->whereIn('intent_id',$intents->pluck('id'))->get()->keyBy('intent_id');
        $summary=['total'=>Appointment::where('centre_id',$centre->id)->count(),
            'completed'=>Appointment::where('centre_id',$centre->id)->where('status','completed')->count(),
            'unpaid'=>Appointment::where('centre_id',$centre->id)->where('paid_amount','<=',0)->count(),
            'open_intents'=>CommerceBookingIntent::where('centre_id',$centre->id)->where('status','pending')->count()];
        return response()->json(['data'=>$page->getCollection()->map(function($a)use($intents,$attempts){
            $intent=$intents->get($a->id);$attempt=$intent?$attempts->get($intent->id):null;
            return ['id'=>$a->public_id,'number'=>$a->appointment_number,
                'client'=>$a->client?->user?->name,'phone'=>$a->client?->user?->phone,
                'branch_id'=>$a->branch_id,'branch'=>$a->branch?->name,
                'counselor'=>$a->counselor?->display_name,'topic'=>$a->topic?->name,
                'mode'=>$a->mode,'start'=>$a->starts_at->toIso8601String(),
                'status'=>$a->status,'consultation_done'=>$a->status==='completed',
                'payment_status'=>$attempt?->status ?? $a->payment_status,
                'paid_amount'=>(int)$a->paid_amount,'amount'=>(int)$a->final_price,
                'intent_status'=>$intent?->status,'intent_expires_at'=>$intent?->expires_at?->toIso8601String(),
                'journey'=>$intent && in_array($intent->status,['pending','cancelled'],true)
                    ? 'درخواست ناتمام' : 'نوبت ثبت‌شده'];
        })->values(),'summary'=>$summary,'total'=>$page->total(),'page'=>$page->currentPage(),
            'last_page'=>$page->lastPage()])->header('Cache-Control','private,no-store');
    }

    public function branches(Centre $centre)
    {
        $rows=CentreBranch::where('centre_id',$centre->id)->orderByDesc('is_default')->orderBy('name')->get();
        return response()->json(['data'=>$rows->map(fn($b)=>[
            'id'=>$b->id,'name'=>$b->name,'code'=>$b->code,'timezone'=>$b->effectiveTimezone(),
            'phone'=>$b->phone,'is_default'=>(bool)$b->is_default,'is_active'=>(bool)$b->is_active,
        ])])->header('Cache-Control','private,no-store');
    }

    private function branchData(Request $request,Centre $centre,?CentreBranch $branch=null): array
    {
        $d=$request->validate([
            'name'=>'required|string|max:160',
            'code'=>['required','string','max:50','regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('centre_branches','code')->where('centre_id',$centre->id)->ignore($branch?->id)],
            'timezone'=>['nullable','string',Rule::in(timezone_identifiers_list())],
            'phone'=>'nullable|string|max:20','is_active'=>'required|boolean',
        ]);
        $d['code']=strtoupper($d['code']);
        $d['is_active']=$request->boolean('is_active');
        return $d;
    }

    public function createBranch(Request $request,Centre $centre)
    {
        $d=$this->branchData($request,$centre);
        $b=DB::transaction(function()use($centre,$d){
            $first=!CentreBranch::where('centre_id',$centre->id)->exists();
            abort_if($first&&!$d['is_active'],422,'شعبه نخست باید فعال باشد.');
            return CentreBranch::create(['centre_id'=>$centre->id,'is_default'=>$first,...$d]);
        });
        return response()->json(['id'=>$b->id,'message'=>'شعبه در لاراول ایجاد شد.'],201);
    }

    public function updateBranch(Request $request,Centre $centre,CentreBranch $branch)
    {
        abort_unless((int)$branch->centre_id===(int)$centre->id,404);
        $d=$this->branchData($request,$centre,$branch);
        abort_if($branch->is_default&&!$d['is_active'],422,'شعبه پیش‌فرض را نمی‌توان غیرفعال کرد.');
        $branch->update($d);
        return response()->json(['id'=>$branch->id,'message'=>'شعبه در لاراول ویرایش شد.']);
    }

    public function integrations(Centre $centre)
    {
        $configs=BranchIntegration::where('centre_id',$centre->id)
            ->whereIn('category',['payment','sms'])->get();
        $lines=DB::table('voip_lines')->where('centre_id',$centre->id)
            ->select('id','title','did','provider','enabled')->orderBy('id')->get();
        return response()->json(['branches'=>$this->branches($centre)->getData(true)['data'],
            'services'=>$configs->map(fn($i)=>['branch_id'=>$i->branch_id,
                'category'=>$i->category,'driver'=>$i->driver,'active'=>(bool)$i->is_active,
                'sender'=>$i->category==='sms'?data_get($i->settings,'sender'):null])->values(),
            'voip_lines'=>$lines])->header('Cache-Control','private,no-store');
    }
}
