<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AssessmentBundleEnrollment extends Model {
 protected $guarded=['id'];protected function casts():array{return ['snapshot'=>'array','expires_at'=>'datetime','completed_at'=>'datetime'];}
 public function getRouteKeyName():string{return 'public_id';}public function assignments(){return $this->hasMany(AssessmentAssignment::class,'bundle_enrollment_id')->orderBy('bundle_position');}public function bundle(){return $this->belongsTo(AssessmentBundle::class,'assessment_bundle_id');}
}
