<?php
namespace App\Http\Controllers;

use App\Models\{Appointment,Assessment,AssessmentAssignment,Client,CashRegisterSession};
use App\Services\CalendarClientProfile;
use App\Support\{Audit,CounselorPrivacy};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AppointmentDeskController extends Controller
{
    private function actor(Request $r): int
    {
        abort_unless($r->user()->centre_id&&$r->user()->hasPermission('appointments.manage')&&!CounselorPrivacy::isCounselor($r->user()),403);
        return (int)$r->user()->centre_id;
    }
    private function canAssign(Request $r): bool {return $r->user()->hasPermission('tests.assign')||$r->user()->hasPermission('tests.manage');}
    public function show(Request $r,Appointment $appointment,CalendarClientProfile $profile)
    {
        abort_unless((int)$appointment->centre_id===$this->actor($r),404);$appointment->load('client.user','topic','counselor');
        $a=$appointment;$data=['appointment'=>['id'=>$a->id,'number'=>$a->appointment_number,'client_id'=>$a->client_id,'client'=>$a->client->user->display_name,'topic'=>$a->topic_name_snapshot?:$a->topic?->name,'counselor'=>$a->counselor?->display_name,'mode'=>$a->mode,'status'=>$a->status,'status_label'=>$a->status_snapshot?:$a->status,'notes'=>$a->notes],...$this->clientData($r,$a->client,$profile,$a->topic_id)];
        $data['finance']=$r->user()->hasPermission('payments.view')?$this->finance($r,$a):null;
        return response()->json($data)->header('Cache-Control','private, no-store');
    }
    public function client(Request $r,Client $client,CalendarClientProfile $profile)
    {
        abort_unless((int)$client->centre_id===$this->actor($r)&&!$client->merged_into_id,404);
        return response()->json($this->clientData($r,$client,$profile,$r->integer('topic_id')?:null))->header('Cache-Control','private, no-store');
    }
    private function clientData(Request $r,Client $c,CalendarClientProfile $profile,?int $topic=null): array
    {
        $can=$this->canAssign($r);$assignments=$can?AssessmentAssignment::with('assessment','version')->where('centre_id',$c->centre_id)->where('client_id',$c->id)->latest('created_at')->limit(200)->get():collect();
        $linkService=app(\App\Services\AssessmentPublicLinkService::class);
        $providers=$can?app(\App\Http\Controllers\AssessmentLinkDeliveryController::class)->providerOptions((int)$c->centre_id):[];
        $suggestedTestIds=$can&&$topic?DB::table('topic_assessment_offerings')->where('centre_id',$c->centre_id)
            ->where('topic_id',$topic)->whereNotNull('assessment_id')->pluck('assessment_id')->all():[];
        if($can&&$topic){$rule=DB::table('topic_assessment_delivery_rules')->where('centre_id',$c->centre_id)
            ->where('topic_id',$topic)->whereNotNull('assessment_id')->value('assessment_id');if($rule)$suggestedTestIds[]=$rule;}
        return ['client'=>$r->user()->hasPermission('clients.view')?$profile->payload($r,$c):['id'=>$c->id,'name'=>$c->user->display_name],
            'permissions'=>['profile'=>$r->user()->hasPermission('clients.view'),'profile_edit'=>$profile->canEdit($r,$c),'tests'=>$can,'payments'=>$r->user()->hasPermission('payments.view'),'payment_create'=>$r->user()->hasPermission('payments.create'),'register_open'=>$r->user()->hasPermission('cash_register.manage')],
            'tests'=>$can?['topic_id'=>$topic,'bundles'=>\App\Models\AssessmentBundle::where('centre_id',$c->centre_id)->where('is_active',true)->when($topic,fn($q)=>$q->whereIn('id',DB::table('topic_assessment_offerings')->where('centre_id',$c->centre_id)->where('topic_id',$topic)->whereNotNull('assessment_bundle_id')->select('assessment_bundle_id')))->when(!$topic&&!$r->user()->hasPermission('tests.manage'),fn($q)=>$q->whereRaw('1=0'))->orderBy('title')->get(['id','title','sequential'])->map(fn($b)=>['id'=>$b->id,'title'=>$b->title,'sequential'=>$b->sequential]),'sms_providers'=>$providers,'eitaa_single'=>\App\Services\Messengers\EitaaDelivery::enabled((int)$c->centre_id,'assessment_single'),'eitaa_bundle'=>\App\Services\Messengers\EitaaDelivery::enabled((int)$c->centre_id,'assessment_bundle'),'enrollments'=>\App\Models\AssessmentBundleEnrollment::where('centre_id',$c->centre_id)->where('client_id',$c->id)->latest()->limit(100)->get()->map(fn($e)=>[...app(\App\Services\AssessmentBundleService::class)->payload($e),'links'=>$linkService->bundleItems($e),'send_url'=>route('assessment-links.bundle-send',$e)]), 'portal_url'=>app(\App\Services\AssessmentDeliveryService::class)->portalUrl($c->centre_id),'available'=>Assessment::where('centre_id',$c->centre_id)->where('status','published')->whereNotNull('current_version_id')->whereHas('currentVersion',fn($q)=>$q->where('status','published'))->orderBy('title')->get(['id','title','category','current_version_id'])->map(fn($a)=>['id'=>$a->id,'title'=>$a->title,'category'=>$a->category,'suggested'=>in_array($a->id,$suggestedTestIds)])->sortByDesc('suggested')->values(),
                'assignments'=>$assignments->map(fn($a)=>['id'=>$a->public_id,'assessment_id'=>$a->assessment_id,'title'=>$a->assessment?->title,'version'=>$a->version?->version_number,'status'=>$a->status,'active'=>in_array($a->status,['not_started','in_progress'],true)&&(!$a->expires_at||$a->expires_at->isFuture()),'expires_at'=>$a->expires_at?->toIso8601String(),'created_at'=>$a->created_at?->toIso8601String(),'test_url'=>$linkService->url($a),'send_url'=>route('assessment-links.send',$a),'rotate_url'=>route('assessment-links.rotate',$a),'submitted_at'=>$a->submitted_at?->toIso8601String(),'score'=>$a->score,'result_label'=>$a->result_label,'analysis_url'=>$a->status==='submitted'?route('assessment-insights.staff',$a):null,'review_url'=>($r->user()->hasPermission('tests.manage')&&$a->status==='submitted')?route('assessment-workspace.review',$a):null])]:null];
    }
    public function profile(Request $r,Client $client,CalendarClientProfile $profile)
    {
        $this->actor($r);return response()->json(['client'=>$profile->update($r,$client),'message'=>'مشخصات مراجع ذخیره شد.'])->header('Cache-Control','private, no-store');
    }
    public function assign(Request $r,Client $client)
    {
        abort_unless((int)$client->centre_id===$this->actor($r)&&!$client->merged_into_id&&$client->status==='active',404);abort_unless($this->canAssign($r),403);
        $d=$r->validate(['assessment_id'=>'required_without:bundle_id|nullable|integer|prohibits:bundle_id','bundle_id'=>'required_without:assessment_id|nullable|integer|prohibits:assessment_id','topic_id'=>'nullable|integer','appointment_id'=>'nullable|integer','expires_days'=>'nullable|integer|between:1,365','idempotency_key'=>'required|uuid']);
        $topic=$d['topic_id']??null;if(!empty($d['appointment_id'])){$a=Appointment::where('centre_id',$client->centre_id)->where('client_id',$client->id)->findOrFail($d['appointment_id']);$topic=$a->topic_id;}
        // tests.assign authorizes a secretary to activate a published standalone test
        // for a client in their centre, even before a consultation is booked.
        if(!empty($d['bundle_id'])&&!$r->user()->hasPermission('tests.manage')){abort_unless($topic&&DB::table('topic_assessment_offerings')->where('centre_id',$client->centre_id)->where('topic_id',$topic)->where('assessment_bundle_id',$d['bundle_id'])->exists(),422,'این بسته برای موضوع مشاوره مجاز نشده است.');}
        if(!empty($d['bundle_id'])){$b=\App\Models\AssessmentBundle::where('centre_id',$client->centre_id)->findOrFail($d['bundle_id']);$e=app(\App\Services\AssessmentBundleService::class)->grant($b,$client,'centre','calendar-bundle:'.$r->user()->id.':'.$d['idempotency_key'],$d['expires_days']??null,['assigned_by'=>$r->user()->id,'channel'=>'calendar']);return response()->json(['message'=>'بسته فعال شد؛ لینک در صف پیامک مراجع قرار گرفت.','enrollment_id'=>$e->public_id,'portal_url'=>app(\App\Services\AssessmentDeliveryService::class)->portalUrl($client->centre_id),'links'=>app(\App\Services\AssessmentPublicLinkService::class)->bundleItems($e)]);}
        $test=Assessment::where('centre_id',$client->centre_id)->where('status','published')->whereHas('currentVersion',fn($q)=>$q->where('status','published'))->findOrFail($d['assessment_id']);
        $hash=hash('sha256','calendar:'.$r->user()->id.':'.$d['idempotency_key']);
        $a=DB::transaction(function()use($r,$client,$test,$d,$hash){DB::table('clients')->where('id',$client->id)->lockForUpdate()->first();
            $existing=AssessmentAssignment::where('centre_id',$client->centre_id)->where('source','centre')->where('external_reference_hash',$hash)->first();
            if($existing){abort_unless((int)$existing->client_id===(int)$client->id&&(int)$existing->assessment_id===(int)$test->id,422,'کلید ثبت برای عملیات دیگری استفاده شده است.');return $existing;}
            $active=AssessmentAssignment::where('centre_id',$client->centre_id)->where('client_id',$client->id)->where('assessment_id',$test->id)->whereIn('status',['not_started','in_progress'])->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))->latest()->first();if($active)return $active;
            return AssessmentAssignment::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$client->centre_id,'client_id'=>$client->id,'assessment_id'=>$test->id,'assessment_version_id'=>$test->current_version_id,'source'=>'centre','external_reference'=>'calendar:'.$r->user()->id.':'.$d['idempotency_key'],'external_reference_hash'=>$hash,'status'=>'not_started','expires_at'=>isset($d['expires_days'])?now()->addDays($d['expires_days']):null,'metadata'=>['assigned_by'=>$r->user()->id,'channel'=>'calendar']]);
        },3);
        Audit::record('تخصیص آزمون از اسکجول',$r,'info',['assignment_id'=>$a->public_id,'client_id'=>$client->id,'assessment_id'=>$test->id],null,'assessment.calendar_assigned');
        return response()->json(['message'=>'آزمون برای مراجع فعال است. لینک با شماره معتبر در صف پیامک قرار می‌گیرد.','assignment_id'=>$a->public_id,'portal_url'=>app(\App\Services\AssessmentDeliveryService::class)->portalUrl($client->centre_id),'test_url'=>app(\App\Services\AssessmentPublicLinkService::class)->url($a)])->header('Cache-Control','private, no-store');
    }
    private function finance(Request $r,Appointment $a): array
    {
        $payments=$a->paymentTransactions()->with('receipt')->orderByDesc('id')->limit(100)->get();
        $register=CashRegisterSession::where('centre_id',$a->centre_id)->where('cashier_id',$r->user()->id)->where('status','open')->first();
        return ['final'=>(int)$a->final_price,'paid'=>(int)$a->paid_amount,'balance'=>(int)$a->balance_amount,'currency'=>$a->currency?:'IRR','status'=>$a->payment_status,'can_receive'=>$a->status!=='cancelled','register'=>$register?['number'=>$register->session_number,'id'=>$register->public_id]:null,
            'payments'=>$payments->map(fn($p)=>['id'=>$p->public_id,'number'=>$p->transaction_number,'kind'=>$p->kind,'method'=>$p->method,'amount'=>(int)$p->amount,'signed_amount'=>(int)$p->signed_amount,'reference'=>$p->reference_number,'occurred_at'=>$p->occurred_at?->toIso8601String(),'idempotency_key'=>(int)$p->created_by===(int)$r->user()->id?$p->idempotency_key:null,'receipt'=>$p->receipt?['number'=>$p->receipt->receipt_number,'snapshot'=>$p->receipt->snapshot]:null])];
    }
}
