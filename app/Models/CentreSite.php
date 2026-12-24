<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

class CentreSite extends Model
{
    protected $fillable = ['slug','status','settings','published_at','demo_expires_at'];
    protected $attributes = ['status'=>'draft'];
    protected function casts(): array { return ['settings'=>'array','published_at'=>'datetime','demo_expires_at'=>'datetime']; }
    public const RESERVED = ['admin','api','account','login','logout','dashboard','register','assets','storage','sites','up','new','edit','preview'];
    public static function validSlug(string $slug): bool {
        return strlen($slug) >= 3 && strlen($slug) <= 80
            && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug) === 1
            && !in_array($slug,self::RESERVED,true);
    }
    protected static function booted(): void {
        static::saving(function (self $site) {
            if (!self::validSlug((string)$site->slug)) throw new InvalidArgumentException('Invalid site slug');
            if (!in_array($site->status,['draft','published','disabled'],true)) throw new InvalidArgumentException('Invalid site status');
            if ($site->status === 'published' && !$site->published_at) throw new InvalidArgumentException('Published site must have published_at');
            if ($site->exists && $site->isDirty(['centre_id','slug'])) throw new InvalidArgumentException('Site owner and slug are immutable');
        });
    }
    public function documents(): HasMany { return $this->hasMany(Mind2Document::class); }
    public function media(): HasMany { return $this->hasMany(Mind2Media::class); }
    public function credential(): HasOne { return $this->hasOne(CentreSiteCredential::class); }
    public function centre(): BelongsTo { return $this->belongsTo(Centre::class); }
    public function scopePubliclyVisible(Builder $query): Builder {
        return $query->where('status','published')->whereNotNull('published_at')
            ->where('published_at','<=',now())->whereHas('centre',fn($q)=>$q->where('is_active',true))->where(fn($q)=>$q->whereHas('centre',fn($c)=>$c->where('is_demo',false))->orWhere('demo_expires_at','>',now()));
    }
    public function publicSettings(): array {
        $settings=$this->settings ?? [];
        return [
            'title'=>is_string($settings['title']??null)?mb_substr($settings['title'],0,140):$this->centre->name,
            'description'=>is_string($settings['description']??null)?mb_substr($settings['description'],0,500):'',
            'primaryColor'=>preg_match('/^#[0-9a-fA-F]{6}$/D',(string)($settings['primaryColor']??''))? $settings['primaryColor']:'#125F5B',
            'locale'=>'fa','direction'=>'rtl',
        ];
    }
}
