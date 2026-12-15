<?php
namespace App\Http\Controllers;
use App\Models\{Assessment,AssessmentAssignment,Client,Centre};
use App\Services\{AssessmentPortalService,AssessmentUploadService};
use App\Support\{Audit,CounselorPrivacy};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class AssessmentWorkspaceController extends Controller {
 public function index(Request $r) {
    $u=$r->user();$staff=$u->hasPermission('tests.manage')&&!CounselorPrivacy::isCounselor($u);$centreId=$u->isSuperAdmin()?(int)$r->input('centre_id',$u->centre_id):(int)$u->centre_id;
    $query=AssessmentAssignment::with('client.user','assessment','version')->where('centre_id',$centreId);
    if(!$staff)$query->whereHas('client',fn($c)=>$c->where('user_id',$u->id));
    $metrics=['total'=>(clone $query)->count(),'submitted'=>(clone $query)->where('status','submitted')->count(),'pending'=>(clone $query)->whereIn('status',['not_started','in_progress'])->count(),'review'=>(clone $query)->where('status','submitted')->whereNull('score')->count()];
    $assignments=$query->when($r->filled('status'),fn($q)=>$q->where('status',$r->input('status')))->latest()->paginate(25);
    $assessments=$staff?Assessment::where('centre_id',$centreId)->where('status','published')->get():collect();$centres=$u->isSuperAdmin()?Centre::orderBy('name')->get():collect();
    $linkUrls=$staff?$assignments->getCollection()->mapWithKeys(fn($a)=>[$a->public_id=>app(\App\Services\AssessmentPublicLinkService::class)->url($a)]):collect();
    $smsProviders=$staff?app(AssessmentLinkDeliveryController::class)->providerOptions($centreId):[];
    return view('assessments.workspace',compact('staff','metrics','assignments','assessments','centres','centreId','linkUrls','smsProviders'));
 }
 public function take(Request $r,AssessmentAssignment $assignment,AssessmentPortalService $portal) {
    $this->authorizeOwn($r,$assignment);$payload=$portal->assignmentPayload($assignment,true);return view('assessments.take',compact('assignment','payload'));
 }
 public function save(Request $r,AssessmentAssignment $assignment,AssessmentPortalService $portal) {
    $this->authorizeOwn($r,$assignment);$data=$r->validate(['answers'=>'present|array|max:500','submit'=>'boolean']);$a=$r->boolean('submit')?$portal->submit($assignment,$data['answers']):$portal->save($assignment,$data['answers']);
    return response()->json(['message'=>$r->boolean('submit')?($a->version->form_settings['success_message']??'آزمون ثبت نهایی شد.'):'پاسخ‌ها ذخیره شدند.','data'=>$portal->assignmentPayload($a)]);
 }
 public function upload(Request $r,AssessmentAssignment $assignment,AssessmentUploadService $service) {
    $this->authorizeOwn($r,$assignment);$r->validate(['question_id'=>'required|uuid','file'=>'required|file|max:10240']);$record=$service->store($assignment,$r->input('question_id'),$r->file('file'),$r->user()->id);return response()->json(['id'=>(string)$record->id]);
 }
 public function clients(Request $r) {
    abort_unless($r->user()->hasPermission('tests.manage')&&!CounselorPrivacy::isCounselor($r->user()),403);
    $centre=$r->user()->isSuperAdmin()?(int)$r->input('centre_id'):(int)$r->user()->centre_id;$r->validate(['q'=>'nullable|string|max:100']);
    $rows=Client::where('centre_id',$centre)->with('user')->when($r->filled('q'),fn($q)=>$q->whereHas('user',fn($u)=>$u->where(fn($x)=>$x->where('first_name','like','%'.$r->input('q').'%')->orWhere('last_name','like','%'.$r->input('q').'%'))))->latest()->limit(25)->get()->map(fn($c)=>['id'=>$c->id,'name'=>$c->user->display_name,'code'=>$c->client_code]);
    return response()->json(['clients'=>$rows])->header('Cache-Control','no-store');
 }
 public function download(Request $r,AssessmentAssignment $assignment,\App\Models\PrivateFile $privateFile) {
    $staff=$r->user()->hasPermission('tests.manage')&&!CounselorPrivacy::isCounselor($r->user())&&($r->user()->isSuperAdmin()||(int)$r->user()->centre_id===(int)$assignment->centre_id);
    if(!$staff)$this->authorizeOwn($r,$assignment);
    abort_unless((int)$privateFile->client_id===(int)$assignment->client_id&&str_starts_with((string)$privateFile->description,'assessment:'.$assignment->public_id.':')&&$assignment->responses()->where('assessment_question_id',function($q)use($privateFile){$q->select('id')->from('assessment_questions')->where('public_id',substr($privateFile->description,strrpos($privateFile->description,':')+1));})->exists(),404);
    abort_if($privateFile->scan_status==='infected',423,'فایل مسدود است.');$disk=\Illuminate\Support\Facades\Storage::disk($privateFile->disk);abort_unless($disk->exists($privateFile->path),404);abort_unless(hash_equals($privateFile->sha256,hash_file('sha256',$disk->path($privateFile->path))),409);
    Audit::record('دریافت پیوست پاسخ آزمون',$r,'info',['assignment_id'=>$assignment->id,'file_id'=>$privateFile->id],null,'assessment.file_downloaded');return $disk->download($privateFile->path,$privateFile->original_name,['X-Content-Type-Options'=>'nosniff']);
 }
 public function grant(Request $r) {
    abort_unless($r->user()->hasPermission('tests.manage')&&!CounselorPrivacy::isCounselor($r->user()),403);$d=$r->validate(['assessment_id'=>'required|integer','client_id'=>'required|integer','expires_days'=>'nullable|integer|between:1,365']);
    $a=Assessment::whereKey($d['assessment_id'])->where('status','published')->with('currentVersion')->firstOrFail();abort_unless($r->user()->isSuperAdmin()||(int)$r->user()->centre_id===(int)$a->centre_id,403);
    $client=Client::where('centre_id',$a->centre_id)->findOrFail($d['client_id']);
    AssessmentAssignment::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$a->centre_id,'assessment_id'=>$a->id,'assessment_version_id'=>$a->current_version_id,'client_id'=>$client->id,'source'=>'centre','external_reference'=>'centre:'.Str::uuid(),'external_reference_hash'=>hash('sha256',(string)Str::uuid()),'status'=>'not_started','expires_at'=>isset($d['expires_days'])?now()->addDays($d['expires_days']):null,'metadata'=>['assigned_by'=>$r->user()->id]]);
    Audit::record('تخصیص آزمون به مراجع',$r,'info',['client_id'=>$client->id,'assessment_id'=>$a->id],null,'assessment.assigned');return back()->with('success','آزمون به مراجع تخصیص داده شد.');
 }
 public function review(Request $r,AssessmentAssignment $assignment) {
    abort_unless($r->user()->hasPermission('tests.manage')&&!CounselorPrivacy::isCounselor($r->user())&&($r->user()->isSuperAdmin()||(int)$r->user()->centre_id===(int)$assignment->centre_id),403);
    $assignment->load('client.user','assessment','version.sections.questions.options','responses.question');return view('assessments.review',compact('assignment'));
 }
 public function score(Request $r,AssessmentAssignment $assignment) {
    $this->review($r,$assignment);abort_unless($assignment->status==='submitted',422);$d=$r->validate(['score'=>'required|numeric|between:-1000000,1000000','result_label'=>'required|string|max:200','groups'=>'nullable|array|max:100','groups.*.name'=>'required|string|max:100|distinct','groups.*.score'=>'required|numeric|between:-1000000,1000000','groups.*.label'=>'nullable|string|max:200']);
    DB::transaction(function()use($assignment,$r,$d){$a=AssessmentAssignment::whereKey($assignment->id)->lockForUpdate()->firstOrFail();$payload=$a->result_payload??[];$payload['groups']=$d['groups']??[];$payload['manual_review']=false;$payload['reviewed_by']=$r->user()->id;$payload['reviewed_at']=now()->toIso8601String();$a->update(['score'=>$d['score'],'result_label'=>$d['result_label'],'result_payload'=>$payload]);});
    Audit::record('ثبت بررسی متخصص آزمون',$r,'info',['assignment_id'=>$assignment->id],null,'assessment.reviewed');app(\App\Services\AssessmentDeliveryService::class)->completed($assignment->id);return back()->with('success','بررسی و نمره‌ها ثبت شدند.');
 }
 private function authorizeOwn(Request $r,AssessmentAssignment $a): void { abort_unless((int)$a->centre_id===(int)$r->user()->centre_id && Client::whereKey($a->client_id)->where('user_id',$r->user()->id)->exists(),403); }
}
