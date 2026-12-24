<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Mind2Document extends Model {
 protected $fillable=['kind','slug','title','version','draft','published_revision_id','archived_at'];
 protected function casts():array{return ['draft'=>'array','version'=>'integer','archived_at'=>'datetime'];}
 public function site():BelongsTo{return $this->belongsTo(CentreSite::class,'centre_site_id');}
 public function revisions():HasMany{return $this->hasMany(Mind2DocumentRevision::class);}
}
