<?php
namespace App\Services;

use App\Models\{AssessmentAssignment,Client};
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

/** Versioned, centre-scoped, editable Excel sources; never executes user-supplied PHP/JS. */
final class PersonalityReportStudio445
{
    public static function formulas(): array
    {
        return [
            'reverse' => '6-{raw_answer}',
            'weighted' => '{corrected}*{weight}',
            'overall' => '({weighted_sum}-{total_weight})/{divisor}',
            'expected' => '({main_value}*{main_percent}+{secondary_value}*{secondary_percent})/100',
            'mirror' => 'AVG({self_validation},{people_validation})',
            'display' => '10+20*({raw}-1)',
            'difference' => '{mirror_score}-{expected_score}',
            'difference_abs' => 'ABS({difference})',
            'final' => 'AVG({mirror_raw},{expected_raw})*20',
        ];
    }

    public static function publishedVariables(): array
    {
        $labels=[
            'self_score'=>'نمره کلی من','people_score'=>'نمره کلی مردم',
            'main_type'=>'تیپ اصلی','secondary_type'=>'تیپ فرعی',
            'main_percent'=>'درصد تیپ اصلی','secondary_percent'=>'درصد تیپ فرعی',
            'traits'=>'جدول ۷۵ صفت','important'=>'صفات با اختلاف مهم',
            'growth'=>'صفات بالاتر از انتظار تیپی','decline'=>'صفات پایین‌تر از انتظار تیپی',
            'innate_strengths'=>'قوت فطری','innate_weaknesses'=>'ضعف فطری',
            'composites'=>'شاخص‌های ترکیبی','trait_catalog'=>'راهنمای کد صفات',
            'short_grid'=>'جدول خلاصه اکسل',
        ];
        $tables=['traits','important','growth','decline','innate_strengths','innate_weaknesses','composites','trait_catalog','short_grid'];
        return array_map(fn($key,$label)=>['key'=>$key,'title'=>$label,'type'=>in_array($key,$tables,true)?'table':'number','description'=>'خروجی موتور محاسبه 0.44.5 من و مردم','auto_emit'=>false],array_keys($labels),array_values($labels));
    }

    /** Each library table is a copy-on-write snapshot attached to the report definition. */
    public function configuration(array $d): array
    {
        $original=app(PersonalityExcelEngine437::class)->config();
        $tables=$original['tables'];
        $attached=array_column($d['data_tables']??[],'name');
        foreach(['question_weights','question_transform_map','trait_type_values','trait_validation_map','composite_indices','score_config','trait_crosswalk','report_traits_raw'] as $needed) {
            if(!in_array('mm_'.$needed,$attached,true))throw ValidationException::withMessages(['definition'=>'جدول مرجع به قالب متصل نیست: mm_'.$needed]);
        }
        foreach (($d['data_tables']??[]) as $t) {
            $name=$t['name']??'';
            if(!str_starts_with($name,'mm_')) continue;
            $key=substr($name,3);
            if(!array_key_exists($key,$tables)) continue;
            $rows=$t['rows']??null;
            if(!is_array($rows)) continue;
            if($key==='score_config') {
                if(isset($rows[0]['config']) && is_array($rows[0]['config'])) $tables[$key]=$rows[0]['config'];
                // Do not silently fallback if the required editable configuration is missing.
                else throw ValidationException::withMessages(['definition'=>'تنظیمات نمره در جدول مرجع کامل نیست.']);
            } else $tables[$key]=$rows;
        }
        foreach (['question_weights','question_transform_map','trait_type_values','trait_validation_map','composite_indices','score_config','trait_crosswalk','report_traits_raw'] as $key) {
            if(empty($tables[$key])) throw ValidationException::withMessages(['definition'=>'جدول مرجع الزامی موجود نیست: '.$key]);
        }
        return ['schema_version'=>$original['schema_version'],'tables'=>$tables];
    }

    private function answer($answer,$question): ?float
    {
        if(is_array($answer)) {
            foreach(['value','score','answer','selected','values'] as $key) if(array_key_exists($key,$answer))return $this->answer($answer[$key],$question);
            if(count($answer)===1) return $this->answer(reset($answer),$question);
            return null;
        }
        if(!is_scalar($answer))return null;
        $option=$question->options->first(fn($o)=>(string)$o->id===(string)$answer||(string)$o->value===(string)$answer);
        // Preserve the actual 1-5 answer scale; do not coerce arbitrary scores to answers.
        $value=$option && is_numeric($option->score) ? (float)$option->score : (is_numeric($answer)?(float)$answer:null);
        return $value!==null&&$value>=1&&$value<=5 ? $value : null;
    }

