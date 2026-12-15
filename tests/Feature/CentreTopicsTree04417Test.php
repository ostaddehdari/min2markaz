<?php

namespace Tests\Feature;

use App\Models\Centre;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CentreTopicsTree04417Test extends TestCase
{
    use RefreshDatabase;
    protected $seed = true;

    private function manager(Centre $centre): User
    {
        $role = Role::where('slug', 'manager')->firstOrFail();
        $user = User::create([
            'first_name' => 'مدیر', 'last_name' => 'آزمایشی', 'name' => 'مدیر آزمایشی',
            'phone' => '09127774417', 'password' => 'ValidPass123!', 'role' => 'manager',
            'role_id' => $role->id, 'centre_id' => $centre->id,
            'is_active' => true, 'status' => 'active', 'must_change_password' => false,
        ]);
        $user->roleAssignments()->create(['role_id' => $role->id, 'centre_id' => $centre->id]);
        return $user;
    }

    private function category(Centre $centre, string $name, ?int $parentId = null): int
    {
        return (int) DB::table('service_categories')->insertGetId([
            'centre_id' => $centre->id, 'name' => $name,
            'parent_id' => $parentId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function topic(int $categoryId, string $name): int
    {
        return (int) DB::table('service_topics')->insertGetId([
            'category_id' => $categoryId, 'name' => $name, 'minimum_minutes' => 15,
            'session_minutes' => 60, 'break_minutes' => 0, 'capacity' => 1,
            'requires_room' => false, 'is_active' => true, 'price' => 2000000,
            'color' => '#2563eb', 'allowed_modes' => json_encode(['in_person']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_tree_page_and_sidebar_entry_are_available_to_manager(): void
    {
        $centre = Centre::where('code', 'ENSHA-MAIN')->firstOrFail();
        $this->actingAs($this->manager($centre))->get(route('centres.operations', $centre))
            ->assertOk()->assertSee('دسته‌ها و موضوعات')->assertSee('تخصیص موضوع')
            ->assertSee('عمومی')->assertSee('data-category-id', false);
    }

    public function test_deleting_category_moves_topics_to_general_and_reparents_children(): void
    {
        $centre = Centre::where('code', 'ENSHA-MAIN')->firstOrFail();
        $manager = $this->manager($centre);
        $parent = $this->category($centre, 'مادر ۴۴۱۷');
        $child = $this->category($centre, 'فرزند ۴۴۱۷', $parent);
        $topic = $this->topic($parent, 'مشاوره آزمایشی ۴۴۱۷');
        $this->actingAs($manager)->delete(route('centres.operations.category.delete', [$centre, $parent]))
            ->assertSessionHasNoErrors();
        $general = DB::table('service_categories')->where('centre_id', $centre->id)->where('name', 'عمومی')->firstOrFail();
        $this->assertDatabaseHas('service_topics', ['id' => $topic, 'category_id' => $general->id]);
        $this->assertDatabaseHas('service_categories', ['id' => $child, 'parent_id' => null]);
        $this->assertDatabaseMissing('service_categories', ['id' => $parent]);
    }

    public function test_tree_cannot_be_reparented_into_a_descendant(): void
    {
        $centre = Centre::where('code', 'ENSHA-MAIN')->firstOrFail();
        $manager = $this->manager($centre);
        $parent = $this->category($centre, 'دسته والد ۴۴۱۷');
        $child = $this->category($centre, 'دسته زیرین ۴۴۱۷', $parent);
        $this->actingAs($manager)->put(route('centres.operations.category.update', [$centre, $parent]), [
            'name' => 'دسته والد ۴۴۱۷', 'parent_id' => $child,
        ])->assertSessionHasErrors('parent_id');
        $this->assertDatabaseHas('service_categories', ['id' => $parent, 'parent_id' => null]);
    }

    public function test_move_topic_and_archive_keep_topic_identity(): void
    {
        $centre = Centre::where('code', 'ENSHA-MAIN')->firstOrFail();
        $manager = $this->manager($centre);
        $first = $this->category($centre, 'اول ۴۴۱۷');
        $second = $this->category($centre, 'دوم ۴۴۱۷');
        $topic = $this->topic($first, 'تست انتقال ۴۴۱۷');
        $this->actingAs($manager)->postJson(route('centres.operations.topic.move', [$centre, $topic]), [
            'category_id' => $second,
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('service_topics', ['id' => $topic, 'category_id' => $second]);
        $this->actingAs($manager)->delete(route('centres.operations.topic.delete', [$centre, $topic]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('service_topics', ['id' => $topic, 'is_active' => false]);
    }
}
