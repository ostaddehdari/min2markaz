<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('centre_id')->constrained()->cascadeOnDelete();
            $table->string('code', 80);
            $table->string('title', 200);
            $table->string('category', 100)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->softDeletes();
            $table->unique(['centre_id', 'code'], 'assessment_centre_code_unique');
            $table->index(['centre_id', 'status'], 'assessment_centre_status');
        });

        Schema::create('assessment_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('status', 20)->default('draft');
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('estimated_minutes')->nullable();
            $table->string('scoring_method', 24)->default('sum');
            $table->decimal('minimum_score', 10, 2)->nullable();
            $table->decimal('maximum_score', 10, 2)->nullable();
            $table->json('interpretation_rules')->nullable();
            $table->char('content_checksum', 64)->nullable();
            $table->dateTime('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unique(['assessment_id', 'version_number'], 'assessment_version_unique');
            $table->index(['assessment_id', 'status'], 'assessment_version_status');
        });

        Schema::table('assessments', function (Blueprint $table) {
            $table->foreign('current_version_id', 'assessment_current_version_fk')
                ->references('id')->on('assessment_versions')->nullOnDelete();
        });

        Schema::create('assessment_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_version_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('instructions')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['assessment_version_id', 'sort_order'], 'assessment_section_order');
        });

        Schema::create('assessment_questions', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('assessment_section_id')->constrained()->cascadeOnDelete();
            $table->text('prompt');
            $table->string('type', 24);
            $table->boolean('is_required')->default(true);
            $table->decimal('weight', 8, 2)->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('settings')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['assessment_section_id', 'sort_order'], 'assessment_question_order');
        });

        Schema::create('assessment_question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_question_id')->constrained()->cascadeOnDelete();
            $table->string('label', 500);
            $table->string('value', 160);
            $table->decimal('score', 10, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['assessment_question_id', 'sort_order'], 'assessment_option_order');
        });

        $managerId = DB::table('roles')->where('slug', 'manager')->value('id');
        $permissionIds = DB::table('permissions')->whereIn('slug', ['tests.view', 'tests.manage'])->pluck('id');
        foreach ($permissionIds as $permissionId) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $managerId, 'permission_id' => $permissionId]);
        }
    }

    public function down(): void
    {
        $managerId = DB::table('roles')->where('slug', 'manager')->value('id');
        $permissionIds = DB::table('permissions')->whereIn('slug', ['tests.view', 'tests.manage'])->pluck('id');
        DB::table('permission_role')->where('role_id', $managerId)->whereIn('permission_id', $permissionIds)->delete();

        Schema::table('assessments', function (Blueprint $table) {
            $table->dropForeign('assessment_current_version_fk');
        });
        Schema::dropIfExists('assessment_question_options');
        Schema::dropIfExists('assessment_questions');
        Schema::dropIfExists('assessment_sections');
        Schema::dropIfExists('assessment_versions');
        Schema::dropIfExists('assessments');
    }
};
