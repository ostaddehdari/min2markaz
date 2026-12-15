<?php
namespace App\Services;

class ReportReadiness
{
    public function build(array $d,array $people,array $selected,array $attempts): array
    {
        $r=$d['requirements']??[];$checks=[];$titles=\App\Models\Assessment::whereIn('id',$r['assessments']??[])->pluck('title','id')->all();
        foreach($people as $i=>$person){
            foreach($r['assessments']??[] as $id){$all=array_values(array_filter($attempts,fn($a)=>(int)$a['person_id']===(int)$person['id']&&(int)$a['assessment_id']===(int)$id));$chosen=array_values(array_filter($all,fn($a)=>$a['selected']));$a=$chosen[0]??$all[0]??null;$status=!$a?'missing':($a['status']!=='submitted'?'in_progress':($a['score']===null?'unscored':(!$chosen?'not_selected':'ready')));
                if($a&&in_array($a['status'],['expired','revoked','cancelled'],true))$status='invalid';
                $checks[]=['person'=>$i,'person_label'=>$person['label'],'kind'=>'assessment','key'=>(string)$id,'label'=>$a['test_title']??$titles[$id]??('آزمون '.$id),'ready'=>$status==='ready','status'=>$status];}
            foreach($r['profiles']??[] as $key){$value=$person['profile']['profile.'.$key]??null;$ready=$value!==null&&$value!=='';$checks[]=['person'=>$i,'person_label'=>$person['label'],'kind'=>'profile','key'=>$key,'label'=>$key,'ready'=>$ready,'status'=>$ready?'ready':'missing'];}
        }
        $min=max(!empty($r['assessments'])||!empty($r['profiles'])?1:0,(int)($r['min_people']??0));if(count($people)<$min)$checks[]=['person'=>null,'person_label'=>'گزارش','kind'=>'people','key'=>'people','label'=>'حداقل '.$min.' نفر','ready'=>false,'status'=>'missing'];
        $passed=count(array_filter($checks,fn($c)=>$c['ready']));return ['ready'=>$passed===count($checks),'passed'=>$passed,'total'=>count($checks),'checks'=>$checks,'block_persist'=>(bool)($r['block_persist']??false)];
    }
}
