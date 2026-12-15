<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('assessment_report_templates', function(Blueprint $t) {
            $t->id(); $t->uuid('public_id')->unique(); $t->foreignId('centre_id')->constrained()->cascadeOnDelete();
            $t->string('title',200); $t->json('definition'); $t->unsignedInteger('revision')->default(1);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete(); $t->timestamps();
            $t->index(['centre_id','updated_at'],'art_centre_updated');
        });
        Schema::create('assessment_report_documents', function(Blueprint $t) {
            $t->id(); $t->uuid('public_id')->unique(); $t->foreignId('centre_id')->constrained()->cascadeOnDelete();
            $t->foreignId('assessment_report_template_id')->nullable()->constrained('assessment_report_templates', indexName:'ard_template_fk')->nullOnDelete();
            $t->string('title',200); $t->json('snapshot'); $t->char('checksum',64); $t->foreignId('created_by')->constrained('users')->restrictOnDelete(); $t->timestamps();
            $t->index(['centre_id','created_at'],'ard_centre_created');
        });
    }
    public function down(): void { Schema::dropIfExists('assessment_report_documents'); Schema::dropIfExists('assessment_report_templates'); }
};
