<?php
namespace App\Services\Mind2;
use App\Models\CentreSite;
use App\Models\Mind2Document;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DesignLibrary
{
 public function __construct(private DocumentSchema $schema){}
 public function validateForSite(CentreSite $site,string $kind,array $doc):array {
  $ids=$this->schema->validate($doc,$kind);
  if(count($ids)!==$site->media()->whereIn('id',$ids)->count())throw ValidationException::withMessages(['document'=>'Media must belong to this site']);
  return $ids;
 }
 public function snapshot(Mind2Document $doc):void {
  $doc->revisions()->create(['version'=>$doc->version,'title'=>$doc->title,'document'=>$doc->draft]);
 }
 public function mutate(CentreSite $site,int $id,int $version,callable $action):Mind2Document {
  return DB::transaction(function()use($site,$id,$version,$action){
   $doc=$site->documents()->whereNull('archived_at')->lockForUpdate()->findOrFail($id);
   abort_unless($doc->version===$version,409,'Draft changed. Reload before saving.');
   $action($doc);return $doc->refresh();
  });
 }
 // Only immutable published revisions, scoped to their own document and site.
 public function published(CentreSite $site):array {
  $out=[];$media=[];
  $docs=$site->documents()->whereNull('archived_at')->whereNotNull('published_revision_id')->orderBy('id')->get();
  foreach($docs as $doc){
   $rev=$doc->revisions()->find($doc->published_revision_id);
   if(!$rev)continue;
   try{$ids=$this->validateForSite($site,$doc->kind,$rev->document);}catch(ValidationException $e){continue;}
   foreach($ids as $id)$media[$id]=$id;
   $out[]=['kind'=>$doc->kind,'slug'=>$doc->slug,'title'=>$rev->title,'document'=>$rev->document];
  }
  return ['schemaVersion'=>1,'documents'=>$out,'media'=>array_values($media)];
 }
}
