<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentQuestion extends Model
{
    protected $fillable = ['public_id', 'assessment_section_id', 'prompt', 'type', 'is_required', 'weight', 'sort_order', 'settings'];

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'weight' => 'decimal:2', 'settings' => 'array'];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(AssessmentSection::class, 'assessment_section_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(AssessmentQuestionOption::class)->orderBy('sort_order')->orderBy('id');
    }
}
