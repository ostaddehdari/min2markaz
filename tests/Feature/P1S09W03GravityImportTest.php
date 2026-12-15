<?php
namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Centre;
use App\Models\User;
use App\Services\GravityAssessmentImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class P1S09W03GravityImportTest extends TestCase
{
    use RefreshDatabase;
    protected $seed = true;

    public function test_import_preserves_all_questions_and_choices_and_is_repeatable(): void
    {
        $centre = Centre::firstOrFail();
        $actor = User::where('centre_id', $centre->id)->firstOrFail();
        $service = app(GravityAssessmentImportService::class);
        $first = $service->import($centre, $actor);
        $second = $service->import($centre, $actor);
        $this->assertSame(array_map(fn($form)=>$form->id,$first), array_map(fn($form)=>$form->id,$second));
        $definitions = json_decode(file_get_contents(resource_path('data/gravity-assessments.json')),true);
        foreach ($definitions as $source) {
            $form = Assessment::where('centre_id',$centre->id)->where('code',$source['code'])->firstOrFail();
            $this->assertSame('draft',$form->status);
            $version = $form->versions()->with('sections.questions.options')->firstOrFail();
            $this->assertSame('manual',$version->scoring_method);
            $questions = $version->sections->flatMap->questions;
            $this->assertCount(75,$questions);
            foreach ($questions->values() as $index=>$question) {
                $this->assertSame($source['questions'][$index]['prompt'],$question->prompt);
                $this->assertCount(5,$question->options);
                $this->assertSame(['5','4','3','2','1'],$question->options->pluck('value')->all());
            }
        }
    }

    public function test_non_manager_cannot_import_and_export_has_no_legacy_entries(): void
    {
        $client = User::where('role','client')->first();
        if ($client) { $client->forceFill(['must_change_password'=>false])->saveQuietly(); $this->actingAs($client)->post(route('assessments.import-gravity'))->assertForbidden(); }
        $source=file_get_contents(resource_path('data/gravity-assessments.json'));
        foreach (['national_id','ip_address','source_url','user_agent','transaction_id','date_created','"object"'] as $privateKey) $this->assertStringNotContainsString($privateKey,$source);
    }
}
