<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentQuestion;
use App\Models\AssessmentSection;
use App\Models\AssessmentVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssessmentBuilderService
{
    public function create(array $data, User $actor): Assessment
    {
        return DB::transaction(function () use ($data, $actor) {
            $assessment = Assessment::create([
                'public_id' => (string) Str::uuid(),
                'centre_id' => $data['centre_id'],
                'code' => mb_strtoupper(trim($data['code'])),
                'title' => trim($data['title']),
                'category' => $data['category'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => 'draft',
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $assessment->versions()->create([
                'version_number' => 1,
                'status' => 'draft',
                'scoring_method' => 'sum',
                'created_by' => $actor->id,
            ]);

            return $assessment;
        });
    }

    public function updateDraft(Assessment $assessment, AssessmentVersion $version, array $data, User $actor): void
    {
        $this->assertDraft($version);
        DB::transaction(function () use ($assessment, $version, $data, $actor) {
            $assessment->update([
                'title' => trim($data['title']),
                'category' => $data['category'] ?? null,
                'description' => $data['description'] ?? null,
                'updated_by' => $actor->id,
            ]);
            $version->update([
                'instructions' => $data['instructions'] ?? null,
                'estimated_minutes' => $data['estimated_minutes'] ?? null,
                'scoring_method' => $data['scoring_method'],
                'interpretation_rules' => $data['interpretation_rules'] ?? null,
            ]);
        });
    }

    public function addSection(AssessmentVersion $version, array $data): AssessmentSection
    {
        $this->assertDraft($version);

        return $version->sections()->create([
            'title' => trim($data['title']),
            'instructions' => $data['instructions'] ?? null,
            'sort_order' => $data['sort_order'] ?? (($version->sections()->max('sort_order') ?? 0) + 10),
        ]);
    }

    public function addQuestion(AssessmentSection $section, array $data, array $options): AssessmentQuestion
    {
        $this->assertDraft($section->version);

        return DB::transaction(function () use ($section, $data, $options) {
            $question = $section->questions()->create([
                'public_id' => (string) Str::uuid(),
                'prompt' => trim($data['prompt']),
                'type' => $data['type'],
                'is_required' => $data['is_required'],
                'weight' => $data['weight'],
                'sort_order' => $data['sort_order'] ?? (($section->questions()->max('sort_order') ?? 0) + 10),
                'settings' => $data['settings'] ?? null,
            ]);
            $this->replaceOptions($question, $options);

            return $question;
        });
    }

    public function updateQuestion(AssessmentQuestion $question, array $data, array $options): void
    {
        $this->assertDraft($question->section->version);
        DB::transaction(function () use ($question, $data, $options) {
            $question->update([
                'prompt' => trim($data['prompt']),
                'type' => $data['type'],
                'is_required' => $data['is_required'],
                'weight' => $data['weight'],
                'sort_order' => $data['sort_order'],
                'settings' => array_merge($question->settings??[], $data['settings']??[]),
            ]);
            $question->options()->delete();
            $this->replaceOptions($question, $options);
        });
    }

    public function deleteQuestion(AssessmentQuestion $question): void
    {
        $this->assertDraft($question->section->version);
        $question->delete();
    }

    public function deleteSection(AssessmentSection $section): void
    {
        $this->assertDraft($section->version);
        $section->delete();
    }

    public function publish(Assessment $assessment, AssessmentVersion $version, User $actor): void
    {
        $this->assertDraft($version);
        $version->load('sections.questions.options');
        $questions = $version->sections->flatMap->questions;
        if ($questions->isEmpty()) {
            throw ValidationException::withMessages(['publish' => 'برای انتشار، حداقل یک سؤال ثبت کنید.']);
        }
        foreach ($questions as $question) {
            if (in_array($question->type, AssessmentFieldCatalog::choices(), true) && $question->options->count() < 2) {
                throw ValidationException::withMessages(['publish' => 'سؤال‌های گزینه‌ای و مقیاسی باید حداقل دو گزینه داشته باشند.']);
            }
        }

        [$minimum, $maximum] = $this->scoreRange($questions);
        $snapshot = $this->snapshot($version);
        DB::transaction(function () use ($assessment, $version, $actor, $minimum, $maximum, $snapshot) {
            $assessment->versions()->where('status', 'published')->update(['status' => 'retired']);
            $version->update([
                'status' => 'published',
                'minimum_score' => $minimum,
                'maximum_score' => $maximum,
                'content_checksum' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
                'published_at' => now(),
                'published_by' => $actor->id,
            ]);
            $assessment->update([
                'status' => 'published',
                'current_version_id' => $version->id,
                'updated_by' => $actor->id,
            ]);
        });
    }

    public function createRevision(Assessment $assessment, AssessmentVersion $source, User $actor): AssessmentVersion
    {
        if ($source->status !== 'published') {
            throw ValidationException::withMessages(['revision' => 'نسخه مبنا باید منتشرشده باشد.']);
        }
        $draft = $assessment->versions()->where('status', 'draft')->first();
        if ($draft) {
            return $draft;
        }
        $source->load('sections.questions.options');

        return DB::transaction(function () use ($assessment, $source, $actor) {
            $version = $assessment->versions()->create([
                'version_number' => ((int) $assessment->versions()->max('version_number')) + 1,
                'status' => 'draft',
                'instructions' => $source->instructions,
                'estimated_minutes' => $source->estimated_minutes,
                'scoring_method' => $source->scoring_method, 'form_settings'=>$source->form_settings,
                'interpretation_rules' => $source->interpretation_rules,
                'created_by' => $actor->id,
            ]);
            foreach ($source->sections as $sourceSection) {
                $section = $version->sections()->create($sourceSection->only(['title', 'instructions', 'sort_order']));
                foreach ($sourceSection->questions as $sourceQuestion) {
                    $question = $section->questions()->create([
                        ...$sourceQuestion->only(['prompt', 'type', 'is_required', 'weight', 'sort_order', 'settings']),
                        'public_id' => (string) Str::uuid(),
                    ]);
                    foreach ($sourceQuestion->options as $option) {
                        $question->options()->create($option->only(['label', 'value', 'score', 'sort_order']));
                    }
                }
            }

            return $version;
        });
    }

    public function assertDraft(AssessmentVersion $version): void
    {
        if ($version->status !== 'draft') {
            throw ValidationException::withMessages(['version' => 'نسخه منتشرشده تغییرناپذیر است؛ ابتدا نسخه جدید بسازید.']);
        }
    }

    private function replaceOptions(AssessmentQuestion $question, array $options): void
    {
        foreach ($options as $index => $option) {
            $question->options()->create([
                'label' => $option['label'],
                'value' => 'option_'.($index + 1),
                'score' => $option['score'],
                'sort_order' => ($index + 1) * 10,
            ]);
        }
    }

    private function scoreRange($questions): array
    {
        $minimum = 0.0;
        $maximum = 0.0;
        foreach ($questions as $question) {
            if (! in_array($question->type, AssessmentFieldCatalog::choices(), true)) {
                continue;
            }
            $scores = $question->options->pluck('score')->map(fn ($score) => (float) $score);
            $weight = (float) $question->weight;
            if (in_array($question->type,AssessmentFieldCatalog::multiple(),true)) {
                $minimum += min(0, $scores->filter(fn ($score) => $score < 0)->sum()) * $weight;
                $maximum += max(0, $scores->filter(fn ($score) => $score > 0)->sum()) * $weight;
            } else {
                $minimum += ((float) $scores->min()) * $weight;
                $maximum += ((float) $scores->max()) * $weight;
            }
        }

        return [round($minimum, 2), round($maximum, 2)];
    }

    private function snapshot(AssessmentVersion $version): array
    {
        return [
            'version' => $version->version_number,
            'instructions' => $version->instructions,
            'estimated_minutes' => $version->estimated_minutes,
            'scoring_method' => $version->scoring_method,'form_settings'=>$version->form_settings,
            'interpretation_rules' => $version->interpretation_rules,
            'sections' => $version->sections->map(fn ($section) => [
                ...$section->only(['title', 'instructions', 'sort_order']),
                'questions' => $section->questions->map(fn ($question) => [
                    ...$question->only(['prompt', 'type', 'is_required', 'weight', 'sort_order', 'settings']),
                    'options' => $question->options->map->only(['label', 'value', 'score', 'sort_order'])->values()->all(),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
