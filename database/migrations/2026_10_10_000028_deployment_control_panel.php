<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSION = 'deployments.manage';

    public function up(): void
    {
        if (! Schema::hasTable('deployment_runs')) {
            Schema::create('deployment_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('action', 40);
                $table->string('status', 24)->default('running');
                $table->string('from_version', 40)->nullable();
                $table->string('target_version', 40)->nullable();
                $table->string('backup_path', 1000)->nullable();
                $table->json('summary')->nullable();
                $table->longText('output')->nullable();
                $table->dateTime('started_at');
                $table->dateTime('completed_at')->nullable();
                $table->timestamps();
                $table->index(['action', 'status']);
                $table->index('started_at');
            });
        }

        $now = now();
        DB::table('permissions')->updateOrInsert(['slug' => self::PERMISSION], [
            'name' => 'مدیریت استقرار و نگهداری',
            'group_key' => 'system',
            'group_name' => 'سامانه',
            'description' => 'بکاپ، استقرار نسخه، migration، cache، بررسی سلامت و بازگشت امن',
            'sort_order' => 990,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissionId = DB::table('permissions')->where('slug', self::PERMISSION)->value('id');
        $superAdminRoleId = DB::table('roles')->where('slug', 'super_admin')->value('id');
        if ($permissionId && $superAdminRoleId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $superAdminRoleId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('slug', self::PERMISSION)->value('id');
        if ($permissionId) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            if (Schema::hasTable('permission_user')) {
                DB::table('permission_user')->where('permission_id', $permissionId)->delete();
            }
        }
        DB::table('permissions')->where('slug', self::PERMISSION)->delete();
        Schema::dropIfExists('deployment_runs');
    }
};
