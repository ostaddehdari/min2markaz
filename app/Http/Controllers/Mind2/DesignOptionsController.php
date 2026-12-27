<?php
namespace App\Http\Controllers\Mind2;
use App\Http\Controllers\Controller;
use App\Models\{Centre,CentreSite,ServiceCategory};
use App\Services\Mind2\{CentreSiteAccess,SiteDesignOptions,PublicCatalogue};
use Illuminate\Http\Request;

class DesignOptionsController extends Controller{
 private function site(Request $r,Centre $centre,int $site,CentreSiteAccess $a):CentreSite{abort_unless($a->manage($r->user(),$centre),403);return $centre->sites()->findOrFail($site);}
 public function show(Request $r,Centre $centre,int $site,CentreSiteAccess $a,SiteDesignOptions $design){return response()->json($design->get($this->site($r,$centre,$site,$a)))->header('Cache-Control','private,no-store');}
 public function update(Request $r,Centre $centre,int $site,CentreSiteAccess $a,SiteDesignOptions $design){$s=$this->site($r,$centre,$site,$a);$d=$r->validate(['version'=>'required|integer|min:0','options'=>'required|array']);return response()->json($design->save($s,(int)$d['version'],$d['options']))->header('Cache-Control','private,no-store');}
 public function menuCatalog(Request $r,Centre $centre,int $site,CentreSiteAccess $a,PublicCatalogue $catalog){
  $s=$this->site($r,$centre,$site,$a);
  $pages=$s->documents()->where('kind','page')->whereNull('archived_at')->whereNotNull('published_revision_id')->orderBy('title')->get(['title','slug'])->map(fn($d)=>['label'=>$d->title,'url'=>$d->slug==='home'?'/':($d->slug==='about'?'/about':'/p/'.$d->slug)])->values();
  $counselors=$catalog->counselorQuery($s)->with('staffProfile')->orderBy('users.id')->limit(200)->get()->map(fn($u)=>['id'=>(int)$u->id,'label'=>$u->display_name?:$u->name,'url'=>'/counselors/'.$u->id])->values();
  $categories=ServiceCategory::query()->where('centre_id',$s->centre_id)->where('is_general',false)->with(['topics'=>fn($q)=>$q->where('is_active',true)->orderBy('name')->select(['id','category_id','name'])])->orderBy('name')->limit(100)->get()->map(function($c){
   $first=$c->topics->first();return ['id'=>(int)$c->id,'label'=>$c->name,'url'=>$first?'/services/'.$first->id:'/services','topics'=>$c->topics->map(fn($t)=>['id'=>(int)$t->id,'label'=>$t->name,'url'=>'/services/'.$t->id])->values()];
  })->values();
  return response()->json(['pages'=>$pages,'counselors'=>$counselors,'categories'=>$categories])->header('Cache-Control','private,no-store');
 }
}
