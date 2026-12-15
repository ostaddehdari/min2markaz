<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Support\Str;
use App\Services\PersonalityReportStudio445;

/** Install reusable, editable Excel reference tables and upgrade only the two known personality templates. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('centres') || !Schema::hasTable('users') || !Schema::hasTable('report_reference_tables') || !Schema::hasTable('assessment_report_templates')) return;
        $json=json_decode(file_get_contents(resource_path('personality/man_mardom_external_tables.json')),true,512,JSON_THROW_ON_ERROR);
        foreach (DB::table('centres')->pluck('id') as $centreId) {
            $owner=DB::table('users')->where('centre_id',$centreId)->orderBy('id')->value('id')
                ?:DB::table('users')->orderBy('id')->value('id');
            if (!$owner) continue;
            DB::transaction(function() use ($centreId,$owner,$json) {
                $tables=$json['tables'];
                $tables['type_code_mapping']=$json['type_code_mapping']['legacy_to_normalized'];
                $linked=[];
                foreach ($tables as $key=>$original) {
                    $name='mm_'.$key;
                    $rows=array_is_list($original)?$original:[['config'=>$original]];
                    if (!$rows) continue;
                    $keys=array_values(array_unique(array_merge(...array_map('array_keys',$rows))));
                    $columns=[];
                    foreach($keys as $field) {
                        $sample=null;
                        foreach($rows as $row)if(($row[$field]??null)!==null){$sample=$row[$field];break;}
                        $type=is_array($sample)?'json':(is_bool($sample)?'boolean':(is_int($sample)||is_float($sample)?'number':'text'));
                        $columns[]=['key'=>$field,'title'=>$field,'type'=>$type];
                    }
                    $existing=DB::table('report_reference_tables')->where('centre_id',$centreId)->where('name',$name)->first();
                    if (!$existing) {
                        $publicId=(string)Str::uuid();
                        $id=DB::table('report_reference_tables')->insertGetId([
                            'public_id'=>$publicId,'centre_id'=>$centreId,'name'=>$name,
                            'title'=>$key==='trait_type_values'?'ارزشها — ارزش تیپی ۷۵ صفت':'من و مردم — '.$key,
                            'description'=>'نسخه‌پذیر و قابل ویرایش؛ مرجع محاسبه گزارش مختصر و مفصل Excel (0.44.5)',
                            'columns'=>json_encode($columns,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                            'rows'=>json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                            'revision'=>1,'created_by'=>$owner,'created_at'=>now(),'updated_at'=>now(),
                        ]);
                        if(Schema::hasTable('report_reference_table_versions'))DB::table('report_reference_table_versions')->insert([
                            'reference_table_id'=>$id,'revision'=>1,'title'=>$key==='trait_type_values'?'ارزشها — ارزش تیپی ۷۵ صفت':'من و مردم — '.$key,
                            'columns'=>json_encode($columns,JSON_UNESCAPED_UNICODE),'rows'=>json_encode($rows,JSON_UNESCAPED_UNICODE),'created_at'=>now(),
                        ]);
                        $existing=DB::table('report_reference_tables')->where('id',$id)->first();
                    }
                    // Existing data may have been edited by a manager. Never overwrite it.
                    $linked[$name]=[
                        'name'=>$name,'title'=>$existing->title,'description'=>$existing->description,
                        'columns'=>json_decode($existing->columns,true),'rows'=>json_decode($existing->rows,true),
                        'library_id'=>$existing->public_id,'library_revision'=>$existing->revision,
                    ];
                }
                $assessments=DB::table('assessments')->where('centre_id',$centreId)
                    ->whereIn('code',['GF-PERSONALITY-SELF','GF-PERSONALITY-OTHERS'])->get()->keyBy('code');
                if ($assessments->count()!==2) return;
                foreach (['short','detailed'] as $format) {
                    $title=$format==='short'?'تحلیل شخصیت‌شناسی من و مردم — گزارش مختصر اکسل':'تحلیل شخصیت‌شناسی من و مردم — گزارش مفصل اکسل';
                    $publicId=$format==='short'?'a78e55e4-fe29-47bc-b532-db4080ccc713':'5f2de3f4-504b-483f-a91c-648822dd17ca';
                    $template=DB::table('assessment_report_templates')->where('centre_id',$centreId)->where('public_id',$publicId)->first()
                        ?:DB::table('assessment_report_templates')->where('centre_id',$centreId)->where('title',$title)->first();
                    $d=$template?json_decode($template->definition,true):[];
                    $d['title']=$d['title']??$title;
                    $d['page']??=['size'=>'A4','orientation'=>$format==='short'?'landscape':'portrait','margin'=>12,'font_size'=>11,
                        'accent'=>'#23334e','header'=>'باسمه تعالی | گزارش تست من و مردم','footer'=>'گزارش مبتنی بر داده‌های پاسخ و ارزش‌های تیپی'];
                    $d['personality_engine']=array_merge($d['personality_engine']??[],['engine'=>'PersonalityExcelEngine437','studio'=>'0.44.5','format'=>$format]);
                    $existingNames=array_column($d['data_tables']??[],'name');
                    foreach($linked as $name=>$table)if(!in_array($name,$existingNames,true))$d['data_tables'][]=$table;
                    $d['personality_formulas']=array_merge(PersonalityReportStudio445::formulas(),$d['personality_formulas']??[]);
                    $published=$d['published_variables']??[];$keys=array_column($published,'key');
                    foreach(PersonalityReportStudio445::publishedVariables() as $v)if(!in_array($v['key'],$keys,true))$published[]=$v;
                    $d['published_variables']=$published;
                    $d['script']??=''; $d['scripts']??=[]; $d['inputs']??=[];$d['relations']??=[];
                    $d['sources']??=[
                        ['key'=>'self_total','assessment_id'=>$assessments['GF-PERSONALITY-SELF']->id,'metric'=>'score'],
                        ['key'=>'others_total','assessment_id'=>$assessments['GF-PERSONALITY-OTHERS']->id,'metric'=>'score'],
                    ];
                    $d['audience']=array_merge(['mode'=>'manual','min_people'=>1,'max_people'=>1,'include_all_profiles'=>true,
                        'profile_fields'=>[],'slots'=>[], 'person_slots'=>[['key'=>'person_1','label'=>'مراجعه‌کننده','required'=>true,'match'=>'all','filters'=>[]]],
                        'assessment_selection'=>[
                            ['key'=>'self_test','label'=>'من','assessment_id'=>$assessments['GF-PERSONALITY-SELF']->id,'strategy'=>'latest','count'=>1,'require_scored'=>false,'required'=>true],
                            ['key'=>'people_test','label'=>'مردم','assessment_id'=>$assessments['GF-PERSONALITY-OTHERS']->id,'strategy'=>'latest','count'=>1,'require_scored'=>false,'required'=>true],
                        ]],$d['audience']??[]);
                    foreach($d['audience']['assessment_selection'] as &$policy){$policy['strategy']??='latest';$policy['count']??=1;$policy['require_scored']??=false;$policy['required']??=true;}unset($policy);
                    $d['requirements']??=['min_people'=>1,'assessments'=>[$assessments['GF-PERSONALITY-SELF']->id,$assessments['GF-PERSONALITY-OTHERS']->id],
                        'profiles'=>['field_personality-type','field_type_darsad'],'block_persist'=>true];
                    $blocks=$d['blocks']??[];
                    $isPlaceholder=count($blocks)===1 && ($blocks[0]['type']??null)==='text' && str_contains(($blocks[0]['text']??''),'موتور محاسبات شخصیت');
                    if(!$blocks||$isPlaceholder)$d['blocks']=$this->blocks($format);
                    if($template) {
                        if (Schema::hasTable('assessment_report_template_versions')) {
                            DB::table('assessment_report_template_versions')->insertOrIgnore([
                                'template_id'=>$template->id,'revision'=>$template->revision,'definition'=>$template->definition,'created_by'=>$owner,'created_at'=>now(),
                            ]);
                        }
                        $newDefinition=json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                        DB::table('assessment_report_templates')->where('id',$template->id)->update([
                            'definition'=>$newDefinition, 'revision'=>$template->revision+1,'updated_at'=>now(),
                        ]);
                        if(Schema::hasTable('assessment_report_template_versions')) DB::table('assessment_report_template_versions')->insertOrIgnore([
                            'template_id'=>$template->id,'revision'=>$template->revision+1,'definition'=>$newDefinition,
                            'created_by'=>$owner,'created_at'=>now(),
                        ]);
                    }else {
                        $id=DB::table('assessment_report_templates')->insertGetId([
                            'public_id'=>(string)Str::uuid(),'centre_id'=>$centreId,'title'=>$title,
                            'definition'=>json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                            'revision'=>1,'created_by'=>$owner,'created_at'=>now(),'updated_at'=>now(),
                        ]);
                        if(Schema::hasTable('assessment_report_template_versions')) DB::table('assessment_report_template_versions')->insert([
                            'template_id'=>$id,'revision'=>1,'definition'=>json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                            'created_by'=>$owner,'created_at'=>now(),
                        ]);
                    }
                }
            });
        }
    }
    private function cols(array $keys): array {return array_map(fn($k)=>['key'=>$k,'title'=>match($k){
        'code'=>'کد','title'=>'عنوان صفت','test'=>'نمره تست','type'=>'ارزش تیپی','difference'=>'اختلاف','difference_abs'=>'قدر مطلق اختلاف',
        'final'=>'نمره نهایی','self'=>'من','people'=>'مردم','state'=>'وضعیت','innate'=>'فطری','value'=>'نمره',
        'source_count'=>'تعداد مؤلفه', 'status'=>'وضعیت محاسبه', default=>$k}],$keys);}
    private function blocks(string $format):array {
        $common=[
            ['id'=>'report_title','type'=>'text','title'=>'باسمه تعالی','text'=>'گزارش تست من و مردم — مبتنی بر محاسبات اکسل','span'=>2],
            ['id'=>'client_info','type'=>'profile','title'=>'مشخصات مراجعه‌کننده','fields'=>['first_name','last_name','client_code','profile.field_personality-type','profile.field_type_darsad'],'span'=>2],
            ['id'=>'self_score','type'=>'card','title'=>'نمره من','value_path'=>'vars.self_score','card_style'=>'compact','tone'=>'blue','span'=>1],
            ['id'=>'people_score','type'=>'card','title'=>'نمره مردم','value_path'=>'vars.people_score','card_style'=>'compact','tone'=>'green','span'=>1],
            ['id'=>'type_summary','type'=>'text','title'=>'تیپ و درصد','text'=>'تیپ اصلی: {{ vars.main_type }} ({{ vars.main_percent }}٪) · تیپ فرعی: {{ vars.secondary_type }} ({{ vars.secondary_percent }}٪)','span'=>2],
        ];
        if($format==='short')return array_merge($common,[
            ['id'=>'important_table','type'=>'personality_compact','title'=>'صفات دارای اختلاف مهم ـ کد / تست / تیپ / اختلاف','dataset'=>'vars.short_grid','data_columns'=>$this->cols(['code','test','type','difference']),'table_style'=>'minimal','span'=>2],
            ['id'=>'traits_guide','type'=>'dataset','title'=>'راهنمای کد صفات','dataset'=>'vars.trait_catalog','data_columns'=>$this->cols(['code','title']),'table_style'=>'minimal','span'=>2],
        ]);
        return array_merge($common,[
            ['id'=>'all_traits','type'=>'dataset','title'=>'جدول کامل ۷۵ صفت','dataset'=>'vars.traits',
                'data_columns'=>$this->cols(['code','title','self','people','test','type','difference','difference_abs','final']),'table_style'=>'striped','span'=>2],
            ['id'=>'up_traits','type'=>'dataset','title'=>'صفات بالاتر از انتظار تیپی','dataset'=>'vars.growth',
                'data_columns'=>$this->cols(['code','title','test','type','difference']),'span'=>2],
            ['id'=>'down_traits','type'=>'dataset','title'=>'صفات پایین‌تر از انتظار تیپی','dataset'=>'vars.decline',
                'data_columns'=>$this->cols(['code','title','test','type','difference']),'span'=>2],
            ['id'=>'innate_strong','type'=>'dataset','title'=>'قوت‌های فطری تیپ','dataset'=>'vars.innate_strengths',
                'data_columns'=>$this->cols(['code','title','type','innate']),'span'=>2],
            ['id'=>'innate_weak','type'=>'dataset','title'=>'ضعف‌های فطری تیپ','dataset'=>'vars.innate_weaknesses',
                'data_columns'=>$this->cols(['code','title','type','innate']),'span'=>2],
            ['id'=>'composites','type'=>'dataset','title'=>'شاخص‌های ترکیبی','dataset'=>'vars.composites',
                'data_columns'=>$this->cols(['title','value','source_count','status']),'span'=>2],
            ['id'=>'traits_guide','type'=>'dataset','title'=>'راهنمای کد صفات','dataset'=>'vars.trait_catalog',
                'data_columns'=>$this->cols(['code','title']),'span'=>2],
        ]);
    }
    public function down(): void { /* Non-destructive: edited reference tables and report revisions remain intact. */ }
};
