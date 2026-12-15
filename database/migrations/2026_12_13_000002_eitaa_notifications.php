<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('messenger_accounts',function(Blueprint $t){$t->text('preferences')->nullable();});
  Schema::create('messenger_templates',function(Blueprint $t){$t->id();$t->foreignId('messenger_account_id')->constrained()->cascadeOnDelete();$t->string('context',70);$t->string('name',150);$t->text('body');$t->boolean('is_active')->default(false);$t->timestamps();$t->index(['messenger_account_id','context']);});
  Schema::create('messenger_bindings',function(Blueprint $t){$t->id();$t->foreignId('messenger_account_id')->constrained()->cascadeOnDelete();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('phone',11);$t->string('sender_digest',64);$t->text('peer');$t->timestamp('expires_at');$t->timestamps();$t->unique(['messenger_account_id','user_id']);});
  Schema::create('messenger_deliveries',function(Blueprint $t){$t->id();$t->foreignId('messenger_account_id')->constrained()->cascadeOnDelete();$t->string('context',70);$t->string('recipient',11);$t->string('status',20);$t->unsignedInteger('attempts')->default(1);$t->timestamps();$t->index(['messenger_account_id','created_at']);});
  Schema::table('auth_sms_challenges',function(Blueprint $t){$t->text('messenger_guard')->nullable();});
 }
 public function down():void {Schema::table('auth_sms_challenges',fn(Blueprint $t)=>$t->dropColumn('messenger_guard'));Schema::dropIfExists('messenger_deliveries');Schema::dropIfExists('messenger_bindings');Schema::dropIfExists('messenger_templates');Schema::table('messenger_accounts',fn(Blueprint $t)=>$t->dropColumn('preferences'));}
};
