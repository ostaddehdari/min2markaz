<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('assessment_public_links')) {
            Schema::create('assessment_public_links', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('centre_id')->index();
                $t->unsignedBigInteger('assignment_id')->unique();
                $t->char('token_hash',64)->unique();
                $t->text('encrypted_token');
                $t->timestamp('revoked_at')->nullable();
                $t->timestamps();
            });
        }
        if (Schema::hasTable('sms_messages') && !Schema::hasColumn('sms_messages','delivery_driver')) {
            Schema::table('sms_messages', fn (Blueprint $t) => $t->string('delivery_driver',70)->nullable()->after('status'));
        }
        if (!Schema::hasTable('topic_assessment_delivery_rules')) {
            Schema::create('topic_assessment_delivery_rules', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('centre_id')->index();
                $t->unsignedBigInteger('topic_id')->unique();
                $t->unsignedBigInteger('assessment_bundle_id');
                $t->boolean('auto_assign')->default(false);
                $t->string('delivery_mode',12)->default('all'); // all or first
                $t->boolean('include_second_client')->default(true);
                $t->timestamps();
            });
        }
    }
    public function down(): void {
        // Preserve public links and records on rollback; no destructive data removal.
    }
};
