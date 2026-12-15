<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AssessmentDelivery extends Model {protected $guarded=['id'];protected function casts():array{return ['notified_at'=>'datetime'];}public function getRouteKeyName():string{return 'public_id';}public function document(){return $this->belongsTo(AssessmentReportDocument::class);}}