    public function build(array $definition,array $selections,int $centreId,array $inputs=[]): array
    {
        if(count($selections)!==1) throw ValidationException::withMessages(['people'=>'گزارش شخصیت به انتخاب دقیقاً یک مراجعه‌کننده نیاز دارد.']);
        $selected=$selections[0];
        $client=Client::with('user')->where('centre_id',$centreId)->findOrFail($selected['client_id']);
        $ids=$selected['assignments']??[];
        if(!is_array($ids)||count($ids)!==count(array_unique($ids)))throw ValidationException::withMessages(['people'=>'نتایج انتخابی نامعتبر یا تکراری هستند.']);
        $attempts=AssessmentAssignment::with(['assessment','version.sections.questions','responses.question.options'])->where('centre_id',$centreId)
            ->where('client_id',$client->id)->where('status','submitted')->whereIn('public_id',$ids)->get();
        if(count($ids)!==$attempts->count())throw ValidationException::withMessages(['people'=>'نتیجه‌ای خارج از پرونده یا غیرنهایی انتخاب شده است.']);
        $answers=[];$provenance=[];
        foreach(['GF-PERSONALITY-SELF'=>'self','GF-PERSONALITY-OTHERS'=>'people'] as $code=>$key){
            $attempt=$attempts->first(fn($a)=>$a->assessment && $a->assessment->code===$code);
            if(!$attempt)throw ValidationException::withMessages(['people'=>'برای تحلیل، نتیجه تکمیل‌شده آزمون '.$code.' را انتخاب کنید.']);
            // A question's sort_order may restart in each section. Resolve a stable
            // 1-based ordinal across the whole published assessment version.
            $ordinals=[];
            $sections=$attempt->version?->sections?->sortBy([['sort_order','asc'],['id','asc']])??collect();
            foreach($sections as $section)foreach($section->questions->sortBy([['sort_order','asc'],['id','asc']]) as $question)
                $ordinals[$question->id]=count($ordinals)+1;
            foreach($attempt->responses as $response) {
                if(!$response->question)continue;
                $settings=$response->question->settings??[];
                $explicit=$settings['number']??$settings['question_number']??null;
                $number=is_numeric($explicit) && (int)$explicit>=1 && (int)$explicit<=75
                    ?(int)$explicit:($ordinals[$response->question_id]??null);
                $value=$this->answer($response->answer,$response->question);
                if($number===null||$number<1||$number>75||$value===null)continue;
                if(isset($answers[$key][$number]))throw ValidationException::withMessages([
                    'people'=>'شماره سؤال تکراری در پاسخ‌های آزمون '.$code.' (شماره '.$number.').']);
                $answers[$key][$number]=$value;
            }
            $provenance[]=['client_id'=>$client->id,'assignment'=>$attempt->public_id,'assessment'=>$attempt->assessment->title,
                'version'=>$attempt->version?->version_number,'checksum'=>$attempt->version?->content_checksum,'submitted_at'=>$attempt->submitted_at?->toIso8601String()];
        }
        $profile=DB::table('profile_values as pv')->join('profile_fields as pf','pf.id','=','pv.profile_field_id')
            ->where('pv.user_id',$client->user_id)->whereIn('pf.key',['field_personality-type','field_type_darsad'])->pluck('pv.value','pf.key');
        $type=$profile['field_personality-type']??null; $percent=$profile['field_type_darsad']??null;
        if(!preg_match('/^(12|21|24|42|43|34|13|31)$/',(string)$type)||!is_numeric($percent)||$percent<0||$percent>100)
            throw ValidationException::withMessages(['people'=>'تیپ و درصد مراجعه‌کننده ناقص است. ابتدا پروفایل را تکمیل کنید.']);
        $formulas=array_merge(self::formulas(),$definition['personality_formulas']??[]);
        try {
            $result=app(PersonalityExcelEngine437::class)->calculate($answers['self']??[],$answers['people']??[],(int)$type,(float)$percent,$this->configuration($definition),$formulas);
        } catch(\InvalidArgumentException $e) {throw ValidationException::withMessages(['definition'=>'فرمول محاسباتی نامعتبر است: '.$e->getMessage()]);}
        $global=$result['global'];
        $transformTrait=function(array $t):array {return [
            'code'=>$t['code']??$t['index'],'title'=>$t['display_title'],'self'=>$t['self_raw']===null?null:round($t['self_raw'],2),
            'people'=>$t['people_raw']===null?null:round($t['people_raw'],2),'test'=>$t['test_score'],
            'type'=>$t['expected_score'],'difference'=>$t['difference'],'difference_abs'=>$t['difference_abs'],
            'final'=>$t['final_score'],'state'=>$t['direction'],'innate'=>$t['innate'],
        ];};
        $variables=['self_score'=>$global['self'],'people_score'=>$global['people'],'main_type'=>$result['main_type'],
            'secondary_type'=>$result['secondary_type'],'main_percent'=>$result['main_percent'],'secondary_percent'=>$result['secondary_percent'],
            'traits'=>array_map($transformTrait,$result['traits']),'important'=>array_map($transformTrait,$result['important']),
            'growth'=>array_map($transformTrait,$result['growth']),'decline'=>array_map($transformTrait,$result['decline']),
            'innate_strengths'=>array_map($transformTrait,$result['innate_strengths']),
            'innate_weaknesses'=>array_map($transformTrait,$result['innate_weaknesses']),
            'composites'=>array_map(fn($c)=>['title'=>$c['title'],'value'=>$c['value'],'source_count'=>$c['source_count'],'status'=>$c['value']===null?'فرمول موجود نیست':'محاسبه شده'],$result['composites']),
            'trait_catalog'=>array_map(fn($t)=>['code'=>$t['code']??$t['index'],'title'=>$t['display_title']],$result['traits']),
            'short_grid'=>array_map(fn($t)=>['code'=>$t['code']??$t['index'],'test'=>$t['test_score'],'type'=>$t['expected_score'],'difference'=>$t['difference_abs']],$result['important'])];
        $person=['id'=>$client->id,'name'=>$client->user->display_name,'label'=>$selected['label']??$client->user->display_name,
            'profile'=>['first_name'=>$client->user->first_name,'last_name'=>$client->user->last_name,'client_code'=>$client->client_code,
                'profile.field_personality-type'=>$type,'profile.field_type_darsad'=>$percent]];
        $bindings=['vars'=>$variables,'people'=>[$person],'persons'=>['person_1'=>$person]];
        $blocks=[];$dataModel=app(ReportDataModel::class);
        foreach($definition['blocks'] as $block) {
            $b=$block;
            foreach(['title','text','subtitle'] as $k)if(isset($b[$k]))$b[$k]=$dataModel->bind((string)$b[$k],$bindings);
            if(in_array($b['type'],['dataset','details','matrix','personality_compact'],true)) {
                $path=$b['dataset']??'';$rows=$dataModel->path($bindings,$path);
                if(!is_array($rows)||!array_is_list($rows))throw ValidationException::withMessages(['definition'=>'متغیر جدول در خروجی موجود نیست: '.$path]);
                $b['data_rows']=$rows;
                if(empty($b['data_columns'])&&count($rows)>0)$b['data_columns']=array_map(fn($k)=>['key'=>$k,'title'=>$k],array_keys($rows[0]));
            } elseif(in_array($b['type'],['metric','card','progress'],true)) {
                $b['value']=$dataModel->path($bindings,(string)($b['value_path']??''));
            } elseif($b['type']==='chart'&&!empty($b['dataset'])) {
                $rows=$dataModel->path($bindings,$b['dataset']);$cols=$b['value_keys']??[];if(count($rows??[])>100)$rows=array_slice($rows,0,100);
                $b['chart_data']=['columns'=>array_map(fn($key)=>['key'=>$key,'title'=>$key],$cols),'rows'=>array_map(fn($r,$i)=>['key'=>(string)$i,'label'=>(string)($r[$b['label_key']??'title']??($i+1)),'cells'=>array_intersect_key($r,array_flip($cols))],$rows??[],array_keys($rows??[]))];
            }
            $blocks[]=$b;
        }
        $warning=$result['warnings'];
        if(count($answers['self']??[])<74||count($answers['people']??[])<74)$warning[]='پاسخ‌های برخی جایگاه‌ها ناقص‌اند؛ نمره‌های وابسته خالی نمایش داده می‌شوند.';
        return ['schema'=>2,'title'=>$definition['title'],'page'=>$definition['page'],'layout_rows'=>$definition['layout_rows']??[],'people'=>[$person],'blocks'=>$blocks,
            'variables'=>$variables,'readiness'=>['ready'=>!in_array(null,[$global['self'],$global['people']],true),'passed'=>count($provenance),'total'=>2,'checks'=>[]],
            'sources'=>$provenance,'warnings'=>$warning,'profile_labels'=>['profile.field_personality-type'=>'تیپ شخصیتی','profile.field_type_darsad'=>'درصد'],
            'execution'=>['trace'=>[['key'=>'excel_personality','status'=>'calculated']],'steps'=>count($result['traits']),'duration_ms'=>null],
            'model'=>['table_checksums'=>array_map(fn($t)=>hash('sha256',json_encode($t['rows']??[],JSON_UNESCAPED_UNICODE)),$definition['data_tables']??[]),
                'formula_checksum'=>hash('sha256',json_encode($formulas)),'source_schema_version'=>$result['source_schema_version']],
            'generated_at'=>now()->toIso8601String()];
    }
}
