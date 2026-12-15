<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AssessmentBundleItem extends Model {public $timestamps=false;protected $guarded=['id'];public function assessment(){return $this->belongsTo(Assessment::class);}}
