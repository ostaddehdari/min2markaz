<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::create('auth_sms_settings', function(Blueprint $t){
            $t->id(); $t->boolean('send_enabled')->default(false); $t->boolean('login_enabled')->default(false); $t->boolean('registration_enabled')->default(false);
            $t->text('api_key')->nullable(); $t->string('sender',32)->nullable(); $t->string('pattern',120)->nullable(); $t->string('variable',64)->default('code'); $t->unsignedInteger('revision')->default(1); $t->timestamps();
        });
        DB::table('auth_sms_settings')->insert(['id'=>1,'created_at'=>now(),'updated_at'=>now()]);
        Schema::create('auth_sms_challenges', function(Blueprint $t){
            $t->id(); $t->string('token',64)->unique(); $t->string('phone',11)->index(); $t->string('digest',64)->nullable(); $t->unsignedInteger('revision'); $t->unsignedTinyInteger('attempts')->default(0); $t->string('status',24)->index(); $t->string('provider_id',128)->nullable(); $t->timestamp('expires_at')->index(); $t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('auth_sms_challenges'); Schema::dropIfExists('auth_sms_settings'); }
};
