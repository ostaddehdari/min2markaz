<?php

namespace Tests\Feature;

use App\Models\AssessmentDisplayTemplate;
use App\Models\AssessmentAssignment;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\AssessmentBuilderService;
use App\Services\AssessmentPortalService;
use App\Services\AssessmentStudioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;

class AssessmentTheme0477Test extends TestCase
{
    use RefreshDatabase;
    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_theme_is_reusable_across_assessments_and_invalid_css_is_rejected(): void
    {
        $manager = User::where('role', 'manager')->firstOrFail();
        $manager->forceFill(['must_change_password' => false, 'password_changed_at' => now()])->save();
        $appearance = ['choice_layout' => 'row_mobile_two', 'theme' => [
            'background' => '#f2faf5', 'surface' => '#ffffff', 'text' => '#163f35',
            'button' => '#167a62', 'button_text' => '#ffffff', 'accent' => '#167a62',
            'option_background' => '#e5f4eb', 'option_text' => '#163f35', 'effect' => 'fade',
        ]];
        $this->actingAs($manager)->postJson(route('assessment-display-templates.store'), [
            'centre_id' => $manager->centre_id, 'name' => 'فیروزه‌ای', 'appearance' => $appearance,
        ])->assertOk()->assertJsonPath('data.appearance.choice_layout', 'row_mobile_two');
        $this->assertDatabaseCount('assessment_display_templates', 1);
        $this->getJson(route('assessment-display-templates.index', ['centre_id' => $manager->centre_id]))
            ->assertOk()->assertJsonPath('data.0.name', 'فیروزه‌ای');

        foreach (['A', 'B'] as $suffix) {
            $assessment = app(AssessmentBuilderService::class)->create([
                'centre_id' => $manager->centre_id, 'code' => 'THEME-'.Str::random(6).$suffix,
                'title' => 'آزمون '.$suffix,
            ], $manager);
            $version = $assessment->versions()->firstOrFail();
            $studio = app(AssessmentStudioService::class);
            $state = $studio->state($assessment, $version);
            $state['form_settings'] = array_merge($state['form_settings'], $appearance);
            $this->putJson(route('assessments.studio.save', [$assessment, $version]), [
                'state' => $state, 'fingerprint' => $studio->fingerprint($assessment, $version),
            ])->assertOk()->assertJsonPath('state.form_settings.theme.effect', 'fade');
            $this->assertSame('row_mobile_two', $version->fresh()->form_settings['choice_layout']);
        }

        $template = AssessmentDisplayTemplate::firstOrFail();
        $bad = $appearance;
        $bad['theme']['background'] = 'url(javascript:alert(1))';
        $this->putJson(route('assessment-display-templates.update', $template), [
            'centre_id' => $manager->centre_id, 'name' => $template->name, 'appearance' => $bad,
        ])->assertUnprocessable();
        $this->assertSame($appearance['theme']['background'], $template->fresh()->appearance['theme']['background']);
    }

    public function test_published_assessment_creates_a_draft_with_applied_theme_without_changing_live_version(): void
    {
        $manager = User::where('role', 'manager')->firstOrFail();
        $manager->forceFill(['must_change_password' => false, 'password_changed_at' => now()])->save();
        $builder = app(AssessmentBuilderService::class);
        $assessment = $builder->create(['centre_id' => $manager->centre_id, 'code' => 'THEME-REV-'.Str::random(6), 'title' => 'آزمون منتشرشده'], $manager);
        $published = $assessment->versions()->firstOrFail();
        $section = $builder->addSection($published, ['title' => 'بخش اول']);
        $builder->addQuestion($section, ['prompt' => 'پرسش', 'type' => 'single_choice', 'is_required' => true, 'weight' => 1], [
            ['label' => 'بله', 'score' => 1], ['label' => 'خیر', 'score' => 0],
        ]);
        $builder->publish($assessment, $published, $manager);
        $appearance = ['theme' => ['background' => '#f9f4df', 'button' => '#187766', 'effect' => 'fade'], 'choice_layout' => 'row_mobile_two'];

        $response = $this->actingAs($manager)->postJson(route('assessments.versions.revise', [$assessment, $published]), [
            'appearance' => $appearance,
        ])->assertOk();
        $draft = $assessment->versions()->where('status', 'draft')->firstOrFail();
        $response->assertJsonPath('version_id', $draft->id);
        $this->assertSame($appearance, array_intersect_key($draft->form_settings, $appearance));
        $this->assertNotSame($appearance['theme'], $published->fresh()->form_settings['theme'] ?? null);
        $this->assertSame('published', $published->fresh()->status);
        $this->assertSame(1, $draft->sections()->count());
    }

