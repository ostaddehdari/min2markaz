<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Mind2DocumentRevision extends Model{
 protected $fillable=['version','title','document'];
 protected function casts():array{return ['document'=>'array','version'=>'integer'];}
}
