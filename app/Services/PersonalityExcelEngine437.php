<?php
namespace App\Services;

use App\Models\{AssessmentAssignment, Client};

/** Excel-derived calculations. The two renderers share exactly one calculation result. */
class PersonalityExcelEngine437
{
    public function config(): array
    {
        return json_decode(file_get_contents(resource_path('personality/man_mardom_external_tables.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    private function answerValue($answer, $question): ?float
    {
        if (is_array($answer)) {
            foreach (['value','score','answer','selected','values'] as $key) {
                if (array_key_exists($key,$answer)) return $this->answerValue($answer[$key],$question);
            }
            if (count($answer)===1) return $this->answerValue(reset($answer),$question);
            return null;
        }
        if (is_scalar($answer)) {
            $option=$question->options->first(fn($o)=>(string)$o->value===(string)$answer || (string)$o->id===(string)$answer);
            if ($option && is_numeric($option->score)) return (float)$option->score;
            if (is_numeric($answer)) return (float)$answer;
        }
        return null;
    }

    private function answers(int $centre,int $client,string $code): array
    {
        $assignment=AssessmentAssignment::where('centre_id',$centre)->where('client_id',$client)->where('status','submitted')
            ->whereHas('assessment',fn($q)=>$q->where('code',$code))->latest('submitted_at')->first();
        if (!$assignment) return [];
        return app(PersonalityAnswerResolver::class)->extract($assignment)['answers'];
    }

    private function display(float $raw, array $formulas=[]): float {
        return round($this->formula('display',['raw'=>$raw],$formulas),2);
    }

    private function formula(string $name,array $context,array $formulas): float {
        $defaults=PersonalityReportStudio445::formulas();
        return app(ReportFormula::class)->evaluate($formulas[$name]??$defaults[$name],$context);
    }

    public function calculate(array $self, array $people, int $typeCode, float $percent, ?array $configuration=null, array $formulas=[]): array
    {
        $data=$configuration??$this->config(); $tables=$data['tables'];
        $type=(string)$typeCode;
        if (!preg_match('/^(12|21|24|42|43|34|13|31)$/',$type) || $percent<0 || $percent>100) {
            throw new \InvalidArgumentException('Invalid personality profile type or percentage');
        }
        $main=(int)$type[0]; $secondary=(int)$type[1];
        $weights=array_column($tables['question_weights'],'weight','analysis_slot_id');
        $slots=['self'=>[],'people'=>[]]; $audit=['self'=>[],'people'=>[]];
        foreach ($tables['question_transform_map'] as $mapping) {
            $id=(int)$mapping['analysis_slot_id']; $question=(int)$mapping['source_question_id'];
            foreach (['self'=>$self,'people'=>$people] as $label=>$answers) {
                if (!isset($answers[$question]) || !is_numeric($answers[$question]) || $answers[$question]<1 || $answers[$question]>5) continue;
                $raw=(float)$answers[$question];
                $corrected=$mapping['transform']==='reverse_6_minus_answer' ? $this->formula('reverse',['raw_answer'=>$raw],$formulas) : $raw;
                $slots[$label][$id]=$corrected;
                $audit[$label][$id]=['question'=>$question,'raw'=>$raw,'corrected'=>$corrected,'weight'=>(float)($weights[$id]??0)];
            }
        }
        $scoreConfig=$tables['score_config']; $totalWeight=(float)$scoreConfig['overall_weight_sum'];
        $divisor=(float)$scoreConfig['legacy_divisor_constant'];
        $global=[];
        foreach ($slots as $label=>$slotValues) {
            $weighted=0; $missing=[];
            foreach ($weights as $id=>$weight) {
                if (!array_key_exists($id,$slotValues)) $missing[]=(int)$id;
                else $weighted+=$this->formula('weighted',['corrected'=>$slotValues[$id],'weight'=>(float)$weight],$formulas);
            }
            $global[$label]=count($missing)===0 && $divisor>0 ? round($this->formula('overall',['weighted_sum'=>$weighted,'total_weight'=>$totalWeight,'divisor'=>$divisor],$formulas),2) : null;
            $global[$label.'_weighted_sum']=count($missing)===0 ? round($weighted,5):null;
            $global[$label.'_missing_slots']=$missing;
        }
        $valueIndex=[];
        foreach ($tables['trait_type_values'] as $value) {
            $valueIndex[(int)$value['internal_trait_index']][(int)$value['normalized_type_code']]=(float)$value['raw_score'];
        }
        $crosswalk=[];foreach($tables['trait_crosswalk'] as $c) $crosswalk[(int)$c['internal_trait_index']]=$c;
        $catalog=[];foreach($tables['report_traits_raw'] as $r) $catalog[(int)$r['report_trait_code']]=$r['title'];
        $traits=[]; $byIndex=[];
        foreach ($tables['trait_validation_map'] as $relation) {
            $id=(int)$relation['target_internal_trait_index']; $v=$valueIndex[$id]??[];
            $expected=isset($v[$main],$v[$secondary]) ? $this->formula('expected',['main_value'=>$v[$main],'secondary_value'=>$v[$secondary],'main_percent'=>$percent,'secondary_percent'=>100-$percent],$formulas) : null;
            $sources=array_map('intval',$relation['source_analysis_slot_ids']);
            $cross=$crosswalk[$id]??[];
            $reportCode=$cross['report_trait_code']??null;
            $t=['index'=>$id,'code'=>$reportCode,'title'=>$relation['target_trait_title'],
                'mapping_status'=>$cross['mapping_status']??'unknown',
                'display_title'=>$reportCode!==null?($catalog[$reportCode]??$relation['target_trait_title']):$relation['target_trait_title'],
                'expected_raw'=>$expected,'expected_score'=>$expected===null?null:$this->display($expected,$formulas),
                'source_slots'=>$sources,'source_count'=>count($sources)];
            foreach (['self','people'] as $label) {
                $values=[]; $missing=[];
                foreach ($sources as $source) {
                    if (!array_key_exists($source,$slots[$label])) $missing[]=$source;
                    else $values[]=$slots[$label][$source];
                }
                $t[$label.'_missing_slots']=$missing;
                $t[$label.'_raw']=count($sources)>0 && count($missing)===0 ? array_sum($values)/count($values) : null;
                $t[$label.'_direct_raw']=$slots[$label][$id]??null;
            }
            $s=$t['self_raw'];$p=$t['people_raw'];
            $mirror=$s!==null && $p!==null ? $this->formula('mirror',['self_validation'=>$s,'people_validation'=>$p],$formulas) : null;
            $t['mirror_raw']=$mirror;
            $t['test_score']=$mirror===null?null:$this->display($mirror,$formulas);
            $t['difference']=$mirror!==null && $expected!==null ? round($this->formula('difference',['mirror_score'=>$t['test_score'],'expected_score'=>$t['expected_score']],$formulas),2):null;
            $t['difference_abs']=$t['difference']===null?null:$this->formula('difference_abs',['difference'=>$t['difference']],$formulas);
            $t['delta_raw']=$mirror!==null && $expected!==null ? $mirror-$expected:null;
            $t['final_score']=$mirror!==null && $expected!==null ? round($this->formula('final',['mirror_raw'=>$mirror,'expected_raw'=>$expected],$formulas),2):null;
            $t['important']=$t['difference_abs']!==null && $t['difference_abs'] >= (float)$scoreConfig['important_difference']['threshold_from_Sheet3'];
            $t['innate']=$expected===null?'unknown':($expected>4?'strong':($expected<1.9?'weak':'neutral'));
            $d=$t['difference'];
            $t['direction']=$d===null?'unknown':($d>0?'above':($d<0?'below':'equal'));
            $abs=$d===null?null:abs($d);
            $t['change_level']=$abs===null?'unknown':($abs>40?'high':($abs>20?'medium':($abs>0?'low':'none')));
            $traits[]=$t;$byIndex[$id]=$t;
        }
        $composites=[];
        foreach ($tables['composite_indices'] as $c) {
            $samples=[];$missing=[];
            foreach ($c['sources'] as $source) {
                $id=(int)$source['internal_trait_index'];$row=(int)$source['source_row'];
                $trait=$byIndex[$id]??null;
                // Excel مزاج row 41 is raw mirror; other rows are not silently treated as row 41.
                if ($row===41 && $trait && $trait['mirror_raw']!==null) $samples[]=$trait['mirror_raw'];
                elseif ($row===42 && $trait && $trait['test_score']!==null) $samples[]=$trait['test_score'];
                else $missing[]=['index'=>$id,'row'=>$row];
            }
            $composites[]=['title'=>$c['title'],'excel_formula'=>$c['excel_formula'],
                'value'=>count($samples)>0 && count($missing)===0?round(array_sum($samples)/count($samples),4):null,
                'missing_sources'=>$missing,'source_count'=>count($c['sources'])];
        }
        $important=array_values(array_filter($traits,fn($t)=>$t['important']));
        usort($important,fn($a,$b)=>$b['difference_abs']<=>$a['difference_abs']);
        $growth=array_values(array_filter($traits,fn($t)=>$t['direction']==='above'));
        usort($growth,fn($a,$b)=>$b['difference']<=>$a['difference']);
        $decline=array_values(array_filter($traits,fn($t)=>$t['direction']==='below'));
        usort($decline,fn($a,$b)=>$a['difference']<=>$b['difference']);
        return ['type'=>$type,'main_type'=>$main,'secondary_type'=>$secondary,'main_percent'=>$percent,
            'secondary_percent'=>100-$percent,'global'=>$global,'aql'=>null,'traits'=>$traits,'composites'=>$composites,
            'important'=>$important,'growth'=>$growth,'decline'=>$decline,
            'innate_strengths'=>array_values(array_filter($traits,fn($t)=>$t['innate']==='strong')),
            'innate_weaknesses'=>array_values(array_filter($traits,fn($t)=>$t['innate']==='weak')),
            'complete_self'=>count($self),'complete_people'=>count($people),
            'audit'=>$audit,'source_schema_version'=>$data['schema_version'],
            'rules_version'=>'0.44.5','calculated_at'=>now()->toIso8601String(),
            'warnings'=>['نمره عقل در مستند ورودی فرمول مصوب ندارد و محاسبه نشده است.',
                'نگاشت کد نمایشی اطاعت/درستی در JSON مبهم است و بدون تغییر حفظ شده است.',
                'مقایسه با انتظار تیپی به‌تنهایی نشانه تغییر در طول زمان نیست.']];
    }

    public function run(Client $client,int $typeCode,int $percent): array
    {
        $self=$this->answers((int)$client->centre_id,(int)$client->id,'GF-PERSONALITY-SELF');
        $people=$this->answers((int)$client->centre_id,(int)$client->id,'GF-PERSONALITY-OTHERS');
        $result=$this->calculate($self,$people,$typeCode,$percent);
        $result['client']=$client;
        return $result;
    }
}