    public function test_wordpress_runner_receives_current_published_appearance_and_the_assigned_persons_name(): void
    {
        $manager = User::where('role', 'manager')->firstOrFail();
        $builder = app(AssessmentBuilderService::class);
        $assessment = $builder->create(['centre_id' => $manager->centre_id, 'code' => 'THEME-PUBLIC-'.Str::random(6), 'title' => 'آزمون عمومی'], $manager);
        $first = $assessment->versions()->firstOrFail();
        $section = $builder->addSection($first, ['title' => 'بخش اول']);
        $builder->addQuestion($section, ['prompt' => 'پرسش اول', 'type' => 'single_choice', 'is_required' => true, 'weight' => 1], [
            ['label' => 'بله', 'score' => 1], ['label' => 'خیر', 'score' => 0],
        ]);
        $first->update(['form_settings' => ['show_progress' => false, 'theme' => ['background' => '#ffffff']]]);
        $builder->publish($assessment, $first, $manager);
        $role = Role::where('slug', 'client')->firstOrFail();
        $user = User::create([
            'first_name' => 'سارا', 'last_name' => 'نمونه', 'name' => 'سارا نمونه', 'phone' => '09'.random_int(100000000, 999999999),
            'national_id' => (string) random_int(1000000000, 9999999999), 'password' => 'Example123456!', 'status' => 'active',
            'is_active' => true, 'role' => 'client', 'role_id' => $role->id, 'centre_id' => $manager->centre_id,
        ]);
        $client = Client::create(['centre_id' => $manager->centre_id, 'user_id' => $user->id, 'client_code' => 'CASE-'.Str::random(5), 'status' => 'active']);
        $assignment = AssessmentAssignment::withoutEvents(fn () => AssessmentAssignment::create([
            'public_id' => (string) Str::uuid(), 'centre_id' => $manager->centre_id, 'assessment_id' => $assessment->id,
            'assessment_version_id' => $first->id, 'client_id' => $client->id, 'source' => 'centre',
            'external_reference' => 'theme-test:'.$client->id, 'external_reference_hash' => hash('sha256', 'theme-test:'.$client->id),
            'status' => 'not_started',
        ]));
        $second = $builder->createRevision($assessment, $first, $manager);
        $second->update(['form_settings' => ['theme' => ['background' => '#fff9b1'], 'choice_layout' => 'row_mobile_two']]);
        $builder->publish($assessment, $second, $manager);

        $payload = app(AssessmentPortalService::class)->assignmentPayload($assignment, true);
        $this->assertSame(1, $payload['version']);
        $this->assertSame(2, $payload['appearance_version']);
        $this->assertSame('#ffffff', $payload['form_settings']['theme']['background']);
        $this->assertSame('#fff9b1', $payload['appearance']['theme']['background']);
        $this->assertSame('row_mobile_two', $payload['appearance']['choice_layout']);
        $this->assertSame('سارا نمونه', $payload['examinee']['name']);
        $this->assertSame($client->client_code, $payload['examinee']['case_code']);
        $this->assertSame('پرسش اول', $payload['sections'][0]['questions'][0]['prompt']);
    }
}
