<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void{Schema::create('messenger_accounts',function(Blueprint $t){$t->id();$t->string('scope_key',100);$t->string('provider',32);$t->unique(['scope_key','provider']);$t->foreignId('centre_id')->nullable()->constrained('centres')->cascadeOnDelete();$t->string('status',32)->default('disconnected');$t->text('credentials')->nullable();$t->text('auth_session')->nullable();$t->text('pending')->nullable();$t->timestamp('checked_at')->nullable();$t->timestamps();});}
    public function down():void{Schema::dropIfExists('messenger_accounts');}
};
