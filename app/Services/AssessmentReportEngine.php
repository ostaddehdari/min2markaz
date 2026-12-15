<?php
namespace App\Services;
use App\Models\{AssessmentAssignment,Client,ProfileField};
use Illuminate\Validation\ValidationException;

class AssessmentReportEngine
{
    public function build(array $d, array $selections, int $centreId, array $inputValues=[]): array
    {
        if (($d['personality_engine']['studio'] ?? null)==='0.44.8' && ($d['personality_engine']['engine'] ?? null)==='PersonalityExcelEngine437') {
            return app(PersonalityReportStudio448::class)->build($d,$selections,$centreId,$inputValues);
        }
        if (($d['personality_engine']['studio'] ?? null)==='0.44.6' && ($d['personality_engine']['engine'] ?? null)==='PersonalityExcelEngine437') {
            return app(PersonalityReportStudio446::class)->build($d,$selections,$centreId,$inputValues);
        }
        if (($d['personality_engine']['studio'] ?? null)==='0.44.5' && ($d['personality_engine']['engine'] ?? null)==='PersonalityExcelEngine437') {
            return app(PersonalityReportStudio445::class)->build($d,$selections,$centreId,$inputValues);
        }
        $people=[]; $contexts=[]; $provenance=[]; $warnings=[];$dataModel=app(ReportDataModel::class);$data=$dataModel->tables($d);$system=['people'=>[],'test_attempts'=>[],'profile_values'=>[],'answers'=>[]];$testVariables=collect($d['audience']['assessment_selection']??[])->keyBy('assessment_id');
        foreach($selections as $person){
            $client=Client::with('user.profileValues.field')->where('centre_id',$centreId)->findOrFail($person['client_id']);
            $ids=$person['assignments']??[];
            $assignments=AssessmentAssignment::with(['assessment','version','responses.question'])->where('centre_id',$centreId)->where('client_id',$client->id)->where('status','submitted')->whereIn('public_id',$ids)->latest('submitted_at')->latest('id')->get();
            abort_unless($assignments->count()===count($ids),422,'یکی از نتایج انتخاب‌شده متعلق به این مراجع یا مرکز نیست یا نهایی نشده است.');
            $profile=['first_name'=>$client->user->first_name,'last_name'=>$client->user->last_name,'client_code'=>$client->client_code,'gender'=>$client->gender,'date_of_birth'=>$client->date_of_birth?->format('Y-m-d'),'age'=>$client->date_of_birth?->age];
            $slotKey=$person['variable_key']??'person_'.(count($people)+1);
            $slot=collect($d['audience']['person_slots']??[])->firstWhere('key',$slotKey)??[];
            $selectedProfile=array_values(array_unique(array_merge($d['audience']['profile_fields']??[],$slot['profile_fields']??[])));
            $profileFieldValues=[];
            foreach($client->user->profileValues as $v){ if($v->field && $v->field->role==='client' && $v->field->is_active && !in_array($v->field->key,['phone','national_id','mobile','password'],true)){if($v->field->key==='gender'&&empty($profile['gender']))$profile['gender']=$v->value;if(($d['audience']['include_all_profiles']??false)||in_array($v->field->key,$selectedProfile,true)){$profile['profile.'.$v->field->key]=$v->value;$profileFieldValues[$v->field->key]=$v->value;}} }
            $personVariable=$person['variable_key']??'person_'.(count($people)+1);$system['people'][]=['id'=>$client->id,'variable_key'=>$personVariable,'name'=>$client->user->display_name,'first_name'=>$client->user->first_name,'last_name'=>$client->user->last_name,'client_code'=>$client->client_code,'gender'=>$profile['gender'],'date_of_birth'=>$client->date_of_birth?->format('Y-m-d'),'age'=>$client->date_of_birth?->age];
            foreach($profile as $key=>$value)if(str_starts_with($key,'profile.'))$system['profile_values'][]=['person_id'=>$client->id,'person_variable'=>$personVariable,'field_key'=>substr($key,8),'value'=>$value];
            $selectedRanks=[];foreach($assignments as $a){$selectedRanks[$a->assessment_id]=($selectedRanks[$a->assessment_id]??0)+1;$testVariable=$testVariables->get($a->assessment_id)['key']??$a->assessment->code;foreach($a->responses as $response)$system['answers'][]=['person_id'=>$client->id,'person_variable'=>$personVariable,'assignment'=>$a->public_id,'assessment_id'=>$a->assessment_id,'test_variable'=>$testVariable,'attempt'=>$selectedRanks[$a->assessment_id],'test_code'=>$a->assessment->code,'test_title'=>$a->assessment->title,'question_id'=>$response->question_id,'question_number'=>(int)($response->question->settings['number']??$response->question->sort_order+1),'field_key'=>$response->question->settings['key']??'q_'.$response->question_id,'answer'=>$response->answer,'answer_value'=>$response->answer,'score'=>$response->awarded_score,'score_value'=>$response->awarded_score];}
            $all=AssessmentAssignment::with('assessment','version')->where('centre_id',$centreId)->where('client_id',$client->id)->latest('submitted_at')->limit(501)->get();
            if($all->count()>500)throw ValidationException::withMessages(['people'=>'بیش از ۵۰۰ سابقه آزمون برای یک شخص وجود دارد؛ انتخاب دامنه محدودتری لازم است.']);
            $attemptRanks=[];foreach($all as $a){$attemptRanks[$a->assessment_id]=($attemptRanks[$a->assessment_id]??0)+1;$system['test_attempts'][]=['person_id'=>$client->id,'person_variable'=>$personVariable,'id'=>$a->public_id,'assessment_id'=>$a->assessment_id,'test_variable'=>$testVariables->get($a->assessment_id)['key']??$a->assessment->code,'attempt'=>$attemptRanks[$a->assessment_id],'test_code'=>$a->assessment->code,'test_title'=>$a->assessment->title,'status'=>$a->status,'scoring_status'=>$a->score===null?'unscored':'scored','score'=>$a->score===null?null:(float)$a->score,'groups'=>$a->result_payload['groups']??[],'version'=>$a->version->version_number,'completed_at'=>$a->submitted_at?->toIso8601String(),'selected'=>in_array($a->public_id,$ids,true)];}
            $people[]=['id'=>$client->id,'variable_key'=>$personVariable,'label'=>$person['label']??$client->user->display_name,'name'=>$client->user->display_name,'profile'=>$profile,'profile_fields'=>$profileFieldValues];
            $ctx=[];
            foreach($d['sources']??[] as $source){
                $a=$assignments->where('assessment_id',(int)$source['assessment_id'])->values()->get(max(0,(int)($source['attempt']??1)-1));$value=null;
                if($a){
                    if($source['metric']==='score')$value=$a->score;
                    elseif($source['metric']==='group')$value=collect($a->result_payload['groups']??[])->firstWhere('name',$source['group']??'')['score']??null;
                    elseif($source['metric']==='question'){
                        $response=$a->responses->first(fn($r)=>($r->question->settings['key']??'q_'.$r->question->id)===($source['question']??''));
                        $value=($source['question_mode']??'score')==='answer'?($response?->answer[0]??null):$response?->awarded_score;
                    }
                }
                $ctx[$source['key']]=is_numeric($value)?(float)$value:null;
            }
            $contexts[]=$ctx;
            foreach($assignments as $a)$provenance[]=['client_id'=>$client->id,'assignment'=>$a->public_id,'assessment'=>$a->assessment->title,'version'=>$a->version->version_number,'checksum'=>$a->version->content_checksum,'submitted_at'=>$a->submitted_at?->toIso8601String()];
        }
        if(count($system['test_attempts'])>2000||count($system['answers'])>2000)throw ValidationException::withMessages(['people'=>'داده گزارش بیش از ۲۰۰۰ ردیف است؛ تعداد نتایج را کاهش دهید.']);
        $readiness=app(ReportReadiness::class)->build($d,$people,$selections,$system['test_attempts']);
        $inputs=$dataModel->inputs($d,$inputValues,$people,$centreId);$inputs['report_ready']=$readiness['ready'];
        // Only the selected profile fields of each individual are exposed to scripts.
        $inputs['person_profiles']=collect($people)->mapWithKeys(fn($person)=>[$person['variable_key']=>$person['profile_fields']??[]])->all();
        try{$data=$dataModel->relations($d,array_merge($data,$system));$execution=app(ReportScript::class)->run(app(ReportScriptBundle::class)->code($d),$data,$inputs);}
        catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['script'=>app(ReportScriptBundle::class)->describe($d,$e->getMessage())]);}
        $variables=$execution['variables'];$persons=collect($people)->mapWithKeys(fn($person)=>[$person['variable_key']=>$person])->all();$bindings=['vars'=>$variables,'inputs'=>$inputs,'report'=>$readiness,'people'=>$people,'persons'=>$persons]+$variables;
        $globals=[];$flatten=function($values,$prefix)use(&$flatten,&$globals){foreach($values as $key=>$v){$name=$prefix.'.'.$key;if(is_array($v))$flatten($v,$name);elseif(is_numeric($v)||is_bool($v))$globals[$name]=(float)$v;}};$flatten($variables,'vars');$flatten($inputs,'inputs');
        $blocks=[];$tables=[];$previous=$globals;

        foreach($d['blocks'] as $block){
            $b=$block;if(in_array($b['type'],['profile','person_card'],true))$b['fields']??=['first_name','last_name'];
            if(filled($b['visibility']??'')){try{$visible=app(ReportScript::class)->expression($b['visibility'],['vars'=>$variables,'report'=>$readiness,'values'=>$inputs]);}catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['script'=>'شرط نمایش «'.($b['title']??'').'»: '.$e->getMessage()]);}if(!$visible)continue;}
            foreach(['title','text','unit','subtitle'] as $property)if(isset($b[$property]))$b[$property]=$dataModel->bind($b[$property],$bindings);
            if(in_array($b['type'],['dataset','matrix','details'],true)||($b['type']==='chart'&&!empty($b['dataset']))){
                $path=$b['dataset']??'';$rows=array_key_exists($path,$execution['tables'])?$execution['tables'][$path]:$dataModel->path($bindings,$path);if(!is_array($rows)||!array_is_list($rows))throw ValidationException::withMessages(['definition'=>'منبع جدول «'.($b['title']??'').'» موجود نیست یا آرایه ردیف‌ها نیست: '.$path]);
                foreach($rows as $r)if(!is_array($r))throw ValidationException::withMessages(['definition'=>'منبع بلوک باید جدول آبجکت‌ها باشد.']);
                $columns=$b['data_columns']??[];if(!$columns&&$rows&&count($rows[0])>40)throw ValidationException::withMessages(['definition'=>'برای جدول‌های عریض، حداکثر ۴۰ ستون نمایش را انتخاب کنید.']);if(!$columns&&$rows)$columns=array_map(fn($key)=>['key'=>(string)$key,'title'=>(string)$key],array_keys($rows[0]));
                $b['data_columns']=$columns;$b['data_rows']=$rows;if($b['type']==='matrix'){try{$matrix=app(ReportMatrix::class)->build($b,$rows);$b['data_columns']=$matrix['columns'];$b['data_rows']=$matrix['rows'];}catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['definition'=>$e->getMessage()]);}}
                if($b['type']==='chart'){$valueKeys=$b['value_keys']??[];if(!$valueKeys)$valueKeys=array_column(array_filter($columns,fn($c)=>$c['key']!==($b['label_key']??'')&&collect($rows)->contains(fn($r)=>is_numeric($r[$c['key']]??null))),'key');if(count($valueKeys)>12)throw ValidationException::withMessages(['definition'=>'حداکثر ۱۲ سری عددی برای نمودار انتخاب کنید.']);$chartRows=[];foreach($rows as $i=>$r){$cells=[];foreach($valueKeys as $key)$cells[$key]=is_numeric($r[$key]??null)?(float)$r[$key]:null;$chartRows[]=['key'=>(string)$i,'label'=>(string)($r[$b['label_key']??'']??($i+1)),'cells'=>$cells];}$b['chart_data']=['columns'=>array_map(fn($k)=>['key'=>$k,'title'=>collect($columns)->firstWhere('key',$k)['title']??$k],$valueKeys),'rows'=>$chartRows];}
            }

            if($b['type']==='table'){
                $rows=[];$seenRows=[];
                foreach($b['rows'] as $row){$cells=[];
                    foreach($b['columns'] as $column){
                        $ctx=$previous;
                        try {
                            if($column['kind']==='person'){
                                $index=(int)$column['person']; if(!isset($contexts[$index]))throw new \InvalidArgumentException('شخص این ستون انتخاب نشده است.');
                                $value=app(ReportFormula::class)->evaluate($row['formula'],$contexts[$index]+$previous);
                                $ctx=$contexts[$index]+$previous+['value'=>$value];
                                if(trim($column['formula']??'')!=='')$value=app(ReportFormula::class)->evaluate($column['formula'],$ctx);
                            } else $value=app(ReportFormula::class)->evaluate($column['formula'],array_merge($previous,$cells));
                            $cells[$column['key']]=round($value,(int)($b['precision']??2));
                        }catch(\InvalidArgumentException $e){$cells[$column['key']]=null;$warnings[]=$b['title'].' / '.$row['label'].' / '.$column['title'].': '.$e->getMessage();}
                    }
                    $colors=[];foreach($b['format_rules']??[] as $rule){$v=$cells[$rule['column']]??null;if($v!==null){$ok=match($rule['op']){'gt'=>$v>$rule['value'],'gte'=>$v>=$rule['value'],'lt'=>$v<$rule['value'],'lte'=>$v<=$rule['value'],'eq'=>$v==$rule['value']};if($ok)$colors[$rule['column']]=$rule['color'];}}
                    $rows[]=['key'=>$row['key'],'label'=>$row['label'],'cells'=>$cells,'colors'=>$colors];
                    foreach($cells as $key=>$value){$previous[$row['key'].'.'.$key]=$value;$previous[$b['id'].'.'.$row['key'].'.'.$key]=$value;}
                }
                $b['computed_rows']=$rows;$tables[$b['id']]=$b;
            } elseif($b['type']==='chart'&&empty($b['dataset'])){
                $table=$tables[$b['table_id']??'']??null;
                $b['chart_data']=$table?['columns'=>$table['columns'],'rows'=>$table['computed_rows']]:['columns'=>[],'rows'=>[]];
                if(!$table)$warnings[]='جدول منبع نمودار «'.$b['title'].'» باید پیش از نمودار قرار گیرد.';
            } elseif(in_array($b['type'],['metric','card','progress'],true)){
                try{$b['value']=!empty($b['value_path'])?$dataModel->path($bindings,$b['value_path']):app(ReportFormula::class)->evaluate((string)($b['formula']??'0'),$previous);}catch(\InvalidArgumentException $e){$b['value']=null;$warnings[]=$e->getMessage();}
            }
            if(in_array($b['type'],['card','progress'],true)){$b['comparison']=!empty($b['comparison_path'])?$dataModel->path($bindings,$b['comparison_path']):null;$b['target_value']=!empty($b['target_path'])?$dataModel->path($bindings,$b['target_path']):($b['target']??100);if($b['type']==='progress'){$b['percent']=is_numeric($b['value'])&&is_numeric($b['target_value'])&&$b['target_value']>0?max(0,min(100,100*$b['value']/$b['target_value'])):null;}}
            if($b['type']==='chart'){if(count($b['chart_data']['rows']??[])>(($b['chart_type']??'bar')==='histogram'?2000:100))throw ValidationException::withMessages(['definition'=>'نمودار را به حداکثر ۱۰۰ ردیف محدود کنید؛ هیستوگرام تا ۲۰۰۰ مقدار می‌پذیرد.']);if(in_array($b['chart_type']??'',['donut','pie','funnel','treemap'],true)&&count($b['chart_data']['rows']??[])>20)throw ValidationException::withMessages(['definition'=>'این نمودار حداکثر ۲۰ گروه دارد؛ ابتدا داده را گروه‌بندی کنید.']);if(!in_array($b['chart_type']??'bar',['bar','line','radar'],true))$b['chart_svg']='data:image/svg+xml;base64,'.base64_encode(app(ReportChartSvg::class)->create($b));}
            $blocks[]=$b;
        }
        $report=['schema'=>2,'readiness'=>$readiness,'variables'=>$variables,'execution'=>['trace'=>$execution['trace'],'steps'=>$execution['steps'],'duration_ms'=>$execution['duration_ms']],'model'=>['script_checksum'=>hash('sha256',app(ReportScriptBundle::class)->code($d)),'table_checksums'=>array_map(fn($rows)=>hash('sha256',json_encode($rows)),$dataModel->tables($d))],'title'=>$d['title'],'page'=>$d['page'],'layout_rows'=>$d['layout_rows']??[],'people'=>$people,'blocks'=>$blocks,'sources'=>$provenance,'warnings'=>array_values(array_unique($warnings)),'profile_labels'=>ProfileField::where('role','client')->where('is_active',true)->get()->mapWithKeys(fn($f)=>['profile.'.$f->key=>$f->label])->all(),'generated_at'=>now()->toIso8601String()];if(strlen(json_encode($report,JSON_UNESCAPED_UNICODE))>8000000)throw ValidationException::withMessages(['definition'=>'حجم خروجی بیش از ۸ مگابایت است؛ منابع و بلوک‌های تکراری را محدود کنید.']);return $report;
    }
}
