<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
return new class extends Migration {
 public function up():void {
  if(!Schema::hasTable('report_reference_tables')||!Schema::hasTable('users'))return;
  $centres=DB::table('assessments')->whereIn('code',['GF-PERSONALITY-SELF','GF-PERSONALITY-OTHERS'])->distinct()->pluck('centre_id');
  $rows=json_decode(file_get_contents(resource_path('personality/excel_values.json')),true)?:[];
  $formulas=json_decode(file_get_contents(resource_path('personality/excel_dimension_formulas.json')),true)?:[];
  $definitions=[
   ['personality_excel_values','جدول ارزش صفات — خروجی نمونه اکسل',[['key'=>'trait_no','title'=>'شماره','type'=>'number'],['key'=>'trait','title'=>'صفت','type'=>'text'],['key'=>'excel_value','title'=>'مقدار نمونه','type'=>'number'],['key'=>'source','title'=>'سلول اکسل','type'=>'text']],array_map(fn($r)=>['trait_no'=>$r['index'],'trait'=>$r['trait'],'excel_value'=>$r['excel_value'],'source'=>$r['source_cell']],$rows)],
   ['personality_excel_formulas','جدول فرمول‌های صفات — مرجع اکسل',[['key'=>'trait','title'=>'صفت','type'=>'text'],['key'=>'column','title'=>'ستون','type'=>'text'],['key'=>'stage','title'=>'ردیف','type'=>'number'],['key'=>'formula','title'=>'فرمول','type'=>'text']],array_map(fn($r)=>['trait'=>$r['trait'],'column'=>$r['column'],'stage'=>$r['stage'],'formula'=>$r['formula']??''],array_slice($formulas,0,1900))]
  ];
  foreach($centres as $centreId){$owner=DB::table('users')->where('centre_id',$centreId)->whereIn('role',['super_admin','manager'])->value('id');if(!$owner)continue;
   foreach($definitions as [$name,$title,$cols,$data]){
    if(DB::table('report_reference_tables')->where('centre_id',$centreId)->where('name',$name)->exists())continue;
    $id=DB::table('report_reference_tables')->insertGetId(['public_id'=>(string)Str::uuid(),'centre_id'=>$centreId,'name'=>$name,'title'=>$title,'description'=>'استخراج مستند از est.xlsx؛ مقدار نمونه نه هنجار و نه امتیاز خودکار فرد','columns'=>json_encode($cols,JSON_UNESCAPED_UNICODE),'rows'=>json_encode($data,JSON_UNESCAPED_UNICODE),'revision'=>1,'created_by'=>$owner,'created_at'=>now(),'updated_at'=>now()]);
    DB::table('report_reference_table_versions')->insert(['reference_table_id'=>$id,'revision'=>1,'title'=>$title,'columns'=>json_encode($cols,JSON_UNESCAPED_UNICODE),'rows'=>json_encode($data,JSON_UNESCAPED_UNICODE),'created_at'=>now()]);
   }
  }
 }
 public function down():void {/* preserve user edits */}
};
