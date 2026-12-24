<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('mind2_assessment_orders',fn(Blueprint $t)=>$t->string('external_domain',253)->nullable());
  Schema::table('centre_site_credentials',function(Blueprint $t){$t->string('enrollment_hash',64)->nullable();$t->timestamp('enrollment_expires_at')->nullable();$t->timestamp('last_connected_at')->nullable();});
  Schema::create('mind2_site_releases',function(Blueprint $t){$t->id();$t->foreignId('centre_site_id')->constrained()->cascadeOnDelete();$t->unsignedInteger('sequence');$t->json('snapshot');$t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();$t->unique(['centre_site_id','sequence']);});
  Schema::create('mind2_site_events',function(Blueprint $t){$t->id();$t->foreignId('centre_site_id')->constrained()->cascadeOnDelete();$t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();$t->string('event',50);$t->string('domain',253)->nullable();$t->timestamps();$t->index(['centre_site_id','created_at']);});
  Schema::create('mind2_external_grants',function(Blueprint $t){$t->id();$t->foreignId('centre_site_id')->constrained()->cascadeOnDelete();$t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();$t->string('site_hash',64);$t->string('request_hash',64)->unique();$t->string('state',64);$t->string('challenge',64);$t->string('code_hash',64)->nullable()->unique();$t->string('access_hash',64)->nullable()->unique();$t->timestamp('expires_at')->index();$t->timestamps();});
 }
 public function down():void{Schema::table('mind2_assessment_orders',fn(Blueprint $t)=>$t->dropColumn('external_domain'));Schema::dropIfExists('mind2_external_grants');Schema::dropIfExists('mind2_site_events');Schema::dropIfExists('mind2_site_releases');Schema::table('centre_site_credentials',fn(Blueprint $t)=>$t->dropColumn(['enrollment_hash','enrollment_expires_at','last_connected_at']));}
};
