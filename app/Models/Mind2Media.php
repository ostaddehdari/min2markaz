<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Mind2Media extends Model {
 protected $table='mind2_media';
 public $incrementing=false;
 protected $keyType='string';
 protected $fillable=['id','path','mime','size'];
 protected $hidden=['path'];
}
