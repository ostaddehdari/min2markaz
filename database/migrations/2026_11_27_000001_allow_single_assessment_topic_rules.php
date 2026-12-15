<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('topic_assessment_delivery_rules', function (Blueprint $table) {
            $table->unsignedBigInteger('assessment_bundle_id')->nullable()->change();
            $table->foreignId('assessment_id')->nullable()->after('assessment_bundle_id')
                ->constrained('assessments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Keep the single-test rules and the nullable bundle column; reverting would lose data.
    }
};
