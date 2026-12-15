<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommerceBookingIntent extends Model
{
    protected $fillable = [
        'public_id', 'centre_id', 'client_id', 'appointment_id', 'slot_id', 'wordpress_user_id',
        'status', 'amount', 'currency', 'external_order_id', 'external_order_hash', 'expires_at',
        'confirmed_at', 'cancelled_at', 'metadata',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'confirmed_at' => 'datetime', 'cancelled_at' => 'datetime', 'metadata' => 'array'];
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

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(AppointmentSlot::class);
    }
}
