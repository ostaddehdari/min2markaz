<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class MessengerAccount extends Model {
    protected $guarded=['id'];
    protected $hidden=['credentials','auth_session','pending'];
    protected function casts():array{return ['credentials'=>'encrypted:array','auth_session'=>'encrypted:array','pending'=>'encrypted:array','checked_at'=>'datetime','preferences'=>'array'];}
}
