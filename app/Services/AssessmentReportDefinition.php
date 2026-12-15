<?php
namespace App\Services;
use Illuminate\Validation\ValidationException;
class AssessmentReportDefinition {
 public function validate(array $d): void {
    app(ReportDataModel::class)->validate($d);
    if(($d['audience']['min_people']??0)>($d['audience']['max_people']??50))throw ValidationException::withMessages(['definition'=>'حداقل تعداد افراد نمی‌تواند از حداکثر بیشتر باشد.']);
    $sources=array_fill_keys(array_column($d['sources']??[],'key'),1);foreach($d['inputs']??[] as $i)$sources['inputs.'.$i['key']]=1;$previous=[];$tables=[];
    foreach($d['blocks'] as $b){
        if($b['type']==='table'){
            foreach($b['rows'] as $row){$cells=[];$this->formula($row['formula'],$sources+$previous,$b['title'].' / '.$row['label']);
                foreach($b['columns'] as $c){if($c['kind']==='person'){if(filled($c['formula']??''))$this->formula($c['formula'],$sources+$previous+['value'=>1],$c['title']);}
                    else $this->formula($c['formula'],$previous+$cells,$c['title']);$cells[$c['key']]=1;}
                foreach($cells as $key=>$v){$previous[$row['key'].'.'.$key]=1;$previous[$b['id'].'.'.$row['key'].'.'.$key]=1;}
            }$tables[$b['id']]=true;
        }
        if($b['type']==='chart'&&empty($b['dataset'])&&!isset($tables[$b['table_id']??'']))throw ValidationException::withMessages(['definition'=>'نمودار باید بعد از جدول منبع قرار گیرد.']);
        if(in_array($b['type'],['metric','card','progress'],true)&&empty($b['value_path']))$this->formula($b['formula']??'0',$previous+$sources,(string)($b['title']??''));
    }
 }
 private function formula(string $formula,array $values,string $label): void {
    foreach(app(ReportFormula::class)->references($formula) as $ref){if(str_starts_with($ref,'vars.'))$values[$ref]=1;elseif(!array_key_exists($ref,$values))throw ValidationException::withMessages(['definition'=>'متغیر ناشناخته در «'.$label.'»: '.$ref]);}
    try{app(ReportFormula::class)->evaluate($formula,$values);}catch(\InvalidArgumentException $e){if(!str_contains($e->getMessage(),'تقسیم بر صفر'))throw ValidationException::withMessages(['definition'=>'فرمول «'.$label.'»: '.$e->getMessage()]);}
 }
}
