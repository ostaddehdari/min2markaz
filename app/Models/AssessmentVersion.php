<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentVersion extends Model
{
    protected $fillable = ['assessment_id', 'version_number', 'status', 'instructions', 'estimated_minutes', 'scoring_method', 'minimum_score', 'maximum_score', 'interpretation_rules', 'content_checksum', 'published_at', 'published_by', 'created_by', 'form_settings'];

    protected function casts(): array
    {
        return ['form_settings'=>'array','interpretation_rules' => 'array', 'published_at' => 'datetime', 'minimum_score' => 'decimal:2', 'maximum_score' => 'decimal:2'];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(AssessmentSection::class)->orderBy('sort_order')->orderBy('id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssessmentAssignment::class);
    }

    public function getIsDraftAttribute(): bool
    {
        return $this->status === 'draft';
    }
}
