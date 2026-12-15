<?php
namespace App\Models;
use App\Services\AuthSmsService;
use Illuminate\Database\Eloquent\Model;
final class AuthSmsSetting extends Model {
    protected $guarded=['id','centre_id'];
    protected $hidden=['api_key'];
    protected function casts(): array {return ['api_key'=>'encrypted','send_enabled'=>'boolean','login_enabled'=>'boolean','registration_enabled'=>'boolean','revision'=>'integer'];}
    public static function current(): self {return static::whereNull('centre_id')->find(1) ?? new static;}
    public static function forCentre(int $centreId): ?self {return static::where('centre_id',$centreId)->first();}
    public function resolved(): self {
        if (!$this->centre_id) return $this;
        $p=CentreSmsPattern::where('centre_id',$this->centre_id)->whereKey($this->pattern_id)->where('purpose','otp')->where('is_active',true)->first();
        $a=$p?CentreSmsAccount::where('centre_id',$this->centre_id)->whereKey($p->account_id)->where('is_active',true)->first():null;
        $copy=clone $this;
        $copy->driver=$a?->driver; $copy->api_key=$a?->api_key; $copy->sender=$a?->sender; $copy->pattern=$p?->pattern; $copy->variable=$p?->variable;
        return $copy;
    }
    public function ready(): bool {return $this->send_enabled && $this->login_enabled && AuthSmsService::validConfiguration($this->driver??($this->centre_id?null:'sms_ippanel'),$this->api_key,$this->sender,$this->pattern,$this->variable);}
}
