<?php
namespace App\Services;
use App\Models\{AssessmentBundle,AssessmentBundleEnrollment,AssessmentAssignment,Client,Assessment};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class AssessmentBundleService {
 public function grant(AssessmentBundle $bundle,Client $client,string $source,string $reference,?int $days=null,array $metadata=[]):AssessmentBundleEnrollment {
  abort_unless((int)$bundle->centre_id===(int)$client->centre_id&&$bundle->is_active&&!$client->merged_into_id,404);
  return DB::transaction(function()use($bundle,$client,$source,$reference,$days,$metadata){
   DB::table('clients')->where('id',$client->id)->lockForUpdate()->first();$hash=hash('sha256',$reference);
   $old=AssessmentBundleEnrollment::where('centre_id',$client->centre_id)->where('source',$source)->where('reference_hash',$hash)->first();if($old){abort_unless((int)$old->client_id===(int)$client->id&&(int)$old->assessment_bundle_id===(int)$bundle->id,409);return $old;}
   $bundle=AssessmentBundle::whereKey($bundle->id)->lockForUpdate()->firstOrFail();$items=$bundle->items()->with('assessment.currentVersion')->get();abort_if($items->isEmpty(),422,'بسته خالی است.');
   foreach($items as $item)abort_unless($item->assessment&&$item->assessment->status==='published'&&$item->assessment->currentVersion?->status==='published',422,'همه آزمون‌های بسته باید منتشر شده باشند.');
   $snapshot=['title'=>$bundle->title,'revision'=>$bundle->revision,'sequential'=>$bundle->sequential,'items'=>$items->map(fn($i)=>['assessment_id'=>$i->assessment_id,'version_id'=>$i->assessment->current_version_id,'title'=>$i->assessment->title,'position'=>$i->position])->all(),'delivery'=>app(AssessmentDeliveryService::class)->settings($bundle),'metadata'=>$metadata];
   $e=AssessmentBundleEnrollment::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$client->centre_id,'client_id'=>$client->id,'assessment_bundle_id'=>$bundle->id,'reference_hash'=>$hash,'source'=>$source,'snapshot'=>$snapshot,'expires_at'=>$days?now()->addDays($days):null]);
   foreach($snapshot['items'] as $item)AssessmentAssignment::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$client->centre_id,'client_id'=>$client->id,'assessment_id'=>$item['assessment_id'],'assessment_version_id'=>$item['version_id'],'source'=>$source,'external_reference'=>$reference.':'.$item['position'],'external_reference_hash'=>hash('sha256',$reference.':'.$item['position']),'bundle_enrollment_id'=>$e->id,'bundle_position'=>$item['position'],'status'=>'not_started','expires_at'=>$e->expires_at,'metadata'=>$metadata]);
   DB::afterCommit(fn()=>app(AssessmentDeliveryService::class)->bundleLink($e->id));return $e;
  },3);
 }
 public function locked(AssessmentAssignment $a):bool {
  if(!$a->bundle_enrollment_id)return false;$e=$a->enrollment;return !$e||$e->status==='cancelled'||(($e->snapshot['sequential']??true)&&$e->assignments()->where('bundle_position','<',$a->bundle_position)->where('status','!=','submitted')->exists());
 }
 public function assertUnlocked(AssessmentAssignment $a):void {abort_if($this->locked($a),423,'ابتدا آزمون قبلی این بسته را ثبت نهایی کنید.');}
 public function payload(AssessmentBundleEnrollment $e):array{return ['id'=>$e->public_id,'title'=>$e->snapshot['title'],'status'=>$e->status,'sequential'=>$e->snapshot['sequential']??true,'total'=>count($e->snapshot['items']),'completed'=>$e->assignments()->where('status','submitted')->count()];}
}
