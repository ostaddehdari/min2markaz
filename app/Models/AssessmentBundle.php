<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AssessmentBundle extends Model {
 protected $guarded=['id'];
 protected static function booted():void {static::saving(fn($model)=>app(\App\Services\AssessmentCategories::class)->assign($model));}
protected function casts():array{return ['revision'=>'integer','sale_price'=>'integer','sale_enabled'=>'boolean','is_active'=>'boolean','sequential'=>'boolean','deliver_report'=>'boolean'];}
 public function getRouteKeyName():string{return 'public_id';}
 public function items(){return $this->hasMany(AssessmentBundleItem::class)->orderBy('position');}
}
