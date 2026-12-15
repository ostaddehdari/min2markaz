<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelephonePaymentAttempt extends Model
{
    protected $fillable = ['public_id','centre_id','branch_id','intent_id','appointment_id','integration_id',
        'gateway','status','amount_rial','merchant_snapshot','authority','bank_reference',
        'payment_transaction_id','return_url','callback_seen_at','verify_attempts','verified_at','last_error'];
    protected $hidden = ['merchant_snapshot'];
    protected function casts(): array
    {
        return ['merchant_snapshot'=>'encrypted', 'callback_seen_at'=>'datetime', 'verified_at'=>'datetime'];
    }
    public function getRouteKeyName(): string { return 'public_id'; }
    public function intent() { return $this->belongsTo(CommerceBookingIntent::class, 'intent_id'); }
    public function appointment() { return $this->belongsTo(Appointment::class); }
    public function branch() { return $this->belongsTo(CentreBranch::class); }
}
