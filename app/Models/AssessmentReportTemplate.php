<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AssessmentReportTemplate extends Model {
 protected $fillable=['public_id','centre_id','title','definition','revision','created_by'];
 protected function casts(): array { return ['definition'=>'array','revision'=>'integer']; }
 public function getRouteKeyName(): string { return 'public_id'; }
}
