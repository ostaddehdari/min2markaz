<?php
namespace App\Services\Mind2;
use App\Models\{CentreSite,CentreSiteCredential,Mind2Document};
use Illuminate\Support\Facades\DB;
final class SiteDelivery {
 public function __construct(private DesignLibrary $library,private SiteDesignOptions $options){}
 public function audit(CentreSite $s,string $event,?int $actor=null,?string $domain=null):void{
  DB::table('mind2_site_events')->insert(['centre_site_id'=>$s->id,'actor_id'=>$actor,'event'=>$event,'domain'=>$domain,'created_at'=>now(),'updated_at'=>now()]);
 }
 public function preview(CentreSite $s):array{
  $docs=[];$media=[];foreach($s->documents()->whereNull('archived_at')->orderBy('id')->get() as $d){
   $ids=$this->library->validateForSite($s,$d->kind,$d->draft);$media=array_merge($media,$ids);
   $docs[]=['kind'=>$d->kind,'slug'=>$d->slug,'title'=>$d->title,'document'=>$d->draft];
  }return ['schemaVersion'=>1,'documents'=>$docs,'media'=>array_values(array_unique($media))];
 }
 public function saveRelease(CentreSite $s,array $expected,int $actor):int{
  return DB::transaction(function()use($s,$expected,$actor){
   $s=CentreSite::whereKey($s->id)->lockForUpdate()->firstOrFail();
   $docs=$s->documents()->whereNull('archived_at')->orderBy('id')->lockForUpdate()->get();
   abort_unless($docs->count()===count($expected)&&$docs->isNotEmpty(),409,'فهرست برگه‌ها تغییر کرده است.');
   foreach($docs as $d){abort_unless(isset($expected[$d->id])&&(int)$expected[$d->id]===$d->version,409,'نسخه پیش‌نویس تغییر کرده است.');
    $this->library->validateForSite($s,$d->kind,$d->draft);$rev=$d->revisions()->where('version',$d->version)->firstOrFail();$d->update(['published_revision_id'=>$rev->id]);}
   $s->update(['status'=>'published','published_at'=>now()]);
   return $this->record($s,$actor,'published');
  },3);
 }
 private function record(CentreSite $s,int $actor,string $event):int {
  $seq=(int)DB::table('mind2_site_releases')->where('centre_site_id',$s->id)->max('sequence')+1;
  $snapshot=['settings'=>$s->settings,'options'=>$this->options->get($s)['options'],'documents'=>$s->documents()->whereNull('archived_at')->whereNotNull('published_revision_id')->pluck('published_revision_id','id')->all()];
  DB::table('mind2_site_releases')->insert(['centre_site_id'=>$s->id,'sequence'=>$seq,'snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'actor_id'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
  $this->audit($s,$event,$actor);return $seq;
 }
 public function rollback(CentreSite $s,int $sequence,int $actor):int{
  return DB::transaction(function()use($s,$sequence,$actor){
   $s=CentreSite::whereKey($s->id)->lockForUpdate()->firstOrFail();
   $release=DB::table('mind2_site_releases')->where('centre_site_id',$s->id)->where('sequence',$sequence)->first();abort_unless($release,404);
   $snap=json_decode($release->snapshot,true,512,JSON_THROW_ON_ERROR);
   $docs=$s->documents()->lockForUpdate()->get()->keyBy('id');
   foreach($snap['documents'] as $id=>$revision){$d=$docs->get($id);abort_unless($d,409);$r=$d->revisions()->findOrFail($revision);$this->library->validateForSite($s,$d->kind,$r->document);}
   foreach($docs as $id=>$d){$revision=$snap['documents'][$id]??null;$d->update(['published_revision_id'=>$revision]+($revision?['archived_at'=>null]:[]));}
   $s->update(['settings'=>$snap['settings'],'status'=>'published','published_at'=>now()]);
   $before=$this->options->get($s);$this->options->save($s,$before['version'],$snap['options']);
   return $this->record($s,$actor,'rollback');
  },3);
 }
 public function credential(CentreSite $site,string $token,?string $domain=null):CentreSiteCredential{
  abort_unless(preg_match('/^[a-f0-9]{64}$/D',$token),401);
  $c=$site->credential()->first();
  abort_unless($c?->verified_at&&$c->token_hash&&$c->token_expires_at?->isFuture()&&hash_equals($c->token_hash,hash('sha256',$token))&&($domain===null||hash_equals($c->domain,$domain)),401);
  return $c;
 }
 public function status(CentreSite $s):array {
  $c=$s->credential()->first();return ['domain'=>$c?->domain,'verified'=>(bool)$c?->verified_at,'active'=>(bool)($c?->verified_at&&$c?->token_hash&&$c?->token_expires_at?->isFuture()),'last_connected_at'=>$c?->last_connected_at?->toIso8601String(),'token_expires_at'=>$c?->token_expires_at?->toIso8601String(),'enrollment_pending'=>(bool)($c?->enrollment_hash&&$c?->enrollment_expires_at?->isFuture())];
 }
}
