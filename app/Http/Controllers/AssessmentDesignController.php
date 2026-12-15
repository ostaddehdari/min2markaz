<?php
namespace App\Http\Controllers;
use App\Models\{Assessment,Centre};
use App\Services\{AssessmentBuilderService,AssessmentStudioService,AssessmentDesignRules};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class AssessmentDesignController extends Controller {
 private function actor(Request $r):void {abort_unless($r->user()->hasPermission('tests.manage')&&!\App\Support\CounselorPrivacy::isCounselor($r->user()),403);}
 public function contract(Request $r){$this->actor($r);return response()->download(resource_path('data/assessment-ai-contract.json'),'ensha-assessment-ai-contract.json',['Content-Type'=>'application/json']);}
 public function import(Request $r,AssessmentBuilderService $builder,AssessmentStudioService $studio){
  $this->actor($r);$d=$r->validate(['design'=>'required|array','design.schema'=>'required|in:ensha-assessment-v1,ensha-assessment-v2','design.state'=>'required|array','preview'=>'boolean','centre_id'=>'nullable|integer|exists:centres,id']);
  abort_if(strlen($r->getContent())>2000000,413,'فایل طرح باید کوچک‌تر از ۲ مگابایت باشد.');$r->merge(['state'=>$d['design']['state'],'fingerprint'=>str_repeat('0',64)]);$v=AssessmentDesignRules::validate($r);$state=$v['state'];foreach(array_keys($state['sections']) as $i){unset($state['sections'][$i]['id']);foreach(array_keys($state['sections'][$i]['questions']??[]) as $j){unset($state['sections'][$i]['questions'][$j]['id'],$state['sections'][$i]['questions'][$j]['public_id']);}}$v['state']=$state;
  if($r->boolean('preview'))return response()->json(['state'=>$v['state'],'fields'=>collect($state['sections'])->sum(fn($s)=>count($s['questions']??[]))]);
  $centre=$r->user()->isSuperAdmin()?(int)($d['centre_id']??0):(int)$r->user()->centre_id;abort_unless(Centre::whereKey($centre)->exists(),422,'مرکز را انتخاب کنید.');
  $a=DB::transaction(function()use($r,$builder,$studio,$v,$centre){$a=$builder->create(['centre_id'=>$centre,'code'=>'AI-'.Str::upper(Str::random(10)),'title'=>$v['state']['title']],$r->user());$version=$a->versions()->firstOrFail();$studio->save($a,$version,$v['state'],$studio->fingerprint($a,$version));return $a;});
  \App\Support\Audit::record('ساخت آزمون با طرح JSON',$r,'info',['assessment_id'=>$a->id],$a,'assessment.json_import');return response()->json(['url'=>route('assessments.show',$a),'id'=>$a->public_id],201);
 }
}
