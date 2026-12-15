<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentResponse extends Model
{
    protected $fillable = ['assessment_assignment_id', 'assessment_question_id', 'answer', 'awarded_score', 'answered_at'];

    protected function casts(): array
    {
        return ['answer' => 'array', 'awarded_score' => 'decimal:2', 'answered_at' => 'datetime'];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(AssessmentAssignment::class, 'assessment_assignment_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(AssessmentQuestion::class, 'assessment_question_id');
    }
}
