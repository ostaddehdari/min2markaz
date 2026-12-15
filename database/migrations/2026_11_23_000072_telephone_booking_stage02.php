<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('branch_integrations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('centre_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained('centre_branches')->cascadeOnDelete();
            $t->string('category', 20);
            $t->string('driver', 40);
            $t->boolean('is_active')->default(false);
            $t->json('settings')->nullable();
            $t->text('secret_payload')->nullable();
            $t->timestamps();
            $t->unique(['branch_id', 'category']);
            $t->index(['centre_id', 'branch_id', 'is_active']);
        });
        Schema::create('telephone_payment_attempts', function (Blueprint $t) {
            $t->id(); $t->uuid('public_id')->unique();
            $t->foreignId('centre_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained('centre_branches');
            $t->foreignId('intent_id')->unique()->constrained('commerce_booking_intents');
            $t->foreignId('appointment_id')->constrained('appointments');
            $t->foreignId('integration_id')->constrained('branch_integrations');
            $t->string('gateway', 40); $t->string('status', 30)->default('created')->index();
            $t->unsignedBigInteger('amount_rial');
            $t->text('merchant_snapshot');
            $t->string('authority', 200)->nullable()->unique();
            $t->string('bank_reference', 160)->nullable();
            $t->foreignId('payment_transaction_id')->nullable()->constrained('payment_transactions');
            $t->string('return_url', 1000);
            $t->timestamp('callback_seen_at')->nullable();
            $t->unsignedTinyInteger('verify_attempts')->default(0);
            $t->timestamp('verified_at')->nullable();
            $t->string('last_error', 300)->nullable();
            $t->timestamps();
            $t->index(['status', 'verified_at']);
            $t->unique(['integration_id', 'bank_reference']);
        });
        Schema::table('sms_messages', function (Blueprint $t) {
            $t->foreignId('branch_id')->nullable()->after('centre_id')->constrained('centre_branches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sms_messages', fn (Blueprint $t) => $t->dropConstrainedForeignId('branch_id'));
        Schema::dropIfExists('telephone_payment_attempts');
        Schema::dropIfExists('branch_integrations');
    }
};
