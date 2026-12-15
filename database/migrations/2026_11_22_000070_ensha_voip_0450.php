<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Crypt,DB,Schema};
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('voip_centre_settings', function (Blueprint $t) {
            $t->foreignId('centre_id')->primary()->constrained('centres')->cascadeOnDelete();
            $t->string('line_title', 120)->default('خط مرکز');
            $t->string('did', 32)->nullable();
            $t->string('trunk_server', 200)->nullable();
            $t->string('trunk_username', 100)->nullable();
            $t->text('trunk_password_enc')->nullable();
            $t->unsignedInteger('max_channels')->nullable();
            $t->unsignedInteger('max_sip_users')->nullable();
            $t->text('webhook_token_enc');
            $t->text('event_token_enc');
            $t->boolean('enabled')->default(false);
            $t->timestamps();
        });
        Schema::create('voip_people', function (Blueprint $t) {
            $t->id(); $t->foreignId('centre_id')->constrained('centres')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('role', 24); // advisor / secretary
            $t->string('availability', 24)->default('offline');
            $t->string('sms_mobile', 25)->nullable();
            $t->foreignId('responsible_secretary_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps(); $t->unique(['centre_id','user_id','role']);
        });
        Schema::create('voip_sip_accounts', function (Blueprint $t) {
            $t->id(); $t->foreignId('centre_id')->constrained('centres')->cascadeOnDelete();
            $t->string('extension',32); $t->string('sip_host',200);
            $t->string('sip_username',100); $t->text('sip_password_enc');
            $t->string('transport',12)->default('tls');
            $t->boolean('enabled')->default(false); $t->timestamps();
            $t->unique(['centre_id','extension']);
        });
        Schema::create('voip_call_leases', function (Blueprint $t) {
            $t->id(); $t->foreignId('centre_id')->constrained('centres')->cascadeOnDelete();
            $t->foreignId('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $t->foreignId('advisor_user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('sip_account_id')->constrained('voip_sip_accounts')->cascadeOnDelete();
            $t->string('call_id',150)->nullable(); $t->string('caller_phone',32)->nullable();
            $t->string('state',25)->default('reserved');
            $t->timestamp('expires_at'); $t->timestamp('mobile_ready_at')->nullable();
            $t->timestamp('ring_started_at')->nullable(); $t->timestamp('answered_at')->nullable();
            $t->timestamp('ended_at')->nullable(); $t->timestamps();
            $t->unique(['centre_id','call_id']);
            $t->index(['centre_id','advisor_user_id','state']);
            $t->index(['centre_id','sip_account_id','state']);
        });
        Schema::create('voip_device_tokens', function (Blueprint $t) {
            $t->id(); $t->foreignId('centre_id')->constrained('centres')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('device_label',100); $t->char('token_hash',64)->unique();
            $t->timestamp('last_used_at')->nullable(); $t->timestamp('revoked_at')->nullable();
            $t->timestamps(); $t->index(['centre_id','user_id']);
        });
        Schema::create('voip_sms_outbox', function (Blueprint $t) {
            $t->id(); $t->foreignId('centre_id')->constrained('centres')->cascadeOnDelete();
            $t->string('event_key',190)->unique(); $t->string('recipient',25);
            $t->text('body'); $t->string('status',20)->default('held');
            $t->unsignedBigInteger('sms_message_id')->nullable();
            $t->timestamps();
        });
        Schema::create('voip_script_drafts', function (Blueprint $t) {
            $t->id(); $t->foreignId('centre_id')->constrained('centres')->cascadeOnDelete();
            $t->string('name',120); $t->longText('php_source');
            $t->unsignedInteger('version')->default(1);
            $t->foreignId('edited_by')->constrained('users')->cascadeOnDelete();
            $t->string('status',20)->default('draft'); $t->timestamps();
        });
        // Seed only PUBLIC line attributes. Never ship or hard-code the SIP password.
        if (DB::table('centres')->where('id',1)->exists()) {
            DB::table('voip_centre_settings')->insertOrIgnore([
                'centre_id'=>1,'line_title'=>'خط انشا تلفنچی','did'=>'+982191097135',
                'trunk_server'=>'ngn.pishgaman.net','trunk_username'=>'982191097135',
                'webhook_token_enc'=>Crypt::encryptString(Str::random(64)),
                'event_token_enc'=>Crypt::encryptString(Str::random(64)),
                'enabled'=>false,'created_at'=>now(),'updated_at'=>now(),
            ]);
            if (! DB::table('integration_virtual_numbers')->where('centre_id',1)
                ->where('number','+982191097135')->exists()) {
                // Preserve an already-selected centre number.
                $hasActive = DB::table('integration_virtual_numbers')->where('centre_id',1)->where('is_active',true)->exists();
                DB::table('integration_virtual_numbers')->insert([
                    'centre_id'=>1,'label'=>'خط انشا تلفنچی','number'=>'+982191097135',
                    'provider'=>'پیشگامان / Simotel','route'=>null,'is_global'=>false,
                    'is_active'=>!$hasActive,'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive: do not erase live call logs, secrets or assignments.
    }
};
