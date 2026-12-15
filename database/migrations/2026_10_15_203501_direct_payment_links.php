<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {Schema::create('direct_payment_links',function(Blueprint $t){$t->id();$t->uuid('public_id')->unique();$t->foreignId('centre_id')->constrained();$t->foreignId('appointment_id')->constrained();$t->foreignId('created_by')->constrained('users');$t->string('gateway',20);$t->string('status',24)->default('created');$t->unsignedBigInteger('amount');$t->string('currency',8);$t->unsignedBigInteger('amount_rial');$t->string('authority',200)->nullable();$t->string('bank_reference',160)->nullable();$t->foreignId('payment_transaction_id')->nullable()->constrained('payment_transactions');$t->timestamp('expires_at');$t->timestamp('verified_at')->nullable();$t->string('last_error',500)->nullable();$t->timestamps();$t->unique(['gateway','authority'],'dpl_gateway_authority');$t->unique(['gateway','bank_reference'],'dpl_gateway_reference');$t->index(['appointment_id','status']);});}
 public function down(): void {Schema::dropIfExists('direct_payment_links');}
};
