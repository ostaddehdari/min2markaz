<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  $permission=\Illuminate\Support\Facades\DB::table('permissions')->where('slug','leave_requests.manage')->value('id');
  foreach(['manager','secretary'] as $slug){$role=\Illuminate\Support\Facades\DB::table('roles')->where('slug',$slug)->value('id');if($role&&$permission)\Illuminate\Support\Facades\DB::table('permission_role')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$permission]);}
  Schema::create('user_centre_permissions',function(Blueprint $t){$t->id();$t->foreignId('centre_id')->constrained()->cascadeOnDelete();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('permission_id')->constrained()->cascadeOnDelete();$t->timestamps();$t->unique(['centre_id','user_id','permission_id'],'user_centre_permission_unique');});
  Schema::create('counselor_assessment_access',function(Blueprint $t){$t->id();$t->foreignId('centre_id')->constrained()->cascadeOnDelete();$t->foreignId('assignment_id')->constrained('assessment_assignments')->cascadeOnDelete();$t->foreignId('counselor_id')->constrained('users')->cascadeOnDelete();$t->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();$t->unique(['assignment_id','counselor_id']);$t->index(['centre_id','counselor_id']);});
  Schema::table('audit_logs',function(Blueprint $t){$t->index(['actor_id','created_at'],'audit_actor_date');$t->index(['level','created_at'],'audit_level_date');});
 }
 public function down():void {Schema::dropIfExists('user_centre_permissions');Schema::dropIfExists('counselor_assessment_access');Schema::table('audit_logs',function(Blueprint $t){$t->dropIndex('audit_actor_date');$t->dropIndex('audit_level_date');});}
};
