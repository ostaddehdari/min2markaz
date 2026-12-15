<?php
/** php tests/report-studio/verify-personality-0447.php — no database needed. */
if (!function_exists('mb_strlen')) { function mb_strlen(string $s): int {return strlen($s);} }
require_once dirname(__DIR__,2).'/app/Services/ReportScript.php';
$root=dirname(__DIR__,2);
$data=json_decode(file_get_contents($root.'/resources/personality/man_mardom_two_reference_tables.json'),true,512,JSON_THROW_ON_ERROR);
$old=json_decode(file_get_contents($root.'/resources/personality/man_mardom_external_tables.json'),true,512,JSON_THROW_ON_ERROR);
$rows=$data['tables']['personality_traits_75'];
$weights=array_column($old['tables']['question_weights'],'weight','analysis_slot_id');
if(count($rows)!==75 || array_sum(array_column($rows,'weight'))!==475)throw new RuntimeException('Wrong trait count / total weight.');
foreach($rows as $row)if($row['weight']!==$weights[$row['trait_number']])throw new RuntimeException('Coefficient mismatch at '.$row['trait_number']);
$tables=['mm_traits_75'=>$rows,'mm_temperament_codes'=>$data['tables']['temperament_codes']];
$code=file_get_contents($root.'/resources/personality/personality_main_0447.script');
$inputs=['self_answers'=>array_fill(0,75,3),'people_answers'=>array_fill(0,75,3),'main_type'=>1,'secondary_type'=>2,'main_percent'=>70,'secondary_percent'=>30];
foreach(['12','21','24','42','43','34','13','31'] as $type){
  $inputs['main_type']=(int)$type[0];$inputs['secondary_type']=(int)$type[1];
  $v=(new App\Services\ReportScript())->run($code,$tables,$inputs)['variables'];
  if(abs($v['total_weight']-475)>0.000001 || abs($v['self_score']-10)>0.000001 || abs($v['people_score']-10)>0.000001 || count($v['traits'])!==75 || count($v['composites'])!==12 || abs($v['traits'][0]['weight']-6)>0.000001)throw new RuntimeException('Failed baseline for '.$type);
}
$inputs['self_answers'][0]=5;
$before=(new App\Services\ReportScript())->run($code,$tables,$inputs)['variables'];
$modified=$tables;$modified['mm_traits_75'][0]['weight']=16;
$after=(new App\Services\ReportScript())->run($code,$modified,$inputs)['variables'];
if(abs($after['total_weight']-485)>0.000001)throw new RuntimeException('Total coefficient did not update.');
if(abs(($after['self_score']-$before['self_score'])-(10*(5-1)/95))>0.011)throw new RuntimeException('Self-score did not respond correctly to editing coefficient.');
if(abs(($after['people_score']-$before['people_score'])-(10*(3-1)/95))>0.011)throw new RuntimeException('People-score must follow the same weight and dynamic baseline.');
$inputs['self_answers'][0]=null;
$incomplete=(new App\Services\ReportScript())->run($code,$tables,$inputs)['variables'];
if($incomplete['self_score']!==null)throw new RuntimeException('Incomplete answer must not give a score.');
echo "PASS: 75 coefficient values (sum=475), 8 types, live weighted edit, null answers\n";
