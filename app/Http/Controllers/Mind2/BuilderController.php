<?php
namespace App\Http\Controllers\Mind2;

use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\CentreSite;
use App\Models\Mind2Document;
use App\Services\Mind2\CentreSiteAccess;
use App\Services\Mind2\DesignLibrary;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BuilderController extends Controller
{
 public function __construct(private CentreSiteAccess $access,private DesignLibrary $library){}
 private function site(Request $r,Centre $centre,int $site):CentreSite {
  abort_unless($this->access->manage($r->user(),$centre),403);
  return $centre->sites()->findOrFail($site);
 }
 private function data(Mind2Document $d):array {
  return ['id'=>$d->id,'kind'=>$d->kind,'slug'=>$d->slug,'title'=>$d->title,'version'=>$d->version,
   'draft'=>$d->draft,'published_document'=>$d->published_revision_id?$d->revisions()->find($d->published_revision_id)?->document:null,'published_revision_id'=>$d->published_revision_id,
   'revisions'=>$d->revisions()->latest('version')->limit(100)->get(['id','version','title','created_at'])];
 }
 public function editor(Request $r,Centre $centre,int $site){
  $record=$this->site($r,$centre,$site);
  return response()->view('mind2.builder',['site'=>$record,'centre'=>$centre])->header('Cache-Control','no-store');
 }
 public function index(Request $r,Centre $centre,int $site){
  $record=$this->site($r,$centre,$site);
  return response()->json(['documents'=>$record->documents()->whereNull('archived_at')->orderBy('kind')->orderBy('title')->get(['id','kind','slug','title','version','published_revision_id','updated_at']),
    'media'=>$record->media()->latest()->get(['id','mime','size'])])->header('Cache-Control','no-store');
 }
 public function store(Request $r,Centre $centre,int $site){
  $record=$this->site($r,$centre,$site);
  $v=$r->validate(['kind'=>['required',Rule::in(['page','header','footer'])],'slug'=>['required','string','max:80','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'],
    'title'=>'required|string|max:140','document'=>'required|array']);
  abort_if($record->documents()->count()>=100,422,'Site document limit reached.');
  $this->library->validateForSite($record,$v['kind'],$v['document']);
  try{$d=DB::transaction(function()use($record,$v){
    $d=$record->documents()->create(['kind'=>$v['kind'],'slug'=>$v['slug'],'title'=>$v['title'],'draft'=>$v['document'],'version'=>1]);
    $this->library->snapshot($d);return $d;
  });}catch(UniqueConstraintViolationException $e){abort(409,'Document slug already used');}
  return response()->json($this->data($d),201);
 }
 public function show(Request $r,Centre $centre,int $site,int $document){
  $record=$this->site($r,$centre,$site);
  return response()->json($this->data($record->documents()->whereNull('archived_at')->findOrFail($document)))->header('Cache-Control','no-store');
 }
 public function update(Request $r,Centre $centre,int $site,int $document){
  $record=$this->site($r,$centre,$site);
  $v=$r->validate(['version'=>'required|integer|min:1','title'=>'required|string|max:140','document'=>'required|array']);
  $d=$this->library->mutate($record,$document,(int)$v['version'],function($d)use($record,$v){
   $this->library->validateForSite($record,$d->kind,$v['document']);
   $d->update(['title'=>$v['title'],'draft'=>$v['document'],'version'=>$d->version+1]);$this->library->snapshot($d);
  });return response()->json($this->data($d));
 }
 public function publish(Request $r,Centre $centre,int $site,int $document){
  $record=$this->site($r,$centre,$site);$v=$r->validate(['version'=>'required|integer|min:1']);
  $d=$this->library->mutate($record,$document,(int)$v['version'],function($d)use($record){
   $this->library->validateForSite($record,$d->kind,$d->draft);
   $rev=$d->revisions()->where('version',$d->version)->firstOrFail();
   $d->update(['published_revision_id'=>$rev->id]);
  });return response()->json($this->data($d));
 }
 public function restore(Request $r,Centre $centre,int $site,int $document){
  $record=$this->site($r,$centre,$site);$v=$r->validate(['version'=>'required|integer|min:1','revision'=>'required|integer|min:1']);
  $d=$this->library->mutate($record,$document,(int)$v['version'],function($d)use($record,$v){
   $rev=$d->revisions()->findOrFail($v['revision']);$this->library->validateForSite($record,$d->kind,$rev->document);
   $d->update(['title'=>$rev->title,'draft'=>$rev->document,'version'=>$d->version+1]);$this->library->snapshot($d);
  });return response()->json($this->data($d));
 }
 public function archive(Request $r,Centre $centre,int $site,int $document){
  $record=$this->site($r,$centre,$site);$v=$r->validate(['version'=>'required|integer|min:1']);
  $this->library->mutate($record,$document,(int)$v['version'],fn($d)=>$d->update(['archived_at'=>now(),'published_revision_id'=>null]));
  return response()->noContent();
 }
 public function upload(Request $r,Centre $centre,int $site){
  $record=$this->site($r,$centre,$site);$v=$r->validate(['file'=>'required|file|max:5120|mimetypes:image/png,image/jpeg,image/webp,image/gif']);
  abort_if($record->media()->count()>=200,422,'Site media limit reached');
  $f=$v['file'];$formats=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/gif'=>'gif'];$mime=$f->getMimeType();
  abort_unless(isset($formats[$mime]),422);$size=$f->getSize();
  abort_unless($size>0 && @getimagesize($f->getRealPath())!==false,422,'Invalid image');
  $id=(string)Str::uuid();$path=$f->storeAs('mind2-builder/'.$record->id,$id.'.'.$formats[$mime],'local');
  abort_unless($path,500,'Upload failed');
  try{$media=$record->media()->create(['id'=>$id,'path'=>$path,'mime'=>$mime,'size'=>$size]);}catch(\Throwable $e){Storage::disk('local')->delete($path);throw $e;}
  return response()->json(['id'=>$media->id,'mime'=>$media->mime,'size'=>$media->size],201);
 }
 public function privateMedia(Request $r,Centre $centre,int $site,string $media){
  $record=$this->site($r,$centre,$site);$m=$record->media()->findOrFail($media);
  return Storage::disk('local')->response($m->path,basename($m->path),['Content-Type'=>$m->mime,'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store'],'inline');
 }
 public function publicMedia(string $slug,string $media){
  $site=CentreSite::query()->publiclyVisible()->where('slug',$slug)->firstOrFail();
  $design=$this->library->published($site);$options=app(\App\Services\Mind2\SiteDesignOptions::class)->published($site);
  $allowed=array_values(array_unique(array_filter(array_merge($design['media']??[],[$options['site']['logoMediaId']??null]))));
  abort_unless(in_array($media,$allowed,true),404);
  $m=$site->media()->findOrFail($media);
  return Storage::disk('local')->response($m->path,basename($m->path),['Content-Type'=>$m->mime,'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'no-store'],'inline');
 }
}
