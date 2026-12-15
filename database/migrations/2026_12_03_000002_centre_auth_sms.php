<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('centre_sms_accounts',function(Blueprint $t){
            $t->id();$t->foreignId('centre_id')->constrained()->restrictOnDelete();$t->string('label',120);$t->string('driver',64);$t->text('api_key')->nullable();$t->string('sender',50)->nullable();$t->boolean('is_active')->default(false);$t->timestamps();$t->index(['centre_id','driver']);
        });
        Schema::create('centre_sms_patterns',function(Blueprint $t){
            $t->id();$t->foreignId('centre_id')->constrained()->restrictOnDelete();$t->foreignId('account_id')->constrained('centre_sms_accounts')->restrictOnDelete();$t->string('label',120);$t->string('pattern',120);$t->string('variable',64);$t->boolean('is_active')->default(true);$t->timestamps();
        });
        Schema::table('auth_sms_settings',function(Blueprint $t){$t->foreignId('centre_id')->nullable()->unique()->constrained()->restrictOnDelete();$t->foreignId('pattern_id')->nullable()->constrained('centre_sms_patterns')->restrictOnDelete();});
        Schema::table('auth_sms_challenges',function(Blueprint $t){$t->foreignId('centre_id')->nullable()->constrained()->restrictOnDelete();$t->unsignedBigInteger('subject_user_id')->nullable();$t->unsignedBigInteger('setting_id')->nullable();$t->index(['centre_id','status']);});
    }
    public function down(): void {
        Schema::table('auth_sms_challenges',function(Blueprint $t){$t->dropIndex(['centre_id','status']);$t->dropConstrainedForeignId('centre_id');$t->dropColumn(['subject_user_id','setting_id']);});
        Schema::table('auth_sms_settings',function(Blueprint $t){$t->dropUnique(['centre_id']);$t->dropConstrainedForeignId('centre_id');$t->dropConstrainedForeignId('pattern_id');});
        Schema::dropIfExists('centre_sms_patterns');Schema::dropIfExists('centre_sms_accounts');
    }
};
