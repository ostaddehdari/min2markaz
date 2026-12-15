<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Assessment extends Model
{
    use SoftDeletes;
 protected static function booted():void {static::saving(fn($model)=>app(\App\Services\AssessmentCategories::class)->assign($model));}


    protected $fillable = ['public_id', 'centre_id', 'code', 'title', 'category', 'category_id', 'description', 'status', 'current_version_id', 'created_by', 'updated_by','commerce_configured','sale_price','currency','sale_enabled','report_template_id','deliver_report'];

    protected function casts(): array { return ['commerce_configured'=>'boolean','sale_price'=>'integer','sale_enabled'=>'boolean','deliver_report'=>'boolean']; }

    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AssessmentVersion::class);
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(AssessmentVersion::class, 'current_version_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssessmentAssignment::class);
    }

    public function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        return $actor->isSuperAdmin() ? $query : $query->where('centre_id', $actor->centre_id);
    }
}
