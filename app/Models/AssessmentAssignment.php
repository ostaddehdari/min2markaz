<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentAssignment extends Model
{
    protected $fillable = [
        'public_id', 'centre_id', 'assessment_id', 'assessment_version_id', 'client_id', 'source',
        'external_reference', 'external_reference_hash', 'status', 'expires_at', 'started_at',
        'submitted_at', 'score', 'result_label', 'result_payload', 'metadata','bundle_enrollment_id','bundle_position',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime', 'started_at' => 'datetime', 'submitted_at' => 'datetime',
            'score' => 'decimal:2', 'result_payload' => 'array', 'metadata' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected static function booted():void {
        static::creating(function($a){$m=$a->metadata??[];if(!array_key_exists('report_delivery',$m))$m['report_delivery']=app(\App\Services\AssessmentDeliveryService::class)->settings(Assessment::findOrFail($a->assessment_id));$a->metadata=$m;});
        static::created(fn($a)=>\Illuminate\Support\Facades\DB::afterCommit(fn()=>app(\App\Services\AssessmentDeliveryService::class)->assignmentLink($a->id)));
    }
    public function enrollment(){return $this->belongsTo(AssessmentBundleEnrollment::class,'bundle_enrollment_id');}
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(AssessmentVersion::class, 'assessment_version_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function responses(): HasMany
    {
        return $this->hasMany(AssessmentResponse::class);
    }
}
