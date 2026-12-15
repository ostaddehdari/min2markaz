<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
 public function up():void {
  Schema::create('assessment_categories',function(Blueprint $t){$t->id();$t->foreignId('centre_id')->constrained()->cascadeOnDelete();$t->foreignId('parent_id')->nullable()->constrained('assessment_categories')->restrictOnDelete();$t->unsignedBigInteger('parent_key')->default(0);$t->string('name',100);$t->timestamps();$t->unique(['centre_id','parent_key','name'],'assessment_category_siblings');});
  foreach(['assessments','assessment_bundles'] as $table){Schema::table($table,fn(Blueprint $t)=>$t->foreignId('category_id')->nullable()->constrained('assessment_categories')->restrictOnDelete());DB::table($table)->orderBy('id')->chunkById(100,function($rows)use($table){foreach($rows as $row){$id=app(\App\Services\AssessmentCategories::class)->ensure($row->centre_id,$row->category);DB::table($table)->where('id',$row->id)->update(['category_id'=>$id]);}});}
 }
 public function down():void {foreach(['assessments','assessment_bundles'] as $table)Schema::table($table,fn(Blueprint $t)=>$t->dropConstrainedForeignId('category_id'));DB::table('assessment_categories')->update(['parent_id'=>null]);Schema::dropIfExists('assessment_categories');}
};
