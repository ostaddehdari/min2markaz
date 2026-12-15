<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class ReportReferenceTable extends Model
{
    protected $fillable=['public_id','centre_id','name','title','description','columns','rows','revision','created_by'];
    protected function casts(): array {return ['columns'=>'array','rows'=>'array','revision'=>'integer'];}
    public function getRouteKeyName(): string {return 'public_id';}
}
