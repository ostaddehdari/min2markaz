<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CentreSiteCredential extends Model {
    protected $fillable=['domain','challenge_hash','challenge_expires_at','verified_at','token_hash','token_expires_at','enrollment_hash','enrollment_expires_at','last_connected_at'];
    protected $hidden=['challenge_hash','token_hash','enrollment_hash'];
    protected function casts(): array { return ['challenge_expires_at'=>'datetime','verified_at'=>'datetime','token_expires_at'=>'datetime','enrollment_expires_at'=>'datetime','last_connected_at'=>'datetime']; }
    public function site(): BelongsTo { return $this->belongsTo(CentreSite::class,'centre_site_id'); }
}
