<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AssessmentReportDocument extends Model {
 protected $fillable=['public_id','centre_id','assessment_report_template_id','title','snapshot','checksum','created_by'];
 protected function casts(): array { return ['snapshot'=>'array']; }
 public function getRouteKeyName(): string { return 'public_id'; }
}
