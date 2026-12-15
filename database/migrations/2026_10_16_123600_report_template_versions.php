<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {Schema::create('assessment_report_template_versions',function(Blueprint $t){$t->id();$t->foreignId('template_id')->constrained('assessment_report_templates',indexName:'arv_template_fk')->cascadeOnDelete();$t->unsignedInteger('revision');$t->json('definition');$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('created_at')->useCurrent();$t->unique(['template_id','revision'],'arv_template_revision');});}
    public function down(): void {Schema::dropIfExists('assessment_report_template_versions');}
};
