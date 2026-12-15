<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceCreditAccount extends Model
{
    protected $fillable = [
        'public_id', 'centre_id', 'client_id', 'topic_id', 'source', 'external_reference',
        'external_reference_hash', 'granted_units', 'consumed_units', 'status', 'expires_at', 'metadata',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'metadata' => 'array'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(ServiceTopic::class, 'topic_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ServiceCreditEntry::class, 'account_id');
    }

    public function getAvailableUnitsAttribute(): int
    {
        return max(0, (int) $this->granted_units - (int) $this->consumed_units);
    }
}
