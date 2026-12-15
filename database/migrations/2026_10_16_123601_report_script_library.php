<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('report_script_library',function(Blueprint $t){$t->id();$t->uuid('public_id')->unique();$t->foreignId('centre_id')->constrained()->cascadeOnDelete();$t->string('title',150);$t->text('description')->nullable();$t->text('code');$t->unsignedInteger('revision')->default(1);$t->foreignId('created_by')->constrained('users')->restrictOnDelete();$t->timestamps();$t->index(['centre_id','updated_at'],'rsl_centre_updated');});
        Schema::create('report_script_versions',function(Blueprint $t){$t->id();$t->foreignId('script_id')->constrained('report_script_library',indexName:'rsv_script_fk')->cascadeOnDelete();$t->unsignedInteger('revision');$t->text('code');$t->string('title',150);$t->timestamp('created_at')->useCurrent();$t->unique(['script_id','revision'],'rsv_script_revision');});
    }
    public function down(): void {Schema::dropIfExists('report_script_versions');Schema::dropIfExists('report_script_library');}
};
