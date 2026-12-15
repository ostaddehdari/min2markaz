<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentQuestion;
use App\Models\AssessmentSection;
use App\Models\AssessmentVersion;
use App\Models\Centre;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

class P1S09W01AssessmentBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_manager_can_create_centre_scoped_assessment_with_version_one_draft(): void
    {
        $manager = $this->user('manager');

        $response = $this->actingAs($manager)->post(route('assessments.store'), [
            'code' => 'BAI-FA',
            'title' => 'پرسش‌نامه اضطراب بک',
            'category' => 'اضطراب',
            'description' => 'نسخه فارسی مرکز',
        ]);

        $assessment = Assessment::firstOrFail();
        $response->assertRedirect(route('assessments.show', $assessment));
        $this->assertSame($manager->centre_id, $assessment->centre_id);
        $this->assertSame('draft', $assessment->status);
        $this->assertDatabaseHas('assessment_versions', [
            'assessment_id' => $assessment->id,
            'version_number' => 1,
            'status' => 'draft',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assessment.created', 'subject_id' => $assessment->id]);
    }

    public function test_manager_can_delete_unassigned_test_but_not_one_used_by_a_bundle(): void
    {
        $manager = $this->user('manager');
        [$assessment] = $this->draft($manager);
        $this->actingAs($manager)->delete(route('assessments.destroy', $assessment))->assertRedirect();
        $this->assertSoftDeleted('assessments', ['id' => $assessment->id]);

        [$used] = $this->draft($manager);
        \Illuminate\Support\Facades\DB::table('assessment_bundle_items')->insert([
            'assessment_bundle_id' => \App\Models\AssessmentBundle::create([
                'public_id' => fake()->uuid(), 'centre_id' => $manager->centre_id, 'title' => 'بسته آزمون',
                'created_by' => $manager->id,
            ])->id,
            'assessment_id' => $used->id, 'position' => 1,
        ]);
        $this->actingAs($manager)->deleteJson(route('assessments.destroy', $used))->assertUnprocessable();
        $this->assertNull($used->fresh()->deleted_at);
    }

    public function test_builder_adds_sections_questions_and_publishes_an_immutable_version(): void
    {
        $manager = $this->user('manager');
        [$assessment, $version] = $this->draft($manager);

        $this->actingAs($manager)->post(route('assessments.sections.store', [$assessment, $version]), [
            'title' => 'نشانه‌های اصلی',
            'instructions' => 'یک گزینه را انتخاب کنید.',
        ])->assertSessionHasNoErrors();
        $section = AssessmentSection::firstOrFail();

        $this->actingAs($manager)->post(route('assessments.questions.store', [$assessment, $version, $section]), [
            'prompt' => 'در هفته گذشته چقدر احساس نگرانی داشتید؟',
            'type' => 'single_choice',
            'weight' => 2,
            'is_required' => 1,
            'options_text' => "اصلاً|0\nکم|1\nزیاد|3",
        ])->assertSessionHasNoErrors();

        $this->actingAs($manager)->put(route('assessments.versions.update', [$assessment, $version]), [
            'title' => $assessment->title,
            'category' => 'اضطراب',
            'instructions' => 'بر اساس هفت روز گذشته پاسخ دهید.',
            'estimated_minutes' => 5,
            'scoring_method' => 'weighted',
            'interpretation_rules_text' => "0|2|خفیف\n3|6|شدید",
        ])->assertSessionHasNoErrors();

        $this->actingAs($manager)->post(route('assessments.versions.publish', [$assessment, $version]))
            ->assertSessionHasNoErrors();

        $version->refresh();
        $assessment->refresh();
        $this->assertSame('published', $version->status);
        $this->assertSame($version->id, $assessment->current_version_id);
        $this->assertSame('0.00', $version->minimum_score);
        $this->assertSame('6.00', $version->maximum_score);
        $this->assertSame(64, strlen($version->content_checksum));
        $this->assertNotNull($version->published_at);

        $question = AssessmentQuestion::firstOrFail();
        $this->actingAs($manager)->put(route('assessments.questions.update', [$assessment, $version, $question]), [
            'prompt' => 'متن دست‌کاری شده', 'type' => 'text', 'weight' => 1, 'sort_order' => 10,
        ])->assertSessionHasErrors('version');
        $this->assertNotSame('متن دست‌کاری شده', $question->fresh()->prompt);
    }

    public function test_choice_question_requires_two_valid_scored_options(): void
    {
        $manager = $this->user('manager');
        [$assessment, $version] = $this->draft($manager);
        $section = $version->sections()->create(['title' => 'بخش اول', 'sort_order' => 10]);

        $this->actingAs($manager)->post(route('assessments.questions.store', [$assessment, $version, $section]), [
            'prompt' => 'یک گزینه انتخاب کنید', 'type' => 'single_choice', 'weight' => 1,
            'options_text' => 'فقط یک گزینه|0',
        ])->assertSessionHasErrors('options_text');
        $this->assertDatabaseCount('assessment_questions', 0);

        $this->actingAs($manager)->post(route('assessments.questions.store', [$assessment, $version, $section]), [
            'prompt' => 'یک گزینه انتخاب کنید', 'type' => 'single_choice', 'weight' => 1,
            'options_text' => "خیر|not-a-score\nبله|1",
        ])->assertSessionHasErrors('options_text');
        $this->assertDatabaseCount('assessment_questions', 0);
    }

    public function test_revision_clones_published_content_without_changing_the_old_version(): void
    {
        $manager = $this->user('manager');
        [$assessment, $version] = $this->draft($manager);
        $section = $version->sections()->create(['title' => 'نسخه اصلی', 'sort_order' => 10]);
        $question = $section->questions()->create([
            'public_id' => fake()->uuid(), 'prompt' => 'سؤال نسخه یک', 'type' => 'text', 'is_required' => true, 'weight' => 1, 'sort_order' => 10,
        ]);
        $this->actingAs($manager)->post(route('assessments.versions.publish', [$assessment, $version]))->assertSessionHasNoErrors();
        $oldChecksum = $version->fresh()->content_checksum;

        $response = $this->actingAs($manager)->post(route('assessments.versions.revise', [$assessment, $version]));
        $draft = AssessmentVersion::where('assessment_id', $assessment->id)->where('status', 'draft')->firstOrFail();
        $response->assertRedirect(route('assessments.show', [$assessment, 'version' => $draft->id]));
        $this->assertSame(2, $draft->version_number);
        $this->assertSame('سؤال نسخه یک', $draft->sections()->firstOrFail()->questions()->firstOrFail()->prompt);

        $draftQuestion = $draft->sections()->firstOrFail()->questions()->firstOrFail();
        $this->actingAs($manager)->put(route('assessments.questions.update', [$assessment, $draft, $draftQuestion]), [
            'prompt' => 'سؤال نسخه دو', 'type' => 'text', 'weight' => 1, 'sort_order' => 10, 'is_required' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame('سؤال نسخه یک', $question->fresh()->prompt);
        $this->assertSame($oldChecksum, $version->fresh()->content_checksum);
        $this->assertSame('سؤال نسخه دو', $draftQuestion->fresh()->prompt);
    }

    public function test_centre_scope_and_permissions_are_enforced(): void
    {
        $manager = $this->user('manager');
        [$assessment] = $this->draft($manager);
        $otherCentre = Centre::create(['name' => 'مرکز دوم', 'code' => 'SECOND', 'is_active' => true]);
        $otherManager = $this->user('manager', $otherCentre);
        $counselor = $this->user('counselor');

        $this->actingAs($otherManager)->get(route('assessments.show', $assessment))->assertForbidden();
        $this->actingAs($otherManager)->get(route('assessments.index'))->assertOk()->assertDontSee($assessment->title);
        $this->actingAs($counselor)->get(route('assessments.show', $assessment))->assertForbidden();
        $this->actingAs($counselor)->post(route('assessments.store'), [
            'code' => 'NOPE', 'title' => 'غیرمجاز',
        ])->assertForbidden();
    }

    public function test_super_admin_selects_the_target_centre_and_navigation_is_real(): void
    {
        $this->flushSession();
        $admin = $this->user('super_admin');
        $centre = Centre::firstOrFail();
        $assignment = $admin->roleAssignments()->whereNull('centre_id')->firstOrFail();

        $this->withSession(['active_assignment_id' => $assignment->id])->actingAs($admin)->post(route('assessments.store'), [
            'centre_id' => $centre->id, 'code' => 'ADMIN-TEST', 'title' => 'آزمون سراسری مدیریت‌شده',
        ])->assertRedirect();
        $this->assertDatabaseHas('assessments', ['centre_id' => $centre->id, 'code' => 'ADMIN-TEST']);
        $this->actingAs($admin)->get(route('assessments.index'))
            ->assertOk()->assertSee('آزمون‌ساز')->assertSee(route('assessments.index'), false);
    }

    public function test_v033_copies_question_settings_and_reorders_only_its_own_draft_sections(): void
    {
        $manager=$this->user('manager');[$assessment,$version]=$this->draft($manager);
        $first=$version->sections()->create(['title'=>'اول','sort_order'=>10]);
        $second=$version->sections()->create(['title'=>'دوم','sort_order'=>20]);
        $this->actingAs($manager)->post(route('assessments.questions.store',[$assessment,$version,$first]),[
            'prompt'=>'سؤال معکوس','type'=>'scale','weight'=>2,'is_required'=>1,'options_text'=>"کم|1\nزیاد|5",'reverse_score'=>1,'score_group'=>'گروه ۱',
        ])->assertSessionHasNoErrors();
        $question=$first->questions()->firstOrFail();
        $this->actingAs($manager)->post(route('assessments.questions.duplicate',[$assessment,$version,$question]))->assertSessionHasNoErrors();
        $copy=$first->questions()->orderByDesc('id')->firstOrFail();
        $this->assertNotSame($question->public_id,$copy->public_id);
        $this->assertSame($question->settings,$copy->settings);$this->assertSame(2,$copy->options()->count());
        $this->actingAs($manager)->postJson(route('assessments.sections.reorder',[$assessment,$version]),['ids'=>[$second->id,$first->id]])->assertOk();
        $this->assertSame([$second->id,$first->id],$version->sections()->pluck('id')->all());
        $this->actingAs($manager)->postJson(route('assessments.sections.reorder',[$assessment,$version]),['ids'=>[$first->id]])->assertUnprocessable();
        $this->actingAs($manager)->post(route('assessments.versions.publish',[$assessment,$version]))->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('assessments.questions.duplicate',[$assessment,$version,$question]))->assertSessionHasErrors('version');
        $this->actingAs($manager)->postJson(route('assessments.sections.reorder',[$assessment,$version]),['ids'=>[$first->id,$second->id]])->assertUnprocessable();
    }

    private function draft(User $actor): array
    {
        $assessment = Assessment::create([
            'public_id' => fake()->uuid(), 'centre_id' => $actor->centre_id, 'code' => 'TEST-'.fake()->unique()->numberBetween(1000, 9999),
            'title' => 'آزمون نمونه', 'status' => 'draft', 'created_by' => $actor->id, 'updated_by' => $actor->id,
        ]);
        $version = $assessment->versions()->create(['version_number' => 1, 'status' => 'draft', 'scoring_method' => 'sum', 'created_by' => $actor->id]);

        return [$assessment, $version];
    }

    private function user(string $roleSlug, ?Centre $centre = null): User
    {
        $role = Role::where('slug', $roleSlug)->firstOrFail();
        $centre ??= $roleSlug === 'super_admin' ? null : Centre::firstOrFail();
        $user = User::where('role', $roleSlug)->where('centre_id', $centre?->id)->first();
        if (! $user) {
            $user = User::create([
                'first_name' => 'کاربر', 'last_name' => $roleSlug, 'name' => 'کاربر '.$roleSlug,
                'phone' => '09'.fake()->unique()->numerify('#########'), 'password' => 'ValidPass123!',
                'role' => $roleSlug, 'role_id' => $role->id, 'centre_id' => $centre?->id,
                'is_active' => true, 'status' => 'active', 'must_change_password' => false,
            ]);
        }
        $user->forceFill(['must_change_password' => false, 'role_id' => $role->id, 'centre_id' => $centre?->id])->saveQuietly();
        $user->roleAssignments()->firstOrCreate(['role_id' => $role->id, 'centre_id' => $centre?->id]);

        return $user->fresh();
    }
}
