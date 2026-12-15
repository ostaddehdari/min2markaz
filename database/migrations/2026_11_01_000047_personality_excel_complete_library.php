<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Support\Str;
return new class extends Migration {
 public function up():void {
  if(!Schema::hasTable('centres')||!Schema::hasTable('users')||!Schema::hasTable('report_reference_tables'))return;
  $v=json_decode(file_get_contents(resource_path('personality/excel_values.json')),true)?:[];
  $f=json_decode(file_get_contents(resource_path('personality/excel_formula_library.json')),true)?:[];
  $d=json_decode(file_get_contents(resource_path('personality/excel_dimension_formulas.json')),true)?:[];
  $map=json_decode(file_get_contents(resource_path('personality/excel_input_map_unverified.json')),true)?:[];
  $defs=[];
  $defs[]=['personality_excel_values','صفات شخصیتی — جدول ارزش اکسل',
   [['key'=>'trait_no','title'=>'شماره','type'=>'number'],['key'=>'trait','title'=>'عنوان صفت','type'=>'text'],['key'=>'excel_value','title'=>'خروجی نمونه اکسل','type'=>'number'],['key'=>'source','title'=>'آدرس سلول','type'=>'text']],
   array_map(fn($r)=>['trait_no'=>$r['index'],'trait'=>$r['trait'],'excel_value'=>$r['excel_value'],'source'=>$r['source_cell']],$v)];
  $defs[]=['personality_dimension_formulas','محاسبات میانی ۴۵۰ فرمول اکسل',
   [['key'=>'trait','title'=>'شاخص','type'=>'text'],['key'=>'column','title'=>'ستون','type'=>'text'],['key'=>'stage','title'=>'ردیف','type'=>'number'],['key'=>'formula','title'=>'فرمول اکسل','type'=>'text']],
   array_map(fn($r)=>['trait'=>$r['trait'],'column'=>$r['column'],'stage'=>$r['stage'],'formula'=>$r['formula']??''],$d)];
  $defs[]=['personality_input_mapping','ورودی‌های شیت اکسل — نیازمند اتصال شناسه سؤال',
   [['key'=>'sheet','title'=>'شیت','type'=>'text'],['key'=>'cell','title'=>'سلول','type'=>'text'],['key'=>'value','title'=>'مقدار نمونه','type'=>'json'],['key'=>'question_id','title'=>'شناسه سؤال','type'=>'text'],['key'=>'assessment_code','title'=>'کد آزمون','type'=>'text']],
   array_map(fn($r)=>['sheet'=>$r['sheet'],'cell'=>$r['cell'],'value'=>$r['value'],'question_id'=>$r['question_id'],'assessment_code'=>$r['assessment_code']],$map)];
  foreach(array_chunk($f,500) as $i=>$part) $defs[]=[sprintf('personality_excel_formula_%02d',$i+1),sprintf('فرمول‌های اکسل — بخش %02d',$i+1),
   [['key'=>'sheet','title'=>'شیت','type'=>'text'],['key'=>'cell','title'=>'سلول','type'=>'text'],['key'=>'formula','title'=>'فرمول اصلی','type'=>'text'],['key'=>'cached','title'=>'مقدار ذخیره‌شده نمونه','type'=>'json']],
   array_map(fn($r)=>['sheet'=>$r['sheet'],'cell'=>$r['cell'],'formula'=>$r['formula'],'cached'=>$r['cached']],$part)];
  foreach(DB::table('centres')->pluck('id') as $centre) {
   $owner=DB::table('users')->where('centre_id',$centre)->whereNull('deleted_at')->orderBy('id')->value('id');
   if(!$owner)$owner=DB::table('users')->whereNull('deleted_at')->orderBy('id')->value('id');
   if(!$owner)continue;
   foreach($defs as [$name,$title,$columns,$rows]){
    if(DB::table('report_reference_tables')->where('centre_id',$centre)->where('name',$name)->exists())continue;
    $id=DB::table('report_reference_tables')->insertGetId(['public_id'=>(string)Str::uuid(),'centre_id'=>$centre,'name'=>$name,'title'=>$title,'description'=>'مرجع مستند از اکسل؛ داده‌های ذخیره‌شده نمونه هستند و به کاربران جدید نسبت داده نمی‌شوند.','columns'=>json_encode($columns,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),'rows'=>json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),'revision'=>1,'created_by'=>$owner,'created_at'=>now(),'updated_at'=>now()]);
    DB::table('report_reference_table_versions')->insert(['reference_table_id'=>$id,'revision'=>1,'title'=>$title,'columns'=>json_encode($columns,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),'rows'=>json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),'created_at'=>now()]);
   }
   if(Schema::hasTable('report_script_library')){
    $title='مقایسه شخصیت من و مردم — محاسبه فاصله و میانگین';
    if(!DB::table('report_script_library')->where('centre_id',$centre)->where('title',$title)->exists()){
     $code=file_get_contents(resource_path('personality/personality_comparison.script'));
     $id=DB::table('report_script_library')->insertGetId(['public_id'=>(string)Str::uuid(),'centre_id'=>$centre,'title'=>$title,'description'=>'اسکریپت قابل ویرایش؛ نیازمند امتیازهای واقعی آزمون من و مردم','code'=>$code,'revision'=>1,'created_by'=>$owner,'created_at'=>now(),'updated_at'=>now()]);
     DB::table('report_script_versions')->insert(['script_id'=>$id,'revision'=>1,'title'=>$title,'code'=>$code,'created_at'=>now()]);
    }
   }
  }
 }
 public function down():void {} // User-editable imported records are not deleted.
};
