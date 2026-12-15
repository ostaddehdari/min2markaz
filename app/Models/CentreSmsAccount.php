<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class CentreSmsAccount extends Model {
    protected $guarded=['id','centre_id'];
    protected $hidden=['api_key'];
    protected function casts(): array {return ['api_key'=>'encrypted','is_active'=>'boolean','is_service_default'=>'boolean','last_test_at'=>'datetime'];}
    public function patterns(){return $this->hasMany(CentreSmsPattern::class,'account_id');}
}
