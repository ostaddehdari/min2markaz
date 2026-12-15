<?php
namespace App\Services;

use App\Models\Assessment;
use App\Models\Centre;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class GravityAssessmentImportService
{
    public function import(Centre $centre, User $actor): array
    {
        $definitions = json_decode(file_get_contents(resource_path('data/gravity-assessments.json')), true, 512, JSON_THROW_ON_ERROR);
        return DB::transaction(function () use ($centre, $actor, $definitions) {
            // Serialize imports per centre; repeated clicks never duplicate an assessment.
            Centre::whereKey($centre->id)->lockForUpdate()->firstOrFail();
            $result = [];
            $builder = app(AssessmentBuilderService::class);
            foreach ($definitions as $form) {
                $assessment = Assessment::withTrashed()->where('centre_id', $centre->id)->where('code', $form['code'])->first();
                if ($assessment) { $result[] = $assessment; continue; }
                $assessment = $builder->create(['centre_id'=>$centre->id, 'code'=>$form['code'], 'title'=>$form['title'], 'category'=>'آزمون‌های واردشده از گراویتی‌فرم', 'description'=>$form['description']], $actor);
                $version = $assessment->versions()->firstOrFail();
                // Preserve original numeric choice values; do not invent reverse-scoring or clinical cutoffs.
                $version->update(['scoring_method'=>'manual', 'instructions'=>'پاسخ مناسب را انتخاب کنید. تفسیر و کلید نمره‌گذاری باید پیش از انتشار توسط مدیر تأیید شود.']);
                $section = $builder->addSection($version, ['title'=>'سؤال‌های آزمون']);
                foreach ($form['questions'] as $index => $source) {
                    $question = $builder->addQuestion($section, ['prompt'=>$source['prompt'], 'type'=>$source['type'], 'is_required'=>$source['required'], 'weight'=>1, 'sort_order'=>($index+1)*10, 'settings'=>['gravity_field_id'=>$source['source_id']]], []);
                    foreach ($source['options'] as $position => $option) {
                        $question->options()->create(['label'=>$option['label'], 'value'=>$option['value'], 'score'=>$option['score'], 'sort_order'=>($position+1)*10]);
                    }
                }
                $result[] = $assessment;
            }
            return $result;
        });
    }
}
