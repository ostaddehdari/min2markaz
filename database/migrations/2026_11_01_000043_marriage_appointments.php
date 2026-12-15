<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if (!Schema::hasTable('marriage_appointment_participants')) Schema::create('marriage_appointment_participants',function(Blueprint $t){$t->id();$t->foreignId('centre_id')->constrained()->cascadeOnDelete();$t->foreignId('appointment_id')->unique()->constrained()->cascadeOnDelete();$t->foreignId('groom_client_id')->constrained('clients')->restrictOnDelete();$t->foreignId('bride_client_id')->constrained('clients')->restrictOnDelete();$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();$t->index(['centre_id','groom_client_id'],'map_groom_centre_idx');$t->index(['centre_id','bride_client_id'],'map_bride_centre_idx');});
  if (!Schema::hasTable('marriage_report_settings')) Schema::create('marriage_report_settings',function(Blueprint $t){$t->id();$t->foreignId('centre_id')->unique()->constrained()->cascadeOnDelete();$t->foreignId('template_id')->nullable()->constrained('assessment_report_templates')->nullOnDelete();$t->timestamps();});
 }
 public function down(): void {Schema::dropIfExists('marriage_report_settings');Schema::dropIfExists('marriage_appointment_participants');}
};
