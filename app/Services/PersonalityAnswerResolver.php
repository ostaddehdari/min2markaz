<?php
namespace App\Services;

use App\Models\AssessmentAssignment;

/** Stable question mapping for personality reports. Never invents a respondent's score. */
final class PersonalityAnswerResolver
{
    private function asNumber(mixed $value): ?float
    {
        if (!is_scalar($value) || $value === '') return null;
        $value = strtr(trim((string)$value), [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ]);
        if (!is_numeric($value)) return null;
        $n = (float)$value;
        return is_finite($n) && $n >= 1 && $n <= 5 ? $n : null;
    }

    private function numericAnswer(mixed $answer, object $question, bool $synthetic): array
    {
        if (is_array($answer)) {
            foreach (['value','answer','selected','values','score'] as $key) {
                if (array_key_exists($key, $answer)) return $this->numericAnswer($answer[$key], $question, $synthetic);
            }
            if (count($answer) === 1) return $this->numericAnswer(reset($answer), $question, $synthetic);
            return [null, 'non_scalar_answer'];
        }
        if (!is_scalar($answer) || $answer === '') return [null,'empty_answer'];
        $options = $question->options ?? collect();
        // Prefer the stored choice VALUE over a database option ID, which can be numeric too.
        $option = $options->first(fn($o) => (string)$o->value === (string)$answer)
            ?? $options->first(fn($o) => (string)$o->label === (string)$answer)
            ?? $options->first(fn($o) => (string)$o->id === (string)$answer);
        if ($option) {
            foreach ([$option->score,$option->value,$option->label] as $candidate) {
                $n=$this->asNumber($candidate);
                if ($n !== null) return [$n,'option_numeric'];
            }
            // Only records explicitly marked as synthetic may infer position from five ordered options.
            if ($synthetic && $options->count() === 5) {
                $index=$options->search(fn($o)=>(int)$o->id===(int)$option->id);
                if ($index !== false) return [(float)(5-$index),'synthetic_option_position'];
            }
        }
        $n=$this->asNumber($answer);
        return $n===null ? [null,'non_numeric_answer'] : [$n,'direct_numeric'];
    }

    /** Return authoritative question numbers from imported Gravity IDs whenever available. */
    public function questionMap(AssessmentAssignment $assignment): array
    {
        $assignment->loadMissing(['version.sections.questions.options']);
        $all=[];$scorable=[];
        foreach (($assignment->version?->sections ?? collect())->sortBy([['sort_order','asc'],['id','asc']]) as $section) {
            foreach ($section->questions->sortBy([['sort_order','asc'],['id','asc']]) as $q) {
                $all[]=$q;
                if (!in_array($q->type, AssessmentFieldCatalog::layout(), true)) $scorable[]=$q;
            }
        }
        $extraNonScale=0;
        if (count($scorable)>75) {
            $scaled=array_values(array_filter($scorable, fn($q)=>in_array($q->type,
                ['single_choice','radio','select','dropdown','rating','number','slider'],true)));
            if (count($scaled)===75) {
                $extraNonScale=count($scorable)-75;
                $scorable=$scaled;
            }
        }
        $sourceIds=[];
        foreach ($scorable as $q) {
            $id=$q->settings['gravity_field_id']??null;
            if (is_numeric($id) && (int)$id>=1 && (int)$id<=75) $sourceIds[(int)$id]=true;
        }
        // Imported versions identify almost all 75 questions explicitly. Extra layout/instruction
        // fields are excluded instead of shifting every subsequent answer by one.
        $useGravity=count($sourceIds)>=70;
        $byQuestion=[];$byNumber=[];$skipped=[];
        foreach ($scorable as $i=>$q) {
            $s=$q->settings??[];
            $explicit=$useGravity ? ($s['gravity_field_id']??null)
                : ($s['source_question_id']??$s['number']??$s['question_number']??null);
            $number=is_numeric($explicit) && (int)$explicit>=1 && (int)$explicit<=75
                ? (int)$explicit : ($useGravity ? null : $i+1);
            if ($number===null || $number>75 || isset($byNumber[$number])) {
                $skipped[]=['id'=>$q->id,'reason'=>$number===null?'unmapped_extra':'duplicate_or_out_of_range'];
                continue;
            }
            $byQuestion[$q->id]=$number;
            $byNumber[$number]=$q;
        }
        ksort($byNumber);
        return [
            'by_question'=>$byQuestion, 'by_number'=>$byNumber,
            'version_fields'=>count($all), 'effective_questions'=>count($byNumber),
            'layout_fields'=>count($all)-count($scorable)-$extraNonScale, 'extra_non_scale_fields'=>$extraNonScale, 'skipped'=>$skipped,
            'mapping_mode'=>$useGravity?'gravity_field_id':'version_order',
        ];
    }

    public function extract(AssessmentAssignment $assignment): array
    {
        $assignment->loadMissing(['responses.question.options','assessment']);
        $map=$this->questionMap($assignment);
        $metadata=(array)($assignment->metadata??[]);
        $synthetic=$assignment->source==='demo_043' || ($metadata['synthetic']??false)===true || ($metadata['demo_043']??false)===true;
        $answers=[];$unrecognized=[];$details=[];$collisions=[];$sources=[];
        foreach ($assignment->responses as $response) {
            $number=$map['by_question'][$response->assessment_question_id]??null;
            if ($number===null) continue;
            [$value,$method]=$this->numericAnswer($response->answer,$response->question,$synthetic);
            if ($value===null) {
                $unrecognized[]=$number;
                $details[]=['number'=>$number,'question_id'=>$response->assessment_question_id,
                    'type'=>$response->question?->type,'method'=>$method,'option_count'=>$response->question?->options?->count()??0];
                continue;
            }
            if (isset($answers[$number])) { $collisions[]=$number;continue; }
            $answers[$number]=$value;$sources[$number]=$method;
        }
        ksort($answers);
        $missing=array_values(array_diff(range(1,75),array_keys($answers)));
        return [
            'answers'=>$answers,
            'diagnostics'=>[
                'defined_questions'=>$map['effective_questions'], 'version_fields'=>$map['version_fields'],
                'layout_fields'=>$map['layout_fields'], 'extra_non_scale_fields'=>$map['extra_non_scale_fields'], 'ignored_extra_fields'=>count($map['skipped']),
                'mapping_mode'=>$map['mapping_mode'], 'stored_responses'=>$assignment->responses->count(),
                'recognized_answers'=>count($answers), 'unrecognized_questions'=>array_values(array_unique($unrecognized)),
                'unrecognized_details'=>$details,'duplicate_numbers'=>array_values(array_unique($collisions)),
                'missing_questions'=>$missing,'answer_sources'=>$sources,
                'assignment'=>$assignment->public_id,'assessment'=>$assignment->assessment?->code,
                'synthetic'=>$synthetic,
            ],
        ];
    }
}
