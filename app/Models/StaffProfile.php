<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffProfile extends Model
{
    protected $fillable = ['job_title', 'employment_type', 'start_date', 'end_date', 'license_number', 'specialty', 'internal_notes', 'employee_code', 'department', 'work_email', 'extension', 'public_slug', 'public_title', 'short_bio', 'biography', 'education', 'experience', 'therapeutic_approach', 'languages', 'audiences', 'session_modes', 'intro_video_url', 'booking_notice', 'is_public', 'is_featured', 'public_sort_order'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'languages' => 'array', 'audiences' => 'array', 'session_modes' => 'array', 'is_public' => 'boolean', 'is_featured' => 'boolean', 'public_sort_order' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
