<?php
namespace App\Services;
use App\Models\{Assessment,AssessmentBundle,Centre};
class AssessmentCatalog {
 public function products(int $centre):array {
  $tests=Assessment::where('centre_id',$centre)->with('currentVersion')->orderBy('title')->get()->map(fn($a)=>['id'=>$a->public_id,'configured'=>(bool)$a->commerce_configured,'kind'=>'test','title'=>$a->title,'category'=>$a->category?:'عمومی','description'=>$a->description,'price'=>(int)$a->sale_price,'currency'=>$a->currency,'active'=>(bool)($a->sale_enabled&&$a->status==='published'&&$a->currentVersion?->status==='published'),'version'=>$a->currentVersion?->version_number,'estimated_minutes'=>$a->currentVersion?->estimated_minutes]);
  $bundles=AssessmentBundle::where('centre_id',$centre)->with('items.assessment.currentVersion')->orderBy('title')->get()->map(fn($b)=>['id'=>$b->public_id,'configured'=>true,'kind'=>'bundle','title'=>$b->title,'category'=>$b->category?:'عمومی','description'=>$b->description,'price'=>(int)$b->sale_price,'currency'=>$b->currency,'active'=>$b->sale_enabled&&$b->is_active&&$b->items->isNotEmpty()&&$b->items->every(fn($i)=>$i->assessment?->status==='published'&&$i->assessment?->currentVersion?->status==='published'),'sequential'=>$b->sequential,'items'=>$b->items->map(fn($i)=>['title'=>$i->assessment?->title,'position'=>$i->position])->all()]);
  $categories=collect(app(AssessmentCategories::class)->rows($centre))->keyBy('id');$ids=Assessment::where('centre_id',$centre)->pluck('category_id','public_id')->all()+AssessmentBundle::where('centre_id',$centre)->pluck('category_id','public_id')->all();
  return $tests->concat($bundles)->map(function($p)use($categories,$ids){$c=$categories->get($ids[$p['id']]??0);$p['category_id']=$c['id']??null;$p['category_path']=$c['path']??$p['category'];$p['category_ancestors']=$c['ancestors']??[];$p['category_nodes']=$c?array_values(array_filter($categories->all(),fn($n)=>in_array($n['id'],$c['ancestors']))):[];return $p;})->values()->all();
 }
}
