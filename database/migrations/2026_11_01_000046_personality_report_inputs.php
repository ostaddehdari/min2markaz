<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  if(!Schema::hasTable('assessment_report_templates'))return;
  foreach(DB::table('assessment_report_templates')->where('title','like','تحلیل شخصیت‌شناسی من و مردم%')->get() as $record){
   $definition=json_decode($record->definition,true);if(!is_array($definition))continue;
   $keys=array_column($definition['inputs']??[],'key');
   foreach([['personality_type','تیپ شخصیتی'],['type_first','تیپ اول'],['type_second','تیپ دوم'],['type_percent','درصد تیپ']] as [$key,$title]){
    if(!in_array($key,$keys,true))$definition['inputs'][]=['key'=>$key,'label'=>$title,'type'=>'number','required'=>false];
   }
   $definition['personality_source_fields']=['field_personality-type','field_type_darsad'];
   $definition['excel_reference_tables']=['personality_excel_values','personality_excel_formulas'];
   DB::table('assessment_report_templates')->where('id',$record->id)->update(['definition'=>json_encode($definition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'revision'=>$record->revision+1,'updated_at'=>now()]);
  }
 }
 public function down():void {}
};
