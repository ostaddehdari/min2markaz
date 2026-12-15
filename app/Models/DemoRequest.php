<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DemoRequest extends Model {
    protected $fillable=['name','phone','email','centre_name','message','status','centre_id','demo_user_id','reviewed_by','reviewed_at'];
    protected $casts=['reviewed_at'=>'datetime'];
    public function centre(){ return $this->belongsTo(Centre::class); }
    public function demoUser(){ return $this->belongsTo(User::class,'demo_user_id'); }
}
