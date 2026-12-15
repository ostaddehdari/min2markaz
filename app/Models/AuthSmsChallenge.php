<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class AuthSmsChallenge extends Model {
    protected $guarded=['id'];
    protected $hidden=['token','digest','messenger_guard'];
    protected function casts(): array {return ['expires_at'=>'datetime','attempts'=>'integer','revision'=>'integer','messenger_guard'=>'array'];}
}
