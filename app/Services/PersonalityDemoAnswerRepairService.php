<?php
namespace App\Services;

use App\Models\{AssessmentAssignment,AssessmentResponse};
use Illuminate\Support\Facades\DB;

/** Reconstructs ONLY explicitly tagged 0.43 demo responses from the original deterministic seed. */
final class PersonalityDemoAnswerRepairService
{
    private const CODES=['GF-PERSONALITY-SELF','GF-PERSONALITY-OTHERS'];

    public function isDemo(AssessmentAssignment $attempt): bool
    {
        $attempt->loadMissing('client.user');
        $metadata=(array)($attempt->metadata??[]);
        $userMetadata=(array)($attempt->client?->user?->metadata??[]);
        return $attempt->source==='demo_043' || ($metadata['demo_043']??false)===true ||
            (($metadata['synthetic']??false)===true && ($userMetadata['demo_043']??false)===true);
    }

    /** Repairs invalid/missing 1–5 answers, and never touches untagged records. */
    public function repair(AssessmentAssignment $attempt): array
    {
        if (!in_array($attempt->assessment?->code,self::CODES,true) || !$this->isDemo($attempt))
            return ['updated'=>0,'created'=>0,'reason'=>'not_marked_demo'];
        return DB::transaction(function() use($attempt) {
            $attempt=AssessmentAssignment::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $attempt->load(['assessment','client.user','version.sections.questions.options','responses.question.options']);
            if (!$this->isDemo($attempt)) return ['updated'=>0,'created'=>0,'reason'=>'not_marked_demo'];
            $resolver=app(PersonalityAnswerResolver::class);
            $before=$resolver->extract($attempt);
            $map=$resolver->questionMap($attempt);
            $needed=$before['diagnostics']['missing_questions'];
            if (!$needed) return ['updated'=>0,'created'=>0,'reason'=>'already_complete'];
            if (!preg_match('/^DEMO043-(\d+)$/',(string)$attempt->client?->client_code,$matches))
                return ['updated'=>0,'created'=>0,'reason'=>'not_original_demo_client'];
            $demoIndex=max(0,(int)$matches[1]-1);
            $changes=[];$updated=0;$created=0;$skipped=[];
            foreach ($needed as $number) {
                $question=$map['by_number'][$number]??null;
                if (!$question) {$skipped[]=$number;continue;}
                $options=$question->options->values();
                // Only rebuild five-option personality questions; never synthesize unrelated fields.
                if ($options->count()!==5) {$skipped[]=$number;continue;}
                $choiceIndex=abs(crc32('043:'.$demoIndex.':'.$attempt->assessment->code.':'.$question->id)) % 5;
                $choice=$options[$choiceIndex];
                $value=(string)$choice->value;
                if(!is_numeric($value) || (float)$value<1 || (float)$value>5) {
                    $score=(string)$choice->score;
                    $value=is_numeric($score) && (float)$score>=1 && (float)$score<=5
                        ? $score : (string)(5-$choiceIndex);
                }
                $existing=$attempt->responses->firstWhere('assessment_question_id',$question->id);
                $changes[]=['question_id'=>$question->id,'source_number'=>$number,
                    'prior_answer'=>$existing?->answer,'replacement'=>[$value],
                    'reason'=>$existing?'non_numeric_demo_response':'missing_demo_response'];
                AssessmentResponse::updateOrCreate(
                    ['assessment_assignment_id'=>$attempt->id,'assessment_question_id'=>$question->id],
                    ['answer'=>[$value],'awarded_score'=>is_numeric($choice->score)
                        ? (float)$choice->score*(float)$question->weight : null,'answered_at'=>now()]
                );
                $existing ? $updated++ : $created++;
            }
            if ($changes) {
                $meta=(array)($attempt->metadata??[]);
                $log=(array)($meta['answer_repair_04411']??[]);
                $log[]=['at'=>now()->toIso8601String(),'changes'=>$changes,'source'=>'deterministic_seed043'];
                $meta['answer_repair_04411']=array_slice($log,-3);
                $attempt->metadata=$meta;
                $attempt->save();
            }
            $attempt->unsetRelation('responses');
            $after=$resolver->extract($attempt);
            if (!$after['diagnostics']['missing_questions'] && $attempt->status!=='submitted') {
                $attempt->status='submitted';
                $attempt->submitted_at=$attempt->submitted_at ?? now();
                $attempt->result_label='آزمون آزمایشی تکمیل‌شده ـ بازسازی پاسخ‌های غیرعددی';
                $attempt->save();
            }
            return ['updated'=>$updated,'created'=>$created,'skipped'=>$skipped,
                'remaining_missing'=>$after['diagnostics']['missing_questions'],
                'source'=>'deterministic_seed043'];
        });
    }

    public function repairCentre(int $centreId, int $limit=500): array
    {
        $stats=['examined'=>0,'demo'=>0,'updated'=>0,'created'=>0,'complete'=>0,'unresolved'=>0,'errors'=>[]];
        AssessmentAssignment::query()->with(['assessment','client.user'])->where('centre_id',$centreId)
            ->whereHas('assessment',fn($q)=>$q->whereIn('code',self::CODES))
            ->orderBy('id')->chunkById(50,function($attempts)use(&$stats,$limit) {
                foreach($attempts as $attempt){
                    if($stats['examined'] >= $limit)return false;
                    $stats['examined']++;
                    if(!$this->isDemo($attempt))continue;
                    $stats['demo']++;
                    try{
                        $r=$this->repair($attempt);
                        $stats['updated']+=$r['updated']; $stats['created']+=$r['created'];
                        empty($r['remaining_missing']) ? $stats['complete']++ : $stats['unresolved']++;
                    }catch(\Throwable $e) {
                        $stats['unresolved']++;
                        $stats['errors'][]=['assignment'=>$attempt->public_id,'error'=>class_basename($e)];
                    }
                }
                return $stats['examined']<$limit;
            });
        return $stats;
    }
}
