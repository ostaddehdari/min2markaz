<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentAssignment;
use App\Models\AssessmentQuestion;
use App\Models\Centre;
use App\Models\Client;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssessmentPortalService
{
    public function grant(Centre $centre, Client $client, Assessment $assessment, string $reference, ?int $expiryDays, array $metadata = [], string $source = 'woocommerce'): AssessmentAssignment
    {
        abort_unless((int) $assessment->centre_id === (int) $centre->id && $assessment->status === 'published' && $assessment->current_version_id, 404);
        $hash = hash('sha256', $reference);

        return DB::transaction(function () use ($centre, $client, $assessment, $reference, $expiryDays, $metadata, $hash, $source) {
            $existing = AssessmentAssignment::query()->where('centre_id', $centre->id)
                ->where('source', $source)->where('external_reference_hash', $hash)->first();
            if ($existing) {
                abort_unless((int) $existing->client_id === (int) $client->id && (int) $existing->assessment_id === (int) $assessment->id, 409);

                return $existing;
            }

            return AssessmentAssignment::create([
                'public_id' => (string) Str::uuid(), 'centre_id' => $centre->id,
                'assessment_id' => $assessment->id, 'assessment_version_id' => $assessment->current_version_id,
                'client_id' => $client->id, 'source' => $source,
                'external_reference' => $reference, 'external_reference_hash' => $hash,
                'status' => 'not_started', 'expires_at' => $expiryDays ? now()->addDays($expiryDays) : null,
                'metadata' => $metadata,
            ]);
        }, 3);
    }

    public function assignmentPayload(AssessmentAssignment $assignment, bool $withQuestions = false): array
    {
        $assignment->loadMissing('assessment.currentVersion', 'version');
        // Keep the assigned question version stable, but use the latest published visual design.
        $displayVersion = $assignment->assessment->currentVersion;
        if (!$displayVersion || $displayVersion->status !== 'published') $displayVersion = $assignment->version;
        $displaySettings = $displayVersion->form_settings ?? [];
        $data = [
            'id' => $assignment->public_id,
            'assessment' => ['id' => $assignment->assessment->public_id, 'title' => $assignment->assessment->title, 'category' => $assignment->assessment->category, 'description' => $assignment->assessment->description],
            'version' => $assignment->version->version_number, 'status' => $assignment->status,
            'estimated_minutes' => $assignment->version->estimated_minutes,
            'instructions' => $assignment->version->instructions,'form_settings'=>$assignment->version->form_settings??[],
            'appearance' => ['theme'=>$displaySettings['theme']??[], 'choice_layout'=>$displaySettings['choice_layout']??'stack'],
            'appearance_version' => $displayVersion->version_number,
            'bundle'=>$assignment->enrollment?app(AssessmentBundleService::class)->payload($assignment->enrollment):null,'bundle_position'=>$assignment->bundle_position,'locked'=>app(AssessmentBundleService::class)->locked($assignment),
            'expires_at' => $assignment->expires_at?->toIso8601String(),
            'started_at' => $assignment->started_at?->toIso8601String(),
            'submitted_at' => $assignment->submitted_at?->toIso8601String(),
            'score' => $assignment->score !== null ? (float) $assignment->score : null,
            'result_label' => $assignment->result_label,
            'result' => $assignment->result_payload,
            'can_take' => !app(AssessmentBundleService::class)->locked($assignment) && ! in_array($assignment->status, ['submitted', 'expired'], true) && (! $assignment->expires_at || $assignment->expires_at->isFuture()),
        ];
        if ($withQuestions) {
            $assignment->loadMissing('client.user');
            $user = $assignment->client?->user;
            $name = trim((string) ($user?->first_name ?? '').' '.(string) ($user?->last_name ?? ''));
            $data['examinee'] = [
                'name' => $name ?: (trim((string) ($user?->name ?? '')) ?: 'نام در پرونده ثبت نشده است'),
                'case_code' => (string) ($assignment->client?->client_code ?? ''),
            ];
        }
        if ($withQuestions && $data['can_take']) {
            $assignment->version->loadMissing('sections.questions.options');
            $answers = $assignment->responses()->get()->keyBy('assessment_question_id');
            $data['sections'] = $assignment->version->sections->map(fn ($section) => [
                'title' => $section->title, 'instructions' => $section->instructions,
                'questions' => $section->questions->map(fn ($question) => [
                    'id' => $question->public_id, 'prompt' => $question->prompt, 'type' => $question->type,
                    'required' => (bool) $question->is_required, 'settings' => $this->fieldSettings($question,$assignment),
                    'options' => $question->options->map->only(['label', 'value'])->values()->all(),
                    'answer' => $question->type==='password' ? [] : $answers->get($question->id)?->answer,
                ])->values()->all(),
            ])->values()->all();
        }

        return $data;
    }

    public function save(AssessmentAssignment $assignment, array $answers): AssessmentAssignment
    {
        return DB::transaction(function()use($assignment,$answers){
            $assignment=AssessmentAssignment::whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            return $this->saveUnlocked($assignment,$answers);
        },3);
    }
    private function saveUnlocked(AssessmentAssignment $assignment, array $answers, bool $final=false): AssessmentAssignment
    {
        $this->assertMutable($assignment);
        $questions=$assignment->version->sections()->with('questions.options')->get()->flatMap->questions;
        $normalized=app(AssessmentFieldRuntime::class)->answers($assignment,$questions,$answers,$final);
        foreach($normalized as $id=>$answer)$assignment->responses()->updateOrCreate(['assessment_question_id'=>$id],['answer'=>$answer,'awarded_score'=>null,'answered_at'=>now()]);
        $assignment->update(['status'=>'in_progress','started_at'=>$assignment->started_at?:now()]);return $assignment->fresh();
    }

    public function submit(AssessmentAssignment $assignment, array $answers): AssessmentAssignment
    {
        return DB::transaction(function()use($assignment,$answers){
            $locked=AssessmentAssignment::whereKey($assignment->id)->lockForUpdate()->firstOrFail();return $this->submitUnlocked($locked,$answers);
        },3);
    }
    private function submitUnlocked(AssessmentAssignment $assignment, array $answers): AssessmentAssignment
    {
        $this->saveUnlocked($assignment, $answers, true);
        $assignment = $assignment->fresh(['version.sections.questions.options', 'responses']);
        $questions = $assignment->version->sections->flatMap->questions;
        $responses = $assignment->responses->keyBy('assessment_question_id');
        $score = 0.0; $groupScores=[];
        foreach ($questions as $question) {
            $response = $responses->get($question->id);
            if (! $response) {
                continue;
            }
            $awarded = $this->score($question, $response->answer);
            $response->update(['awarded_score' => $awarded]);
            $score += $awarded;
            $group=trim((string)($question->settings['score_group']??''));
            if($group!=='')$groupScores[$group]=($groupScores[$group]??0)+$awarded;
        }
        $score = round($score, 2);
        $rule = collect($assignment->version->interpretation_rules ?? [])->first(fn ($item) => empty($item['group']) && $score >= (float) $item['min'] && $score <= (float) $item['max']);
        $manual = $assignment->version->scoring_method === 'manual';
        $groups=[];if(!$manual)foreach($groupScores as $name=>$value){$name=(string)$name;$value=round($value,2);$groupRule=collect($assignment->version->interpretation_rules??[])->first(fn($item)=>($item['group']??'')===$name && $value>=(float)$item['min'] && $value<=(float)$item['max']);$groups[]=['name'=>$name,'score'=>$value,'label'=>$groupRule['label']??''];}
        $assignment->update([
            'status' => 'submitted', 'submitted_at' => now(), 'score' => $manual ? null : $score,
            'result_label' => $manual ? 'در انتظار بررسی متخصص' : ($rule['label'] ?? 'ثبت‌شده'),
            'result_payload' => ['minimum' => (float) ($assignment->version->minimum_score ?? 0), 'maximum' => (float) ($assignment->version->maximum_score ?? 0), 'manual_review' => $manual, 'groups'=>$groups],
        ]);

        // Delivery is a secondary operation. A failed report or SMS must never turn
        // an already-committed assessment submission into an HTTP 500 response.
        DB::afterCommit(function () use ($assignment) {
            try {
                app(AssessmentDeliveryService::class)->completed($assignment->id);
            } catch (\Throwable $error) {
                \Illuminate\Support\Facades\Log::error('Assessment delivery failed after final submission', [
                    'assignment_id' => $assignment->id,
                    'exception_class' => get_class($error),
                ]);
            }
        });
        return $assignment->fresh();
    }

    private function fieldSettings(AssessmentQuestion $q,AssessmentAssignment $a): array {
        $s=AssessmentFieldCatalog::publicSettings($q->settings??[]);
        if($q->type==='captcha'){$x=random_int(1,9);$y=random_int(1,9);$s['challenge']=$x.' + '.$y.' = ?';$s['challenge_token']=\Illuminate\Support\Facades\Crypt::encryptString(json_encode(['answer'=>$x+$y,'a'=>$a->public_id,'q'=>$q->public_id,'expires'=>time()+1800]));}
        return $s;
    }

    private function assertMutable(AssessmentAssignment $assignment): void
    {
        app(AssessmentBundleService::class)->assertUnlocked($assignment);
        if ($assignment->status === 'submitted') {
            throw ValidationException::withMessages(['assessment' => 'این آزمون قبلاً ثبت نهایی شده است.']);
        }
        if ($assignment->expires_at && $assignment->expires_at->isPast()) {
            $assignment->update(['status' => 'expired']);
            throw ValidationException::withMessages(['assessment' => 'مهلت انجام این آزمون پایان یافته است.']);
        }
    }

    private function normalizeAnswer(AssessmentQuestion $question, mixed $answer): array
    {
        $values = is_array($answer) ? Arr::flatten($answer) : [$answer];
        $values = collect($values)->map(fn ($value) => is_string($value) ? trim($value) : $value)->filter(fn ($value) => $value !== '' && $value !== null)->values()->all();
        if (!in_array($question->type, ['multiple_choice','multiselect'], true) && count($values) > 1) {
            throw ValidationException::withMessages(['answers' => 'برای این سؤال فقط یک پاسخ مجاز است.']);
        }
        if (in_array($question->type, AssessmentFieldCatalog::choices(), true)) {
            $allowed = $question->options->pluck('value')->all();
            if (array_diff($values, $allowed)) {
                throw ValidationException::withMessages(['answers' => 'گزینه انتخاب‌شده معتبر نیست.']);
            }
        }
        if ($question->type === 'number' && isset($values[0]) && ! is_numeric($values[0])) {
            throw ValidationException::withMessages(['answers' => 'پاسخ عددی معتبر نیست.']);
        }

        return $values;
    }

    private function score(AssessmentQuestion $question, array $answer): float
    {
        if (! in_array($question->type, AssessmentFieldCatalog::choices(), true)) {
            return 0.0;
        }
        return app(AssessmentScoreCalculator::class)->calculate($question->options->map->only(['value','score'])->all(),$answer,$question->type,(float)$question->weight,(bool)($question->settings['reverse_score']??false));
    }
}
