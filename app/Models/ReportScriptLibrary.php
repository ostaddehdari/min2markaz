<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ReportScriptLibrary extends Model {
    protected $table='report_script_library';
    protected $fillable=['public_id','centre_id','title','description','code','revision','created_by'];
    protected function casts(): array {return ['revision'=>'integer'];}
    public function getRouteKeyName(): string {return 'public_id';}
}
