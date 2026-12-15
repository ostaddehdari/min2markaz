<?php
namespace App\Services;

use App\Models\{AssessmentAssignment,Client};
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

/** Versioned, centre-scoped, editable Excel sources; never executes user-supplied PHP/JS. */
final class PersonalityReportStudio446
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
            'total_weight'=>'مجموع ضرایب اهمیت','self_weighted_sum'=>'جمع وزنی من','people_weighted_sum'=>'جمع وزنی مردم','self_score'=>'نمره کلی من','people_score'=>'نمره کلی مردم','aql_score'=>'نمره عقل (فرمول تصویب نشده)',
            'main_type'=>'تیپ اصلی','secondary_type'=>'تیپ فرعی',
            'main_percent'=>'درصد تیپ اصلی','secondary_percent'=>'درصد تیپ فرعی',
            'traits'=>'جدول ۷۵ صفت','important'=>'صفات با اختلاف مهم',
            'growth'=>'صفات بالاتر از انتظار تیپی','decline'=>'صفات پایین‌تر از انتظار تیپی',
            'innate_strengths'=>'قوت فطری','innate_weaknesses'=>'ضعف فطری',
            'composites'=>'شاخص‌های ترکیبی','trait_catalog'=>'راهنمای کد صفات',
            'short_grid'=>'جدول خلاصه اکسل',
        ];
        $tables=['traits','important','growth','decline','innate_strengths','innate_weaknesses','composites','trait_catalog','short_grid'];
        return array_map(fn($key,$label)=>['key'=>$key,'title'=>$label,'type'=>in_array($key,$tables,true)?'table':'number','description'=>'خروجی موتور محاسبه 0.44.6 من و مردم','auto_emit'=>false],array_keys($labels),array_values($labels));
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
        $typeCode=(string)$type;
        $params=[
            'self_answers'=>array_map(fn($i)=>$answers['self'][$i]??null,range(1,75)),
            'people_answers'=>array_map(fn($i)=>$answers['people'][$i]??null,range(1,75)),
            'main_type'=>(int)$typeCode[0], 'secondary_type'=>(int)$typeCode[1],
            'main_percent'=>(float)$percent,'secondary_percent'=>100-(float)$percent,
        ];
        try {
            // Executes the visible, editable main.script rather than a hidden second calculation.
            $execution=app(ReportScript::class)->run(
                app(ReportScriptBundle::class)->code($definition),$this->configuration($definition),$params
            );
            $variables=$execution['variables'];
            foreach (['self_score','people_score','aql_score','traits','important','growth','decline',
                'innate_strengths','innate_weaknesses','composites','trait_catalog','short_grid'] as $key) {
                if (!array_key_exists($key,$variables)) throw new \InvalidArgumentException('متغیر موردنیاز emit نشده است: '.$key);
            }
            if (!is_array($variables['traits']) || count($variables['traits'])!==75)
                throw new \InvalidArgumentException('خروجی باید دقیقاً ۷۵ صفت داشته باشد.');
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['script'=>'خطای اجرای کد محاسبات شخصیت: '.$e->getMessage()]);
        }
        $global=['self'=>$variables['self_score'],'people'=>$variables['people_score']];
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
        $warning=['محاسبات از دو جدول مرجع و کد قابل ویرایش همین قالب انجام شده‌اند.',
            'نمره عقل: سند مرجع فاقد فرمول مستقل مصوب است؛ مقدار آن تا تعیین فرمول null است.',
            'نگاشت صفت اطاعت/درستی و اولویت صفت ۵۲ نیازمند بررسی تخصصی است.'];
        if(count($answers['self']??[])<74||count($answers['people']??[])<74)$warning[]='پاسخ‌های برخی جایگاه‌ها ناقص‌اند؛ نمره‌های وابسته خالی نمایش داده می‌شوند.';
        return ['schema'=>2,'title'=>$definition['title'],'page'=>$definition['page'],'layout_rows'=>$definition['layout_rows']??[],'people'=>[$person],'blocks'=>$blocks,
            'variables'=>$variables,'readiness'=>['ready'=>!in_array(null,[$global['self'],$global['people']],true),'passed'=>count($provenance),'total'=>2,'checks'=>[]],
            'sources'=>$provenance,'warnings'=>$warning,'profile_labels'=>['profile.field_personality-type'=>'تیپ شخصیتی','profile.field_type_darsad'=>'درصد'],
            'execution'=>['trace'=>$execution['trace'],'steps'=>$execution['steps'],'duration_ms'=>$execution['duration_ms']],
            'model'=>['table_checksums'=>array_map(fn($t)=>hash('sha256',json_encode($t['rows']??[],JSON_UNESCAPED_UNICODE)),$definition['data_tables']??[]),
                'formula_checksum'=>hash('sha256',app(ReportScriptBundle::class)->code($definition)),'source_schema_version'=>'2.0-compact'],
            'generated_at'=>now()->toIso8601String()];
    }
}
