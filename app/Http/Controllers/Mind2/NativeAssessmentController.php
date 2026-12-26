<?php
namespace App\Http\Controllers\Mind2;
use App\Http\Controllers\Controller;
use App\Models\{AssessmentAssignment,AssessmentDelivery};
use App\Services\{AssessmentPortalService,AssessmentUploadService};
use App\Services\Mind2\PortalIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,URL};

final class NativeAssessmentController extends Controller {
 public function __construct(private PortalIdentity $identity,private AssessmentPortalService $portal){}
 private function assigned(Request $r,string $slug,string $assignment):array{
  $s=$this->identity->site($slug);$c=$this->identity->client($r,$s);
  return [$s,AssessmentAssignment::where('centre_id',$s->centre_id)->where('client_id',$c->id)->where('public_id',$assignment)->firstOrFail()];
 }
 /** Only preassigned, synthetic, non-clinical assessments can be answered in this demo.
  * assigned() already checks the client, tenant and account ownership. All other demo
  * writes (including uploads, payments and real tests) stay disabled. */
 private function writableAssignment($site,$assignment):void {
  if(!$site->centre->is_demo)return;
  abort_unless($assignment->source===\App\Services\Mind2\TarannomDemoProvisioner::SOURCE
   && ($assignment->metadata['non_clinical_demo']??false)===true
   && (int)($assignment->metadata['native_site_id']??0)===(int)$site->id,403);
 }
 private function json($data){return response()->json($data)->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');}
 private function payload($a,bool $questions=false):array {
  $data=$this->portal->assignmentPayload($a,$questions);
  unset($data['score'],$data['result'],$data['result_label'],$data['bundle']);
  return $data;
 }
 public function show(Request $r,string $slug,string $assignment){[, $a]=$this->assigned($r,$slug,$assignment);return $this->json($this->payload($a,true));}
 public function link(Request $r,string $slug,string $assignment){
  [, $a]=$this->assigned($r,$slug,$assignment);
  abort_unless($this->payload($a)['can_take'],410);
  $expiry=now()->addHours(24);if($a->expires_at&&$a->expires_at->lt($expiry))$expiry=$a->expires_at;
  $url=URL::temporarySignedRoute('mind2.tests.link',$expiry,['slug'=>$slug,'assignment'=>$assignment],false);if($r->attributes->has('mind2.external_site'))$url=rtrim(config('app.url'),'/').$url;return $this->json(['url'=>$url]);
 }
 public function openLink(Request $r,string $slug,string $assignment){
  abort_unless($r->hasValidSignature(false),403);
  [, $a]=$this->assigned($r,$slug,$assignment);
  abort_unless($this->payload($a)['can_take'],410);
  return redirect()->route('mind2.tests.page',['slug'=>$slug,'assignment'=>$assignment])->header('Referrer-Policy','no-referrer');
 }
 public function save(Request $r,string $slug,string $assignment){
  [$s,$a]=$this->assigned($r,$slug,$assignment);$this->writableAssignment($s,$a);
  $d=$r->validate(['answers'=>'present|array|max:500']);
  return $this->json($this->payload($this->portal->save($a,$d['answers'])));
 }
 public function submit(Request $r,string $slug,string $assignment){
  [$s,$a]=$this->assigned($r,$slug,$assignment);$this->writableAssignment($s,$a);
  $d=$r->validate(['answers'=>'present|array|max:500']);
  $a=DB::transaction(function()use($a,$d){$locked=AssessmentAssignment::whereKey($a->id)->lockForUpdate()->firstOrFail();return $locked->status==='submitted'?$locked:$this->portal->submit($locked,$d['answers']);},3);
  return $this->json($this->payload($a));
 }
 public function upload(Request $r,string $slug,string $assignment,AssessmentUploadService $uploads){
  [$s,$a]=$this->assigned($r,$slug,$assignment);$this->identity->live($s);
  $d=$r->validate(['question_id'=>'required|uuid','file'=>'required|file|max:10240']);
  $file=$uploads->store($a,$d['question_id'],$r->file('file'),$r->user()->id);
  return $this->json(['id'=>$file->id,'name'=>$file->original_name]);
 }
 public function report(Request $r,string $slug,string $report){
  $s=$this->identity->site($slug);$c=$this->identity->client($r,$s);
  $d=AssessmentDelivery::where('centre_id',$s->centre_id)->where('client_id',$c->id)->where('public_id',$report)->where('status','ready')->with('document')->firstOrFail();
  abort_unless($d->document && (int)$d->document->centre_id===(int)$s->centre_id,404);
  return $this->json(['title'=>$d->document->title,'snapshot'=>$d->document->snapshot]);
 }
}
