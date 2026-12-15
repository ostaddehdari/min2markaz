<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('voip_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('centre_id')->constrained('centres')->cascadeOnDelete();
            $t->foreignId('virtual_number_id')->nullable()->constrained('integration_virtual_numbers')->nullOnDelete();
            $t->string('title',120);
            $t->string('did',50);
            $t->string('provider',100)->nullable();
            $t->string('sip_server',200)->nullable();
            $t->string('sip_username',100)->nullable();
            $t->text('sip_password_enc')->nullable();
            $t->unsignedInteger('max_channels')->nullable();
            $t->unsignedInteger('max_users')->nullable();
            $t->string('scenario',32)->default('appointment_5');
            $t->text('allowed_ips')->nullable(); // IP/CIDR list; empty means webhook cannot be enabled
            $t->boolean('enabled')->default(false);
            $t->timestamps();
            $t->unique(['centre_id','did']);
            $t->index(['centre_id','enabled']);
        });
        Schema::table('voip_call_leases', function (Blueprint $t) {
            $t->foreignId('line_id')->nullable()->after('centre_id')->constrained('voip_lines')->nullOnDelete();
        });
        Schema::table('voip_script_drafts', function (Blueprint $t) {
            $t->foreignId('line_id')->nullable()->after('centre_id')->constrained('voip_lines')->nullOnDelete();
        });
        Schema::create('voip_webhook_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('centre_id')->constrained('centres')->cascadeOnDelete();
            $t->foreignId('line_id')->nullable()->constrained('voip_lines')->nullOnDelete();
            $t->string('kind',30);
            $t->string('call_id',150)->nullable();
            $t->string('client_ip',45)->nullable();
            $t->string('result',50);
            $t->unsignedSmallInteger('http_status');
            $t->unsignedInteger('duration_ms')->default(0);
            $t->text('metadata_json')->nullable(); // scrubbed metadata only; never record credentials or raw phone
            $t->timestamp('created_at')->useCurrent();
            $t->index(['centre_id','line_id','created_at']);
        });
        Schema::create('voip_shift_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('centre_id')->constrained('centres')->cascadeOnDelete();
            $t->string('label',80);
            $t->time('starts_at');
            $t->boolean('enabled')->default(true);
            $t->timestamps();
            $t->unique(['centre_id','starts_at']);
        });
        Schema::create('voip_shift_roster', function (Blueprint $t) {
            $t->id();
            $t->foreignId('centre_id')->constrained('centres')->cascadeOnDelete();
            $t->foreignId('shift_id')->constrained('voip_shift_schedules')->cascadeOnDelete();
            $t->date('shift_date');
            $t->foreignId('advisor_user_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedInteger('appointments_count')->default(0);
            $t->dateTime('next_appointment_at')->nullable();
            $t->timestamps();
            $t->unique(['shift_id','shift_date','advisor_user_id'],'voip_roster_unique');
            $t->index(['centre_id','advisor_user_id','shift_date']);
        });
        // Preserve the 0.45 centre configuration in the first per-line row; nothing becomes live automatically.
        foreach (DB::table('voip_centre_settings')->get() as $s) {
            if (!filled($s->did)) continue;
            $virtualId=DB::table('integration_virtual_numbers')->where('centre_id',$s->centre_id)
                ->where('number',$s->did)->value('id');
            DB::table('voip_lines')->insertOrIgnore([
                'centre_id'=>$s->centre_id,'virtual_number_id'=>$virtualId,
                'title'=>$s->line_title ?: 'خط اصلی مرکز','did'=>$s->did,
                'provider'=>'پیشگامان / Simotel',
                'sip_server'=>$s->trunk_server,'sip_username'=>$s->trunk_username,
                'sip_password_enc'=>$s->trunk_password_enc,
                'max_channels'=>$s->max_channels,'max_users'=>$s->max_sip_users,
                'scenario'=>'appointment_5', 'allowed_ips'=>null,
                'enabled'=>false,'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        // Import all other previously registered *centre-local* numbers as inactive lines.
        // No existing integration_virtual_numbers record is deleted or made live.
        foreach (DB::table('integration_virtual_numbers')->whereNotNull('centre_id')->get() as $n) {
            if (empty($n->number) || !preg_match('/^\+?[0-9]{4,20}$/D', $n->number)) continue;
            DB::table('voip_lines')->insertOrIgnore([
                'centre_id'=>$n->centre_id,'virtual_number_id'=>$n->id,
                'title'=>$n->label ?: 'خط مرکز','did'=>$n->number,
                'provider'=>$n->provider,'sip_server'=>null,'sip_username'=>null,
                'sip_password_enc'=>null,'scenario'=>'appointment_5',
                'allowed_ips'=>null,'enabled'=>false,'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        // Keep previous v0.45 centre-level drafts associated with the migrated first line.
        foreach (DB::table('voip_lines')->get(['id','centre_id']) as $line) {
            DB::table('voip_script_drafts')->where('centre_id',$line->centre_id)
                ->whereNull('line_id')->update(['line_id'=>$line->id]);
        }
        foreach (DB::table('centres')->pluck('id') as $centreId) {
            foreach ([['شیفت صبح','06:00:00'],['شیفت عصر','14:00:00']] as [$label,$start]) {
                DB::table('voip_shift_schedules')->insertOrIgnore([
                    'centre_id'=>$centreId,'label'=>$label,'starts_at'=>$start,
                    'enabled'=>true,'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Non-destructive by policy; never drop telecom history or secrets as a rollback side-effect.
    }
};
