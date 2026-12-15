<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class MessengerBinding extends Model {
 protected $guarded=['id'];
 protected $hidden=['peer','sender_digest'];
 protected function casts():array{return ['peer'=>'encrypted:array','expires_at'=>'datetime'];}
}
