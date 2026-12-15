<?php
namespace App\Services;
use App\Models\{AssessmentAssignment,Client};

/** Exploratory comparison only. The Excel mapping is not a validated psychometric scoring key. */
class PersonalityAnalysis043 {
 public function forClient(Client $client):array {
  $wanted=['GF-PERSONALITY-SELF','GF-PERSONALITY-OTHERS'];$results=[];
  foreach($wanted as $code){
   $a=AssessmentAssignment::query()->with(['assessment','responses.question.options'])->where('client_id',$client->id)->where('status','submitted')->whereHas('assessment',fn($q)=>$q->where('code',$code))->orderByDesc('submitted_at')->first();
   $groups=[];
   if($a)foreach($a->responses as $response){$key=trim((string)($response->question?->settings['score_group']??''));if(!$key)continue;
    $groups[$key]['total']=($groups[$key]['total']??0)+(float)$response->awarded_score;
    $groups[$key]['count']=($groups[$key]['count']??0)+1;
   }
   $results[$code]=['assignment_id'=>$a?->public_id,'complete'=>(bool)$a,'groups'=>$groups];
  }
  $traits=json_decode(file_get_contents(resource_path('personality/traits.json')),true)?:[];$rows=[];
  $meta=(array)($client->user?->metadata ?? []);
  $type=(string)($meta['field_personality-type']??'');$percent=$meta['field_type_darsad']??null;
  $profile=['personality_type'=>preg_match('/^(12|21|24|42|43|34|13|31)$/',$type)?$type:null,
    'type_first'=>strlen($type)===2?(int)$type[0]:null,'type_second'=>strlen($type)===2?(int)$type[1]:null,
    'percent'=>is_numeric($percent)?(float)$percent:null];
  $formulaLibrary=json_decode(file_get_contents(resource_path('personality/excel_dimension_formulas.json')),true)?:[];
  $values=json_decode(file_get_contents(resource_path('personality/excel_values.json')),true)?:[];
  foreach($traits as $trait){$name=$trait['title'];$s=$results[$wanted[0]]['groups'][$name]??null;$o=$results[$wanted[1]]['groups'][$name]??null;
   $self=$s?round($s['total']/$s['count'],2):null;$others=$o?round($o['total']/$o['count'],2):null;
   $rows[]=['id'=>$trait['id'],'title'=>$name,'self'=>$self,'others'=>$others,'gap'=>($self!==null&&$others!==null)?round($self-$others,2):null,'mapped'=>(bool)($s&&$o)];
  }
  return ['client_id'=>$client->id,'source'=>'actual_assessment_responses','traits'=>$rows,'mapped_count'=>count(array_filter($rows,fn($r)=>$r['mapped'])),'total_traits'=>count($rows),'profile'=>$profile,'excel_value_table'=>$values,'formula_count'=>count($formulaLibrary),'assessments'=>$results,'interpretation'=>'مقادیر جدول ارزش اکسل مربوط به نمونه ذخیره‌شده در فایل هستند، نه هنجارهای جمعیت. تا زمان اتصال شناسه تک‌تک سؤال‌های دو آزمون به مختصات Sheet1، بازتولید قطعی نمره‌های عقل و ۷۵ صفت ممکن نیست؛ نتیجه نامعتبر تولید نمی‌شود.'];
 }
}
