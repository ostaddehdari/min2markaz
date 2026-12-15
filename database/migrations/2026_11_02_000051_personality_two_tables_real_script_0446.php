<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;
use App\Services\PersonalityReportStudio446;

/** 0.44.6: replace legacy person/people report table attachments with two consolidated library tables.
 * Existing report documents and historical template definitions are not rewritten.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('centres') || !Schema::hasTable('report_reference_tables') || !Schema::hasTable('assessment_report_templates') || !Schema::hasTable('users')) return;
        $source=json_decode(file_get_contents(resource_path('personality/man_mardom_two_reference_tables.json')),true,512,JSON_THROW_ON_ERROR);
        $script=file_get_contents(resource_path('personality/personality_main_0446.script'));
        app(\App\Services\ReportScript::class)->compile($script);
        foreach(DB::table('centres')->pluck('id') as $centreId) {
            $owner=DB::table('users')->where('centre_id',$centreId)->orderBy('id')->value('id')
                ?:DB::table('users')->orderBy('id')->value('id');
            if(!$owner)continue;
            DB::transaction(function() use($centreId,$owner,$source,$script) {
                $library=[];
                foreach(['mm_traits_75'=>['personality_traits_75','من و مردم — مرجع ۷۵ صفت'],
                         'mm_temperament_codes'=>['temperament_codes','من و مردم — کد چهار مزاج']] as $name=>[$key,$title]) {
                    $rows=$source['tables'][$key];
                    $columns=$name==='mm_traits_75' ? [
                        ['key'=>'trait_number','title'=>'شماره صفت','type'=>'number','unique'=>true],
                        ['key'=>'trait_name','title'=>'نام صفت','type'=>'text'],
                        ['key'=>'display_name','title'=>'نام نمایشی','type'=>'text'],
                        ['key'=>'error_check_question_ids','title'=>'شماره پاسخ‌های خطایابی','type'=>'json'],
                        ['key'=>'priority_1','title'=>'اولویت ۱ مزاج','type'=>'number'],
                        ['key'=>'priority_2','title'=>'اولویت ۲ مزاج','type'=>'number'],
                        ['key'=>'priority_3','title'=>'اولویت ۳ مزاج','type'=>'number'],
                        ['key'=>'priority_4','title'=>'اولویت ۴ مزاج','type'=>'number'],
                        ['key'=>'meta','title'=>'نگاشت فنی برای محاسبات دقیق','type'=>'json'],
                    ] : [
                        ['key'=>'type_code','title'=>'کد مزاج','type'=>'number','unique'=>true],
                        ['key'=>'name','title'=>'نام مزاج','type'=>'text'],
                    ];
                    $row=DB::table('report_reference_tables')->where('centre_id',$centreId)->where('name',$name)->first();
                    if(!$row){
                        $id=DB::table('report_reference_tables')->insertGetId([
                            'public_id'=>(string)Str::uuid(),'centre_id'=>$centreId,'name'=>$name,'title'=>$title,
                            'description'=>'مرجع مشترک و قابل ویرایش دو گزارش؛ اطلاعات مبنا از JSON استخراجی اکسل.',
                            'columns'=>json_encode($columns,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                            'rows'=>json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                            'revision'=>1,'created_by'=>$owner,'created_at'=>now(),'updated_at'=>now(),
                        ]);
                        if(Schema::hasTable('report_reference_table_versions'))DB::table('report_reference_table_versions')->insert([
                            'reference_table_id'=>$id,'revision'=>1,'title'=>$title,
                            'columns'=>json_encode($columns,JSON_UNESCAPED_UNICODE),'rows'=>json_encode($rows,JSON_UNESCAPED_UNICODE),
                            'created_at'=>now(),
                        ]);
                        $row=DB::table('report_reference_tables')->where('id',$id)->first();
                    }
                    // A manually edited existing consolidated table wins over reimporting source data.
                    $library[$name]=[
                        'name'=>$name,'title'=>$row->title,'description'=>$row->description,
                        'columns'=>json_decode($row->columns,true),'rows'=>json_decode($row->rows,true),
                        'library_id'=>$row->public_id,'library_revision'=>$row->revision,
                    ];
                }
                foreach(['a78e55e4-fe29-47bc-b532-db4080ccc713'=>'short',
                         '5f2de3f4-504b-483f-a91c-648822dd17ca'=>'detailed'] as $publicId=>$format){
                    $template=DB::table('assessment_report_templates')->where('centre_id',$centreId)->where('public_id',$publicId)->first();
                    if(!$template)continue;
                    $definition=json_decode($template->definition,true) ?: [];
                    if(Schema::hasTable('assessment_report_template_versions'))DB::table('assessment_report_template_versions')->insertOrIgnore([
                        'template_id'=>$template->id,'revision'=>$template->revision,'definition'=>$template->definition,
                        'created_by'=>$owner,'created_at'=>now(),
                    ]);
                    $definition['data_tables']=array_values($library);
                    $definition['relations']=[];
                    $definition['personality_engine']=array_merge($definition['personality_engine']??[],[
                        'studio'=>'0.44.6','engine'=>'PersonalityExcelEngine437','format'=>$format,
                        'reference_tables'=>array_keys($library),
                    ]);
                    // The script is visible and executable in tab 03; formulas no longer live in hidden metadata.
                    $definition['script']=$script;
                    unset($definition['personality_formulas'],$definition['excel_reference_tables']);
                    $definition['published_variables']=PersonalityReportStudio446::publishedVariables();
                    $definition['inputs']=$definition['inputs']??[];
                    $definition['audience']=$definition['audience']??[];
                    $definition['blocks']=$definition['blocks']??[];
                    $new=json_encode($definition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
                    DB::table('assessment_report_templates')->where('id',$template->id)->update([
                        'definition'=>$new,'revision'=>$template->revision+1,'updated_at'=>now(),
                    ]);
                    if(Schema::hasTable('assessment_report_template_versions'))DB::table('assessment_report_template_versions')->insertOrIgnore([
                        'template_id'=>$template->id,'revision'=>$template->revision+1,'definition'=>$new,
                        'created_by'=>$owner,'created_at'=>now(),
                    ]);
                }
                // Remove ONLY imported legacy tables for the personality system. Unrelated report templates
                // may still refer to a library table; keep that dependency rather than breaking their reports.
                $obsolete=DB::table('report_reference_tables')->where('centre_id',$centreId)
                    ->where(function($q){$q->where('name','like','mm_%')
                        ->orWhere('name','like','personality_%')
                        ->orWhere('name','like','man_mardom_%');})
                    ->whereNotIn('name',['mm_traits_75','mm_temperament_codes'])->get();
                $others=DB::table('assessment_report_templates')->where('centre_id',$centreId)
                    ->whereNotIn('public_id',['a78e55e4-fe29-47bc-b532-db4080ccc713',
                         '5f2de3f4-504b-483f-a91c-648822dd17ca'])->pluck('definition')->all();
                foreach($obsolete as $item){
                    $isReferenced=false;
                    foreach($others as $d){
                        $decoded=json_decode($d,true)??[];
                        foreach(($decoded['data_tables']??[]) as $table)if(($table['name']??null)===$item->name){$isReferenced=true;break 2;}
                    }
                    if(!$isReferenced)DB::table('report_reference_tables')->where('id',$item->id)->delete();
                }
            });
        }
    }
    public function down(): void { /* Historical report snapshots and edits must remain recoverable. */ }
};
