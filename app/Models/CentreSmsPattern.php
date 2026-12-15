<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class CentreSmsPattern extends Model {
    protected $guarded=['id','centre_id'];
    protected function casts(): array {return ['is_active'=>'boolean'];}
    public function account(){return $this->belongsTo(CentreSmsAccount::class,'account_id');}
}
