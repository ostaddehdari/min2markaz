<?php

namespace Tests\Feature;

use App\Models\Centre;
use App\Models\DeploymentRun;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeploymentControlPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_super_admin_can_open_deployment_panel(): void
    {
        $admin = $this->makeUser('super_admin', '09121110001', '1234567891');
        $manager = $this->makeUser('manager', '09121110002', '1112223339');

        $this->actingAs($admin)->get(route('admin.deployment.index'))
            ->assertOk()->assertSee('استقرار و نگهداری سامانه')->assertSee('اعمال نسخهٔ Git');
        $this->actingAs($manager)->get(route('admin.deployment.index'))->assertForbidden();
    }

    public function test_super_admin_in_centre_context_can_open_deployment_panel(): void
    {
        $admin = $this->makeUser('super_admin', '09121119901', '1000000001');
        $centre = Centre::where('code', 'ENSHA-MAIN')->firstOrFail();
        $this->actingAs($admin)->withSession(['admin_centre_id' => $centre->id])
            ->get(route('admin.deployment.index'))->assertOk();
    }

    public function test_manager_cannot_open_deployment_even_with_direct_permission(): void
    {
        $manager = $this->makeUser('manager', '09121119902', '1000000002');
        $permission = Permission::where('slug', 'deployments.manage')->firstOrFail();
        $manager->directPermissions()->attach($permission->id);
        $this->actingAs($manager)->get(route('admin.deployment.index'))->assertForbidden();
    }

    public function test_deployment_permission_is_assigned_only_to_super_admin_role(): void
    {
        $permission = Permission::where('slug', 'deployments.manage')->firstOrFail();
        $this->assertTrue($permission->roles()->where('roles.slug', 'super_admin')->exists());
        $this->assertFalse($permission->roles()->where('roles.slug', 'manager')->exists());
    }

    public function test_sensitive_operation_requires_current_password(): void
    {
        $admin = $this->makeUser('super_admin', '09121110003', '2345678909');
        $this->actingAs($admin)->post(route('admin.deployment.backup'), [
            'current_password' => 'incorrect-password',
        ])->assertSessionHasErrors('current_password');
        $this->assertDatabaseCount('deployment_runs', 0);
    }

    public function test_health_check_is_recorded_without_shell_execution(): void
    {
        $admin = $this->makeUser('super_admin', '09121110004', '3456789017');
        $this->actingAs($admin)->post(route('admin.deployment.health'))
            ->assertRedirect(route('admin.deployment.index'))->assertSessionHas('success');

        $run = DeploymentRun::firstOrFail();
        $this->assertSame('health', $run->action);
        $this->assertSame('completed', $run->status);
        $this->assertNotEmpty($run->summary['checks']);
    }

    private function makeUser(string $roleSlug, string $phone, string $nationalId): User
    {
        $role = Role::where('slug', $roleSlug)->firstOrFail();
        $centre = Centre::where('code', 'ENSHA-MAIN')->first();
        $user = User::create([
            'first_name' => 'کاربر', 'last_name' => 'آزمایشی', 'name' => 'کاربر آزمایشی',
            'phone' => $phone, 'national_id' => $nationalId, 'password' => 'ValidPass123!',
            'role' => $roleSlug, 'role_id' => $role->id,
            'centre_id' => $role->scope === 'global' ? null : $centre?->id,
            'is_active' => true, 'status' => 'active', 'status_changed_at' => now(),
            'must_change_password' => false, 'auth_revision' => 1,
        ]);
        $user->roleAssignments()->create([
            'role_id' => $role->id,
            'centre_id' => $role->scope === 'global' ? null : $centre?->id,
        ]);

        return $user;
    }
}
