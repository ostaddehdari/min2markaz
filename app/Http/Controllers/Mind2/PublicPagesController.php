<?php
namespace App\Http\Controllers\Mind2;
use App\Http\Controllers\Controller;
use App\Models\CentreSite;
use App\Services\Mind2\PublicCatalogue;
use Illuminate\Http\Request;
class PublicPagesController extends Controller {
 public function site(string $slug):CentreSite{return CentreSite::publiclyVisible()->with('centre')->where('slug',$slug)->firstOrFail();}
 public function page(string $slug){return response()->view('mind2.site',['site'=>$this->site($slug)])->header('Cache-Control','no-store');}
 public function topicPage(string $slug,int $topic,PublicCatalogue $c){$site=$this->site($slug);$c->topic($site,$topic);return response()->view('mind2.site',compact('site'))->header('Cache-Control','no-store');}
 public function counselorPage(string $slug,int $counselor,PublicCatalogue $c){$site=$this->site($slug);$c->counselorQuery($site)->findOrFail($counselor);return response()->view('mind2.site',compact('site'))->header('Cache-Control','no-store');}
 public function counselors(Request $r,string $slug,PublicCatalogue $c){
  $s=$this->site($slug);$d=$r->validate(['topic'=>'nullable|integer|min:1','q'=>'nullable|string|max:100','mode'=>'nullable|in:phone,online,in_person','page'=>'nullable|integer|min:1|max:1000','branch'=>'nullable|integer|min:1']);
  if(!empty($d['topic']))$c->topic($s,(int)$d['topic']);
  if(!empty($d['branch']))\App\Models\CentreBranch::where('centre_id',$s->centre_id)->where('is_active',true)->findOrFail($d['branch']);
  $p=$c->counselorRows($s,$d['topic']??null,$d['q']??null,$d['mode']??null,$d['branch']??null)->paginate(12);
  return response()->json(['data'=>$p->getCollection()->map(fn($u)=>$c->profile($s,$u))->values(),'page'=>$p->currentPage(),'lastPage'=>$p->lastPage()])->header('Cache-Control','no-store');
 }
 public function counselor(string $slug,int $counselor,PublicCatalogue $c){$s=$this->site($slug);return response()->json($c->profile($s,$c->counselorQuery($s)->with('staffProfile')->findOrFail($counselor),true))->header('Cache-Control','no-store');}
}
