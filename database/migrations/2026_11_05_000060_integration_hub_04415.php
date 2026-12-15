<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        if(!Schema::hasTable('global_integrations'))Schema::create('global_integrations',function(Blueprint $t){
            $t->id();$t->string('driver',40)->unique();$t->boolean('is_active')->default(false);
            $t->json('settings')->nullable();$t->text('secret_payload')->nullable();$t->timestamp('last_checked_at')->nullable();
            $t->string('last_status',20)->nullable();$t->text('last_error')->nullable();$t->timestamps();
        });
        if(!Schema::hasTable('integration_virtual_numbers'))Schema::create('integration_virtual_numbers',function(Blueprint $t){
            $t->id();$t->foreignId('centre_id')->nullable()->constrained('centres')->cascadeOnDelete();
            $t->string('label',120);$t->string('number',50);$t->string('provider',100)->nullable();$t->string('route',150)->nullable();
            $t->boolean('is_active')->default(false);$t->boolean('is_global')->default(false);$t->timestamps();
            $t->index(['centre_id','is_active'],'ivn_centre_active_idx');
        });
    }
    public function down():void { /* no destructive down: preserve configured service credentials and phone numbers */ }
};
