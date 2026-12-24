<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('mind2_portal_messages',function(Blueprint $t){
   $t->id();$t->foreignId('centre_id')->constrained()->cascadeOnDelete();$t->foreignId('site_id')->constrained('centre_sites')->cascadeOnDelete();$t->foreignId('client_id')->constrained()->cascadeOnDelete();$t->text('body');$t->string('status',20)->default('unread');$t->timestamps();$t->index(['centre_id','client_id']);
  });
  Schema::create('mind2_assessment_orders',function(Blueprint $t){
   $t->id();$t->uuid('public_id')->unique();$t->foreignId('centre_id')->constrained()->cascadeOnDelete();$t->foreignId('site_id')->constrained('centre_sites')->cascadeOnDelete();$t->foreignId('client_id')->constrained()->cascadeOnDelete();$t->uuid('idempotency_key');$t->json('items');$t->unsignedBigInteger('amount');$t->string('currency',3)->default('IRR');$t->string('status',32);$t->text('merchant_snapshot')->nullable();$t->string('authority',100)->nullable()->unique();$t->string('bank_reference',100)->nullable()->unique();$t->timestamp('paid_at')->nullable();$t->timestamps();$t->unique(['site_id','client_id','idempotency_key'],'mind2_order_client_key');
  });
  Schema::table('centre_sites',function(Blueprint $t){$t->timestamp('demo_expires_at')->nullable();});
 }
 public function down():void{
  Schema::table('centre_sites',fn(Blueprint $t)=>$t->dropColumn('demo_expires_at'));
  Schema::dropIfExists('mind2_assessment_orders');Schema::dropIfExists('mind2_portal_messages');
 }
};
