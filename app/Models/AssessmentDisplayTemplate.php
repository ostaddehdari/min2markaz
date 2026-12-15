<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssessmentDisplayTemplate extends Model
{
    protected $fillable = ['centre_id', 'name', 'appearance', 'created_by'];

    protected function casts(): array
    {
        return ['appearance' => 'array'];
    }
}
