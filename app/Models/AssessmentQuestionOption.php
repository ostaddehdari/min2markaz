<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentQuestionOption extends Model
{
    protected $fillable = ['assessment_question_id', 'label', 'value', 'score', 'sort_order'];

    protected function casts(): array
    {
        return ['score' => 'decimal:2'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(AssessmentQuestion::class, 'assessment_question_id');
    }
}
