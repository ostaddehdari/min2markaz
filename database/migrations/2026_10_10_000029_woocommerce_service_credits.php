<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_credit_accounts')) {
            Schema::create('service_credit_accounts', function (Blueprint $table) {
                $table->id();
                $table->uuid('public_id')->unique();
                $table->foreignId('centre_id')->constrained()->cascadeOnDelete();
                $table->foreignId('client_id')->constrained()->cascadeOnDelete();
                $table->foreignId('topic_id')->nullable()->constrained('service_topics')->nullOnDelete();
                $table->string('source', 32);
                $table->text('external_reference');
                $table->char('external_reference_hash', 64);
                $table->unsignedInteger('granted_units');
                $table->unsignedInteger('consumed_units')->default(0);
                $table->string('status', 20)->default('active');
                $table->dateTime('expires_at')->nullable();
                $table->json('metadata')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->unique(['centre_id', 'source', 'external_reference_hash'], 'service_credit_external_unique');
                $table->index(['client_id', 'status', 'expires_at'], 'service_credit_client_status');
                $table->index(['centre_id', 'topic_id', 'status'], 'service_credit_topic_status');
            });
        }

        if (! Schema::hasTable('service_credit_entries')) {
            Schema::create('service_credit_entries', function (Blueprint $table) {
                $table->id();
                $table->uuid('public_id')->unique();
                $table->foreignId('centre_id')->constrained()->cascadeOnDelete();
                $table->foreignId('account_id')->constrained('service_credit_accounts')->restrictOnDelete();
                $table->foreignId('client_id')->constrained()->cascadeOnDelete();
                $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
                $table->string('type', 20);
                $table->integer('signed_units');
                $table->string('idempotency_key', 128);
                $table->text('external_reference')->nullable();
                $table->json('metadata')->nullable();
                $table->dateTime('occurred_at');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->unique(['centre_id', 'idempotency_key'], 'service_credit_entry_idempotency_unique');
                $table->index(['account_id', 'occurred_at'], 'service_credit_entry_account_date');
                $table->index(['client_id', 'occurred_at'], 'service_credit_entry_client_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_credit_entries');
        Schema::dropIfExists('service_credit_accounts');
    }
};
