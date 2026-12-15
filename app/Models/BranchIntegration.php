<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BranchIntegration extends Model
{
    protected $fillable = ['centre_id', 'branch_id', 'category', 'driver', 'is_active', 'settings', 'secret_payload'];
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'settings' => 'array', 'secret_payload' => 'encrypted:array'];
    }
    public function secret(string $name): ?string
    {
        return data_get($this->secret_payload, $name);
    }
}
