<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};
use App\Services\PersonalityReportStudio448;

/** 0.44.8: expose weight in the 75-trait reference table, publish designer variables, and redesign short/detailed layouts. */
return new class extends Migration {
    private function cols(array $keys): array {
        return array_map(fn($k)=>['key'=>$k,'title'=>match($k){
            'field'=>'عنوان','value'=>'مقدار',
            'code'=>'کد','trait_number'=>'شماره صفت','title'=>'عنوان صفت','weight'=>'ضریب','test'=>'نمره تست','type'=>'ارزش تیپی','difference'=>'اختلاف','difference_abs'=>'قدر مطلق اختلاف',
            'final'=>'نمره نهایی','self'=>'من','people'=>'مردم','state'=>'وضعیت','innate'=>'فطری','source_count'=>'تعداد مؤلفه', 'status'=>'وضعیت محاسبه',
            'metric'=>'شاخص', default=>$k}], $keys);
    }

    private function blocks(string $format): array {
        $common=[
            ['id'=>'report_title','type'=>'text','title'=>'باسمه تعالی','text'=>'گزارش شخصیت‌شناسی من و مردم — مرجع اکسل','span'=>2],
            ['id'=>'identity_table','type'=>'dataset','title'=>'مشخصات و خلاصه گزارش','dataset'=>'vars.summary_rows','data_columns'=>$this->cols(['field','value']),'table_style'=>'minimal','span'=>2],
            ['id'=>'self_score','type'=>'card','title'=>'نمره من','value_path'=>'vars.self_score','card_style'=>'compact','tone'=>'blue','span'=>1],
            ['id'=>'people_score','type'=>'card','title'=>'نمره مردم','value_path'=>'vars.people_score','card_style'=>'compact','tone'=>'green','span'=>1],
            ['id'=>'type_summary','type'=>'text','title'=>'تیپ و درصد','text'=>'تیپ: {{ vars.type_pair }} | اصلی: {{ vars.main_type_name }} ({{ vars.main_percent }}٪) | فرعی: {{ vars.secondary_type_name }} ({{ vars.secondary_percent }}٪)','span'=>2],
        ];
        if ($format==='short') {
            return array_merge($common,[
                ['id'=>'comparison_matrix','type'=>'matrix','title'=>'جدول مقایسه با پاسخ مزاجی','dataset'=>'vars.short_matrix','matrix_row'=>'metric','matrix_row_title'=>'شاخص','matrix_column'=>'trait_code','matrix_value'=>'value','aggregate'=>'avg','totals'=>false,'span'=>2],
                ['id'=>'important_table','type'=>'dataset','title'=>'صفات دارای اختلاف مهم','dataset'=>'vars.short_grid','data_columns'=>$this->cols(['code','title','weight','test','type','difference']),'table_style'=>'minimal','span'=>2],
            ]);
        }
        return array_merge($common,[
            ['id'=>'all_traits','type'=>'dataset','title'=>'جدول کامل ۷۵ صفت','dataset'=>'vars.traits','data_columns'=>$this->cols(['code','trait_number','title','weight','self','people','test','type','difference','difference_abs','final']),'table_style'=>'striped','span'=>2],
            ['id'=>'composites','type'=>'dataset','title'=>'شاخص‌های ترکیبی','dataset'=>'vars.composites','data_columns'=>$this->cols(['title','value','source_count','status']),'span'=>2],
            ['id'=>'trait_guide','type'=>'dataset','title'=>'راهنمای کد و ضریب صفات','dataset'=>'vars.weight_catalog','data_columns'=>$this->cols(['trait_number','code','title','weight']),'span'=>2],
        ]);
    }

    public function up(): void
    {
        if (!Schema::hasTable('report_reference_tables') || !Schema::hasTable('assessment_report_templates') || !Schema::hasTable('centres')) return;
        $source=json_decode(file_get_contents(resource_path('personality/man_mardom_two_reference_tables_with_weights_v0447.json')), true, 512, JSON_THROW_ON_ERROR);
        $script=file_get_contents(resource_path('personality/personality_main_0448.script'));
        app(\App\Services\ReportScript::class)->compile($script);
        $weights=[];
        foreach (($source['tables']['personality_traits_75'] ?? []) as $row) $weights[(int)($row['trait_number']??0)] = (int)($row['weight']??0);
        foreach (DB::table('centres')->pluck('id') as $centreId) {
            DB::transaction(function() use ($centreId,$weights,$script) {
                $table=DB::table('report_reference_tables')->where('centre_id',$centreId)->where('name','mm_traits_75')->lockForUpdate()->first();
                if ($table) {
                    $columns=json_decode($table->columns,true) ?: [];
                    $hasWeight=false; foreach($columns as $col) if(($col['key']??'')==='weight') {$hasWeight=true; break;}
                    if (!$hasWeight) {
                        $new=[];
                        foreach($columns as $col){
                            $new[]=$col;
                            if(($col['key']??'')==='trait_number') $new[]=['key'=>'weight','title'=>'ضریب اهمیت','type'=>'number'];
                        }
                        $columns=$new;
                    }
                    $rows=json_decode($table->rows,true) ?: [];
                    usort($rows, fn($a,$b)=>(int)($a['trait_number']??0)<=>(int)($b['trait_number']??0));
                    foreach($rows as &$row){$n=(int)($row['trait_number']??0); $row['weight']=$weights[$n] ?? ($row['weight'] ?? 0);} unset($row);
                    DB::table('report_reference_tables')->where('id',$table->id)->update([
                        'columns'=>json_encode($columns,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                        'rows'=>json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                        'revision'=>$table->revision + 1,
                        'updated_at'=>now(),
                    ]);
                    if (Schema::hasTable('report_reference_table_versions')) {
                        DB::table('report_reference_table_versions')->insert([
                            'reference_table_id'=>$table->id,'revision'=>$table->revision + 1,'title'=>$table->title,
                            'columns'=>json_encode($columns,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                            'rows'=>json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                            'created_at'=>now(),
                        ]);
                    }
                }

                foreach (['a78e55e4-fe29-47bc-b532-db4080ccc713'=>'short','5f2de3f4-504b-483f-a91c-648822dd17ca'=>'detailed'] as $publicId=>$format) {
                    $template=DB::table('assessment_report_templates')->where('centre_id',$centreId)->where('public_id',$publicId)->lockForUpdate()->first();
                    if(!$template) continue;
                    $definition=json_decode($template->definition,true) ?: [];
                    $tables=[];
                    foreach (($definition['data_tables'] ?? []) as $t) {
                        if (($t['name'] ?? '')==='mm_traits_75') {
                            $t['columns']=json_decode(DB::table('report_reference_tables')->where('centre_id',$centreId)->where('name','mm_traits_75')->value('columns') ?? '[]',true);
                            $t['rows']=json_decode(DB::table('report_reference_tables')->where('centre_id',$centreId)->where('name','mm_traits_75')->value('rows') ?? '[]',true);
                        }
                        if (in_array($t['name'] ?? '', ['mm_traits_75','mm_temperament_codes'], true)) $tables[]=$t;
                    }
                    $definition['data_tables']=$tables;
                    $definition['personality_engine']=array_merge($definition['personality_engine'] ?? [], ['studio'=>'0.44.8','engine'=>'PersonalityExcelEngine437','format'=>$format,'reference_tables'=>['mm_traits_75','mm_temperament_codes']]);
                    $definition['script']=$script;
                    $definition['published_variables']=PersonalityReportStudio448::publishedVariables();
                    $definition['blocks']=$this->blocks($format);
                    $definition['page']=$definition['page'] ?? ['size'=>'A4','orientation'=>$format==='short'?'landscape':'portrait','margin'=>12,'font_size'=>11,'accent'=>'#23334e'];
                    $definition['page']['orientation']=$format==='short'?'landscape':'portrait';
                    $new=json_encode($definition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
                    if (Schema::hasTable('assessment_report_template_versions')) {
                        DB::table('assessment_report_template_versions')->insertOrIgnore([
                            'template_id'=>$template->id,'revision'=>$template->revision,'definition'=>$template->definition,'created_by'=>$template->created_by,'created_at'=>now(),
                        ]);
                    }
                    DB::table('assessment_report_templates')->where('id',$template->id)->update(['definition'=>$new,'revision'=>$template->revision+1,'updated_at'=>now()]);
                    if (Schema::hasTable('assessment_report_template_versions')) {
                        DB::table('assessment_report_template_versions')->insertOrIgnore([
                            'template_id'=>$template->id,'revision'=>$template->revision+1,'definition'=>$new,'created_by'=>$template->created_by,'created_at'=>now(),
                        ]);
                    }
                }
            });
        }
    }

    public function down(): void { /* non-destructive */ }
};
