<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DirectPaymentLink extends Model {
 protected $fillable=['public_id','centre_id','appointment_id','created_by','gateway','status','amount','currency','amount_rial','authority','bank_reference','payment_transaction_id','expires_at','verified_at','last_error'];
 protected function casts(): array{return ['expires_at'=>'datetime','verified_at'=>'datetime'];}
 public function getRouteKeyName(): string{return 'public_id';}
 public function appointment(){return $this->belongsTo(Appointment::class);}
}
