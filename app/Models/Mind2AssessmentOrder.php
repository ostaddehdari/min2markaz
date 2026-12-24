<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class Mind2AssessmentOrder extends Model {
 protected $guarded=['id'];
 protected $hidden=['merchant_snapshot','authority','client_id','centre_id','site_id'];
 protected function casts():array{return ['items'=>'array','merchant_snapshot'=>'encrypted','paid_at'=>'datetime','amount'=>'integer'];}
}
