<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ServiceCreditEntry extends Model
{
    protected $fillable = [
        'public_id', 'centre_id', 'account_id', 'client_id', 'appointment_id', 'type',
        'signed_units', 'idempotency_key', 'external_reference', 'metadata', 'occurred_at',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('سند اعتبار خدمت قابل ویرایش نیست.'));
        static::deleting(fn () => throw new LogicException('سند اعتبار خدمت قابل حذف نیست.'));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ServiceCreditAccount::class, 'account_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
