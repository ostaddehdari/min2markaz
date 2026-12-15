<?php
namespace App\Services;

use App\Models\{AssessmentAssignment,Client};
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

/** Versioned, centre-scoped, editable Excel sources; never executes user-supplied PHP/JS. */
final class PersonalityReportStudio448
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
            'client_name'=>'نام مراجعه‌کننده','client_code'=>'کد پرونده','national_code'=>'کد ملی',
            'profile_type_code'=>'کد ترکیبی تیپ از پروفایل','profile_type_percent'=>'درصد تیپ اول از پروفایل',
            'main_type_name'=>'نام تیپ اصلی','secondary_type_name'=>'نام تیپ فرعی','type_pair'=>'کد تیپ',
            'total_weight'=>'مجموع ضرایب اهمیت','self_weighted_sum'=>'جمع وزنی من','people_weighted_sum'=>'جمع وزنی مردم','self_score'=>'نمره کلی من','people_score'=>'نمره کلی مردم','aql_score'=>'نمره عقل (فرمول تصویب نشده)',
            'main_type'=>'تیپ اصلی','secondary_type'=>'تیپ فرعی','main_percent'=>'درصد تیپ اصلی','secondary_percent'=>'درصد تیپ فرعی',
            'summary_rows'=>'خلاصه گزارش مختصر','traits'=>'جدول ۷۵ صفت','important'=>'صفات با اختلاف مهم','growth'=>'صفات بالاتر از انتظار تیپی','decline'=>'صفات پایین‌تر از انتظار تیپی',
            'innate_strengths'=>'قوت فطری','innate_weaknesses'=>'ضعف فطری','composites'=>'شاخص‌های ترکیبی','trait_catalog'=>'راهنمای کد صفات',
            'short_grid'=>'جدول خلاصه اکسل','short_matrix'=>'ماتریس مقایسه مزاجی','self_answers_table'=>'پاسخ‌های مستقیم من','people_answers_table'=>'پاسخ‌های مستقیم مردم','weight_catalog'=>'جدول ضرایب اهمیت',
        ];
        $tables=['summary_rows','traits','important','growth','decline','innate_strengths','innate_weaknesses','composites','trait_catalog','short_grid','short_matrix','self_answers_table','people_answers_table','weight_catalog'];
        return array_map(fn($key,$label)=>['key'=>$key,'title'=>$label,'type'=>in_array($key,$tables,true)?'table':(in_array($key,['client_name','client_code','national_code','profile_type_code','main_type_name','secondary_type_name','type_pair'],true)?'text':'number'),'description'=>'خروجی موتور محاسبه 0.44.8 من و مردم','auto_emit'=>false],array_keys($labels),array_values($labels));
    }

    /** The two versioned reference tables are the only static data dependencies of this report. */
    public function configuration(array $definition): array
    {
        $tables=[];
        foreach ($definition['data_tables']??[] as $table) {
            if (in_array($table['name']??'', ['mm_traits_75','mm_temperament_codes'], true)) {
                $tables[$table['name']]=$table['rows']??[];
            }
        }
        if (count($tables)!==2 || count($tables['mm_traits_75'])!==75 || count($tables['mm_temperament_codes'])!==4) {
            throw ValidationException::withMessages(['definition'=>'گزارش باید دقیقاً دو جدول مرجع ۷۵ صفت و چهار مزاج را داشته باشد.']);
        }
        if (count($definition['data_tables']??[])!==2)
            throw ValidationException::withMessages(['definition'=>'در این دو گزارش فقط دو جدول مرجع مجاز است.']);
        usort($tables['mm_traits_75'], fn($a,$b)=>(int)($a['trait_number']??0)<=>(int)($b['trait_number']??0));
        $ids=array_map(fn($t)=>(int)($t['trait_number']??0),$tables['mm_traits_75']);
        if ($ids!==range(1,75)) throw ValidationException::withMessages(['definition'=>'شماره صفت‌ها باید یک مجموعه یکتا از ۱ تا ۷۵ باشد.']);
        $totalWeight=0;
        foreach ($tables['mm_traits_75'] as $trait) {
            // The reference table, not a hidden JS array, owns each importance coefficient.
            $weight=$trait['weight']??null;
            if (!is_int($weight) || $weight<0 || $weight>100) {
                throw ValidationException::withMessages(['definition'=>'ضریب اهمیت صفت '.($trait['trait_number']??'?').' باید عدد صحیح بین ۰ تا ۱۰۰ باشد.']);
            }
            $totalWeight+=$weight;
            $errorIds=$trait['error_check_question_ids']??null;
            if (!is_array($errorIds) || !$errorIds || count($errorIds)>75 ||
                count(array_filter($errorIds,fn($q)=>is_numeric($q)&&(int)$q>=1&&(int)$q<=75))!==count($errorIds) ||
                !is_array($trait['meta']['error_check_analysis_slot_ids']??null) ||
                !isset($trait['meta']['source_question_id'],$trait['meta']['answer_transform']))
                throw ValidationException::withMessages(['definition'=>'نگاشت خطایابی یا شماره منبع صفت '.($trait['trait_number']??'?').' نامعتبر است.']);
        }
        if ($totalWeight<=0) throw ValidationException::withMessages(['definition'=>'جمع ضرایب اهمیت باید بزرگ‌تر از صفر باشد.']);
        $codes=array_map(fn($t)=>(int)($t['type_code']??0),$tables['mm_temperament_codes']);
        sort($codes);
        if ($codes!==[1,2,3,4])throw ValidationException::withMessages(['definition'=>'جدول مزاج‌ها باید کدهای ۱، ۲، ۳ و ۴ را داشته باشد.']);
        return $tables;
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
        $answers=[];$provenance=[];$diagnostics=[];
        foreach(['GF-PERSONALITY-SELF'=>'self','GF-PERSONALITY-OTHERS'=>'people'] as $code=>$key){
            $attempt=$attempts->first(fn($a)=>$a->assessment && $a->assessment->code===$code);
            if(!$attempt)throw ValidationException::withMessages(['people'=>'برای تحلیل، نتیجه تکمیل‌شده آزمون '.$code.' را انتخاب کنید.']);
            $resolved=app(PersonalityAnswerResolver::class)->extract($attempt);
            $answers[$key]=$resolved['answers'];
            $diagnostics[$key]=$resolved['diagnostics'];
            $provenance[]=['client_id'=>$client->id,'assignment'=>$attempt->public_id,'assessment'=>$attempt->assessment->title,
                'version'=>$attempt->version?->version_number,'checksum'=>$attempt->version?->content_checksum,'submitted_at'=>$attempt->submitted_at?->toIso8601String()];
        }
        $profile=DB::table('profile_values as pv')->join('profile_fields as pf','pf.id','=','pv.profile_field_id')
            ->where('pv.user_id',$client->user_id)->whereIn('pf.key',['field_personality-type','field_type_darsad','field_national_code','field_national-id','field_national_id','national_code','national_id'])->pluck('pv.value','pf.key');
        // Source Excel has 75 analysis slots, but currently maps source question 1 twice
        // and does not consume source question 75. Check required source IDs, not a guessed 75.
        $requiredQuestionIds=[];
        foreach($this->configuration($definition)['mm_traits_75'] as $row) {
            $q=(int)($row['meta']['source_question_id']??0);
            if($q>=1&&$q<=75&&!in_array($q,$requiredQuestionIds,true)) $requiredQuestionIds[]=$q;
        }
        sort($requiredQuestionIds);
        foreach(['self','people'] as $key) {
            $diagnostics[$key]['required_source_questions']=count($requiredQuestionIds);
            $diagnostics[$key]['missing_source_questions']=array_values(array_diff($requiredQuestionIds,array_keys($answers[$key]??[])));
        }
        $metadata=$client->user?->metadata??[];
        $type=$profile['field_personality-type']??$metadata['field_personality-type']??null;
        $percent=$profile['field_type_darsad']??$metadata['field_type_darsad']??null;
        if(!preg_match('/^(12|21|24|42|43|34|13|31)$/',(string)$type)||!is_numeric($percent)||$percent<0||$percent>100)
            throw ValidationException::withMessages(['people'=>'تیپ و درصد مراجعه‌کننده ناقص است. ابتدا پروفایل را تکمیل کنید.']);
        $typeCode=(string)$type;
        $nationalCode=$client->user?->national_id ?? $profile['field_national_code'] ?? $profile['field_national-id'] ?? $profile['field_national_id'] ?? $profile['national_code'] ?? $profile['national_id'] ?? ($metadata['demo_national_id']??null);
        $slotKey=$selected['variable_key']??'person_1';
        $slot=collect($definition['audience']['person_slots']??[])->firstWhere('key',$slotKey)??[];
        $selectedFields=array_values(array_unique(array_merge($definition['audience']['profile_fields']??[], $slot['profile_fields']??[], ['field_personality-type','field_type_darsad'])));
        $allowedFields=DB::table('profile_fields')->where('role','client')->where('is_active',true)->whereIn('key',$selectedFields)->pluck('key')->all();
        $selectedFields=array_values(array_intersect($selectedFields,$allowedFields));
        $allProfile=DB::table('profile_values as pv')->join('profile_fields as pf','pf.id','=','pv.profile_field_id')
            ->where('pv.user_id',$client->user_id)->where('pf.role','client')->whereIn('pf.key',$selectedFields)->pluck('pv.value','pf.key')->all();
        $allProfile['field_personality-type']=$type;
        $allProfile['field_type_darsad']=$percent;
        $params=[
            'self_answers'=>array_map(fn($i)=>$answers['self'][$i]??null,range(1,75)),
            'people_answers'=>array_map(fn($i)=>$answers['people'][$i]??null,range(1,75)),
            'main_type'=>(int)$typeCode[0], 'secondary_type'=>(int)$typeCode[1],
            'main_percent'=>(float)$percent,'secondary_percent'=>100-(float)$percent,
            'field_personality_type'=>(string)$type, 'field_type_darsad'=>(float)$percent,
            'person_profiles'=>[$slotKey=>$allProfile],
        ];
        try {
            // Executes the visible, editable main.script rather than a hidden second calculation.
            $execution=app(ReportScript::class)->run(
                app(ReportScriptBundle::class)->code($definition),$this->configuration($definition),$params
            );
            $variables=$execution['variables'];
            foreach (['self_score','people_score','aql_score','traits','important','growth','decline','innate_strengths','innate_weaknesses','composites','trait_catalog','short_grid','short_matrix','self_answers_table','people_answers_table','weight_catalog','main_type_name','secondary_type_name','type_pair'] as $key) {
                if (!array_key_exists($key,$variables)) throw new \InvalidArgumentException('متغیر موردنیاز emit نشده است: '.$key);
            }
            if (!is_array($variables['traits']) || count($variables['traits'])!==75)
                throw new \InvalidArgumentException('خروجی باید دقیقاً ۷۵ صفت داشته باشد.');
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['script'=>'خطای اجرای کد محاسبات شخصیت: '.$e->getMessage()]);
        }
        $typeNames=[]; foreach ($this->configuration($definition)['mm_temperament_codes'] as $row) $typeNames[(int)($row['type_code']??0)] = (string)($row['name']??$row['type_code']);
        $variables['client_name']=$client->user->display_name;
        $variables['client_code']=$client->client_code;
        $variables['national_code']=$nationalCode;
        $variables['main_type_name']=$variables['main_type_name'] ?? ($typeNames[(int)$variables['main_type']] ?? (string)$variables['main_type']);
        $variables['secondary_type_name']=$variables['secondary_type_name'] ?? ($typeNames[(int)$variables['secondary_type']] ?? (string)$variables['secondary_type']);
        $variables['type_pair']=$variables['type_pair'] ?? ((string)$variables['main_type'].(string)$variables['secondary_type']);
        $variables['summary_rows']=[
            ['field'=>'نام مراجعه‌کننده','value'=>$client->user->display_name],
            ['field'=>'کد ملی','value'=>$nationalCode],
            ['field'=>'تیپ شخصیتی','value'=>$typeCode],
            ['field'=>'درصد تیپ اصلی','value'=>(float)$percent],
            ['field'=>'درصد تیپ فرعی','value'=>100-(float)$percent],
            ['field'=>'نمره من','value'=>$variables['self_score']],
            ['field'=>'نمره مردم','value'=>$variables['people_score']],
            ['field'=>'جمع ضرایب','value'=>$variables['total_weight'] ?? null],
        ];
        $global=['self'=>$variables['self_score'],'people'=>$variables['people_score']];
        $personProfile=['first_name'=>$client->user->first_name,'last_name'=>$client->user->last_name,'client_code'=>$client->client_code,'national_code'=>$nationalCode];
        foreach($selectedFields as $fieldKey) $personProfile['profile.'.$fieldKey]=$allProfile[$fieldKey]??null;
        $person=['id'=>$client->id,'name'=>$client->user->display_name,'label'=>$selected['label']??$client->user->display_name,
            'profile'=>$personProfile,'profile_fields'=>$allProfile];
        // Expose the two attached reference tables to display blocks as well as to scripts.
        // Keep the live calculation and the displayed table on the exact same template snapshot.
        $bindings=['vars'=>$variables,'people'=>[$person],'persons'=>['person_1'=>$person]]
            + $this->configuration($definition);
        $blocks=[];$dataModel=app(ReportDataModel::class);
        foreach($definition['blocks'] as $block) {
            $b=$block;
            foreach(['title','text','subtitle'] as $k)if(isset($b[$k]))$b[$k]=$dataModel->bind((string)$b[$k],$bindings);
            if(in_array($b['type'],['dataset','details','matrix','personality_compact'],true)) {
                $path=$b['dataset']??'';$rows=$dataModel->path($bindings,$path);
                if(!is_array($rows)||!array_is_list($rows))throw ValidationException::withMessages(['definition'=>'متغیر جدول در خروجی موجود نیست: '.$path]);
                $b['data_rows']=$rows;
                if($b['type']==='matrix') {
                    try {
                        $matrix=app(ReportMatrix::class)->build($b,$rows);
                        $b['data_columns']=$matrix['columns'];$b['data_rows']=$matrix['rows'];
                    } catch (\InvalidArgumentException $e) {
                        throw ValidationException::withMessages(['definition'=>'ساخت ماتریس گزارش: '.$e->getMessage()]);
                    }
                } elseif(empty($b['data_columns'])&&count($rows)>0)
                    $b['data_columns']=array_map(fn($k)=>['key'=>$k,'title'=>$k],array_keys($rows[0]));
            } elseif(in_array($b['type'],['metric','card','progress'],true)) {
                $b['value']=$dataModel->path($bindings,(string)($b['value_path']??''));
            } elseif($b['type']==='chart'&&!empty($b['dataset'])) {
                $rows=$dataModel->path($bindings,$b['dataset']);$cols=$b['value_keys']??[];if(count($rows??[])>100)$rows=array_slice($rows,0,100);
                $b['chart_data']=['columns'=>array_map(fn($key)=>['key'=>$key,'title'=>$key],$cols),'rows'=>array_map(fn($r,$i)=>['key'=>(string)$i,'label'=>(string)($r[$b['label_key']??'title']??($i+1)),'cells'=>array_intersect_key($r,array_flip($cols))],$rows??[],array_keys($rows??[]))];
            }
            $blocks[]=$b;
        }
        $warning=['محاسبات از دو جدول مرجع و کد قابل ویرایش همین قالب انجام شده‌اند.',
            'نمره عقل: سند مرجع فاقد فرمول مستقل مصوب است؛ مقدار آن تا تعیین فرمول null است.',
            'نگاشت صفت اطاعت/درستی و اولویت صفت ۵۲ نیازمند بررسی تخصصی است.'];
        if($variables['self_score']===null||$variables['people_score']===null){
            $warning[]='پاسخ‌های لازم برای محاسبه نمره کلی کامل نیستند؛ نمره نامعتبر ساخته نمی‌شود.';
            foreach($diagnostics as $key=>$diag) $warning[]=($key==='self'?'من':'مردم').': سؤال تعریف‌شده '.($diag['defined_questions']??0).
                '، پاسخ ذخیره‌شده '.($diag['stored_responses']??0).'، قابل شناسایی '.($diag['recognized_answers']??0).
                '؛ شماره‌های مفقود از فرمول: '.implode('، ',array_slice($diag['missing_source_questions']??[],0,12));
        }
        return ['schema'=>2,'title'=>$definition['title'],'page'=>$definition['page'],'layout_rows'=>$definition['layout_rows']??[],'people'=>[$person],'blocks'=>$blocks,
            'variables'=>$variables,'readiness'=>['ready'=>!in_array(null,[$global['self'],$global['people']],true),'passed'=>count($provenance),'total'=>2,'checks'=>[]],
            'sources'=>$provenance,'warnings'=>$warning,'answer_diagnostics'=>$diagnostics,'profile_labels'=>['profile.field_personality-type'=>'تیپ شخصیتی','profile.field_type_darsad'=>'درصد','national_code'=>'کد ملی'],
            'execution'=>['trace'=>$execution['trace'],'steps'=>$execution['steps'],'duration_ms'=>$execution['duration_ms']],
            'model'=>['table_checksums'=>array_map(fn($t)=>hash('sha256',json_encode($t['rows']??[],JSON_UNESCAPED_UNICODE)),$definition['data_tables']??[]),
                'formula_checksum'=>hash('sha256',app(ReportScriptBundle::class)->code($definition)),'source_schema_version'=>'2.0-compact'],
            'generated_at'=>now()->toIso8601String()];
    }
}
