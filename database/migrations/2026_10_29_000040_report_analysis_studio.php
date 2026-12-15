<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('report_reference_tables',function(Blueprint $t){
            $t->id();$t->uuid('public_id')->unique();$t->foreignId('centre_id')->constrained()->cascadeOnDelete();
            $t->string('name',41);$t->string('title',150);$t->text('description')->nullable();$t->json('columns');$t->json('rows');
            $t->unsignedInteger('revision')->default(1);$t->foreignId('created_by')->constrained('users')->restrictOnDelete();$t->timestamps();
            $t->unique(['centre_id','name'],'rrt_centre_name');$t->index(['centre_id','updated_at'],'rrt_centre_updated');
        });
        Schema::create('report_reference_table_versions',function(Blueprint $t){
            $t->id();$t->foreignId('reference_table_id')->constrained('report_reference_tables',indexName:'rrtv_table_fk')->cascadeOnDelete();
            $t->unsignedInteger('revision');$t->json('columns');$t->json('rows');$t->string('title',150);$t->timestamp('created_at')->useCurrent();
            $t->unique(['reference_table_id','revision'],'rrtv_table_revision');
        });
    }
    public function down(): void {Schema::dropIfExists('report_reference_table_versions');Schema::dropIfExists('report_reference_tables');}
};
