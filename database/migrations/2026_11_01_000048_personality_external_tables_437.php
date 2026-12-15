<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Support\Str;
return new class extends Migration {
 public function up(): void {
  if(!Schema::hasTable('centres')||!Schema::hasTable('report_reference_tables')||!Schema::hasTable('report_reference_table_versions'))return;
  $data=json_decode(file_get_contents(resource_path('personality/man_mardom_external_tables.json')),true,512,JSON_THROW_ON_ERROR);
  foreach(DB::table('centres')->pluck('id') as $centre){
   $owner=DB::table('users')->where('centre_id',$centre)->orderBy('id')->value('id')?:DB::table('users')->orderBy('id')->value('id');if(!$owner)continue;
   foreach($data['tables'] as $key=>$rows){
    if(!is_array($rows)||array_is_list($rows)===false)$rows=[['config'=>json_encode($rows,JSON_UNESCAPED_UNICODE)]];
    if(!$rows)continue;
    $columns=[];foreach(array_keys($rows[0]) as $field)$columns[]=['key'=>$field,'title'=>$field,'type'=>'json'];
    foreach(array_chunk($rows,300) as $idx=>$chunk){
     $name='man_mardom_'.$key.(count($rows)>300?'_'.($idx+1):'');
     if(DB::table('report_reference_tables')->where('centre_id',$centre)->where('name',$name)->exists())continue;
     $title='من و مردم — '.$key.(count($rows)>300?' بخش '.($idx+1):'');
     $encodedRows=json_encode($chunk,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);$encodedColumns=json_encode($columns,JSON_UNESCAPED_UNICODE);
     $id=DB::table('report_reference_tables')->insertGetId(['public_id'=>(string)Str::uuid(),'centre_id'=>$centre,'name'=>$name,'title'=>$title,'description'=>'مقادیر مرجع استخراج‌شده از فایل JSON من و مردم؛ قابل استفاده در محاسبات دو گزارش','columns'=>$encodedColumns,'rows'=>$encodedRows,'revision'=>1,'created_by'=>$owner,'created_at'=>now(),'updated_at'=>now()]);
     DB::table('report_reference_table_versions')->insert(['reference_table_id'=>$id,'revision'=>1,'title'=>$title,'columns'=>$encodedColumns,'rows'=>$encodedRows,'created_at'=>now()]);
    }
   }
  }
 }
 public function down(): void {} // Reference tables may have been edited by an administrator.
};
