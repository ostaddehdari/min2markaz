<?php
/** Run: php tests/report-studio/verify-personality-0446.php ; no DB connection needed. */
if (!function_exists('mb_strlen')) {function mb_strlen(string $s): int {return strlen($s);}}
require_once dirname(__DIR__,2).'/app/Services/ReportScript.php';
$base=dirname(__DIR__,2);
$source=json_decode(file_get_contents($base.'/resources/personality/man_mardom_two_reference_tables.json'),true,512,JSON_THROW_ON_ERROR);
$tables=['mm_traits_75'=>$source['tables']['personality_traits_75'],'mm_temperament_codes'=>$source['tables']['temperament_codes']];
$script=file_get_contents($base.'/resources/personality/personality_main_0446.script');
$errors=[];
foreach (['12','21','24','42','43','34','13','31'] as $type) {
    $input=['self_answers'=>array_fill(0,75,3),'people_answers'=>array_fill(0,75,3),
        'main_type'=>(int)$type[0],'secondary_type'=>(int)$type[1],
        'main_percent'=>70,'secondary_percent'=>30];
    $result=(new App\Services\ReportScript)->run($script,$tables,$input)['variables'];
    if (count($result['traits']??[])!==75 || count($result['composites']??[])!==12 ||
        abs((float)($result['self_score']??0)-10)>0.0001 || abs((float)($result['people_score']??0)-10)>0.0001 ||
        !array_key_exists('aql_score',$result) || $result['aql_score']!==null) $errors[]="wrong outputs for type $type";
}
$input=['self_answers'=>array_fill(0,75,3),'people_answers'=>array_fill(0,75,3),
    'main_type'=>1,'secondary_type'=>2,'main_percent'=>70,'secondary_percent'=>30];
$input['self_answers'][0]=null;
$r=(new App\Services\ReportScript)->run($script,$tables,$input)['variables'];
if (!array_key_exists('self_score',$r) || $r['self_score']!==null) $errors[]='missing answers must not produce score';
$input['self_answers']=array_fill(0,75,3);
$input['self_answers'][1]=5;
$before=(new App\Services\ReportScript)->run($script,$tables,$input)['variables']['traits'][0]['self'];
$edited=$tables;
$edited['mm_traits_75'][0]['error_check_question_ids']=[2];
$after=(new App\Services\ReportScript)->run($script,$edited,$input)['variables']['traits'][0]['self'];
if ($before===$after) $errors[]='editable validation question IDs did not change the calculation';
if ($errors){fwrite(STDERR,implode("\n",$errors)."\n");exit(1);}
echo "PASS: 8 type combinations / 75 traits / 12 composite slots / missing data / live edit of validation array\n";
