<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_profiles', function (Blueprint $table) {
            $table->string('public_slug', 160)->nullable()->unique()->after('user_id');
            $table->string('public_title', 190)->nullable()->after('job_title');
            $table->string('short_bio', 500)->nullable()->after('public_title');
            $table->text('biography')->nullable()->after('short_bio');
            $table->text('education')->nullable()->after('biography');
            $table->text('experience')->nullable()->after('education');
            $table->text('therapeutic_approach')->nullable()->after('experience');
            $table->json('languages')->nullable()->after('therapeutic_approach');
            $table->json('audiences')->nullable()->after('languages');
            $table->json('session_modes')->nullable()->after('audiences');
            $table->string('intro_video_url', 500)->nullable()->after('session_modes');
            $table->text('booking_notice')->nullable()->after('intro_video_url');
            $table->boolean('is_public')->default(false)->index()->after('booking_notice');
            $table->boolean('is_featured')->default(false)->index()->after('is_public');
            $table->unsignedInteger('public_sort_order')->default(100)->after('is_featured');
        });

        DB::table('staff_profiles')->orderBy('id')->each(function ($profile) {
            DB::table('staff_profiles')->where('id', $profile->id)->update(['public_slug' => 'counselor-'.$profile->user_id]);
        });

        Schema::create('commerce_booking_intents', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('centre_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('appointment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('slot_id')->constrained('appointment_slots')->restrictOnDelete();
            $table->string('wordpress_user_id', 120);
            $table->string('status', 24)->default('pending')->index();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3)->default('IRR');
            $table->string('external_order_id', 120)->nullable();
            $table->char('external_order_hash', 64)->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->json('metadata')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unique(['centre_id', 'external_order_hash'], 'booking_intent_external_order_unique');
            $table->index(['centre_id', 'status', 'expires_at'], 'booking_intent_expiry');
            $table->index(['wordpress_user_id', 'status'], 'booking_intent_wp_user');
        });

        Schema::create('assessment_assignments', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('centre_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_id')->constrained()->restrictOnDelete();
            $table->foreignId('assessment_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('source', 32)->default('woocommerce');
            $table->text('external_reference');
            $table->char('external_reference_hash', 64);
            $table->string('status', 24)->default('not_started')->index();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->decimal('score', 10, 2)->nullable();
            $table->string('result_label', 300)->nullable();
            $table->json('result_payload')->nullable();
            $table->json('metadata')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unique(['centre_id', 'source', 'external_reference_hash'], 'assessment_assignment_external_unique');
            $table->index(['client_id', 'status', 'expires_at'], 'assessment_assignment_client_status');
        });

        Schema::create('assessment_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_question_id')->constrained()->restrictOnDelete();
            $table->json('answer');
            $table->decimal('awarded_score', 10, 2)->nullable();
            $table->dateTime('answered_at');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unique(['assessment_assignment_id', 'assessment_question_id'], 'assessment_response_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_responses');
        Schema::dropIfExists('assessment_assignments');
        Schema::dropIfExists('commerce_booking_intents');
        Schema::table('staff_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'public_slug', 'public_title', 'short_bio', 'biography', 'education', 'experience',
                'therapeutic_approach', 'languages', 'audiences', 'session_modes', 'intro_video_url',
                'booking_notice', 'is_public', 'is_featured', 'public_sort_order',
            ]);
        });
    }
};
