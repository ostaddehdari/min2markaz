<?php
namespace App\Services;
use App\Models\AssessmentCategory;
use Illuminate\Support\Facades\DB;
class AssessmentCategories {
 public function rows(int $centre):array {
  $all=AssessmentCategory::where('centre_id',$centre)->orderBy('name')->get()->keyBy('id');$out=[];
  $walk=function($parent,$path,$ids,$depth)use(&$walk,&$out,$all){foreach($all as $n)if((int)$n->parent_id===(int)$parent){$p=[...$path,$n->name];$a=[...$ids,$n->id];$out[]=['id'=>$n->id,'name'=>$n->name,'parent_id'=>$n->parent_id,'path'=>implode(' / ',$p),'ancestors'=>$a,'depth'=>$depth];$walk($n->id,$p,$a,$depth+1);}};
  $walk(null,[],[],0);return $out;
 }
 public function ensure(int $centre,?string $path):?int {
  if(!trim((string)$path))return null;$parent=null;
  foreach(explode(' / ',$path) as $name){$name=trim($name);if($name==='')continue;$key=$parent?:0;
   DB::table('assessment_categories')->insertOrIgnore(['centre_id'=>$centre,'parent_key'=>$key,'parent_id'=>$parent,'name'=>$name,'created_at'=>now(),'updated_at'=>now()]);
   $parent=AssessmentCategory::where('centre_id',$centre)->where('parent_key',$key)->where('name',$name)->value('id');
  }return $parent;
 }
 public function assign($model):void {
  if($model->isDirty('category')||!$model->category_id)$model->category_id=$this->ensure((int)$model->centre_id,$model->category);
 }
 public function refreshPaths(int $centre):void {
  foreach($this->rows($centre) as $row)foreach(['assessments','assessment_bundles'] as $table)DB::table($table)->where('centre_id',$centre)->where('category_id',$row['id'])->update(['category'=>$row['path']]);
 }
 public function descendants(int $centre,int $id):array {return array_column(array_filter($this->rows($centre),fn($r)=>in_array($id,$r['ancestors'])),'id');}
}
