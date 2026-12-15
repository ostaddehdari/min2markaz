<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class GlobalIntegration extends Model {
    protected $fillable=['driver','is_active','settings','secret_payload','last_checked_at','last_status','last_error'];
    protected function casts(): array {return ['is_active'=>'boolean','settings'=>'array','secret_payload'=>'encrypted:array','last_checked_at'=>'datetime'];}
    public function secret(string $key,mixed $default=null): mixed {return data_get($this->secret_payload?:[],$key,$default);}
}
