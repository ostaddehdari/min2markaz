<?php
namespace App\Services;
use App\Models\{AuthSmsSetting,Centre,User};
use App\Support\PhoneNormalizer;
final class AuthSmsScope {
    /** Never use a centre-controlled gateway to authenticate an account with global or cross-centre privileges. */
    public static function resolve(string $phone,?int $requestedCentre=null): ?AuthSmsSetting {
        return self::decision($phone,$requestedCentre)['settings'];
    }
    /** Compare canonical mobile identities without modifying the stored account. Include deleted
     * accounts to prevent registration or authentication against ambiguous identities. */
    public static function identity(string $phone): array {
        $phone=PhoneNormalizer::normalize($phone);
        if(!preg_match('/^09[0-9]{9}$/D',$phone))return ['user'=>null,'reason'=>'invalid_phone'];
        $national=substr($phone,1);
        $variants=[$phone,$national,'98'.$national,'+98'.$national,'0098'.$national];
        // Portable SQL REPLACE works in SQLite and MySQL. Only known formatting characters
        // are stripped: arbitrary malformed stored values must not become identities.
        $column='phone';$bindings=[];
        $mapping=array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789'));
        foreach($mapping+array_fill_keys([' ','-','(',')',"\t","\u{00A0}","\u{200C}","\u{200E}","\u{200F}"],'') as $from=>$to){$column="REPLACE($column, ?, ?)";$bindings[]=(string)$from;$bindings[]=$to;}
        $marks=implode(',',array_fill(0,count($variants),'?'));
        $matches=User::withTrashed()->whereRaw("$column IN ($marks)",[...$bindings,...$variants])->limit(2)->get();
        if($matches->count()>1)return ['user'=>null,'reason'=>'ambiguous_phone'];
        if($matches->isNotEmpty() && PhoneNormalizer::normalize($matches->first()->phone)!==$phone)return ['user'=>null,'reason'=>'invalid_phone'];
        return ['user'=>$matches->first(),'reason'=>$matches->isEmpty()?'not_found':'matched'];
    }
    /** Diagnostic reasons are for authenticated administrators' own account only, not the public login response. */
    public static function decision(string $phone,?int $requestedCentre=null): array {
        $identity=self::identity($phone);$user=$identity['user'];
        // Arrow functions capture variables only when explicitly referenced, not inside compact() strings.
        $result=static fn(?AuthSmsSetting $settings,string $reason)=>['settings'=>$settings,'reason'=>$reason,'user'=>$user];
        if(in_array($identity['reason'],['invalid_phone','ambiguous_phone'],true))return $result(null,$identity['reason']);
        if($user){
            if(!$user->isActive())return $result(null,'inactive');
            if(data_get($user->metadata,'demo_account'))return $result(null,'demo_password_only');
            $assignments=$user->roleAssignments()->with('role')->get();
            if($assignments->isEmpty() || !$assignments->contains(fn($a)=>$a->role?->is_active))return $result(null,'no_role');
            $ids=$assignments->pluck('centre_id')->filter()->map(fn($id)=>(int)$id)->unique()->values();
            if($user->isSuperAdmin() || $user->hasPermission(User::GLOBAL_CREDENTIAL_PERMISSION) || $assignments->contains(fn($a)=>!$a->centre_id || !$a->role || $a->role->scope==='global' || $a->role->slug==='super_admin') || $ids->count()!==1 || ($user->centre_id && (int)$user->centre_id!==$ids->first())) {
                $s=AuthSmsSetting::current();
                return $result($s,$s->ready()?'global_ready':'global_not_ready');
            }
            $centreId=$ids->first();
        }else{
            $centreId=$requestedCentre;
            if(!$centreId){$ids=Centre::where('is_active',true)->where('is_demo',false)->limit(2)->pluck('id'); if($ids->count()!==1)return $result(null,'registration_centre_required');$centreId=(int)$ids->first();}
        }
        if(!Centre::whereKey($centreId)->where('is_active',true)->where('is_demo',false)->exists())return $result(null,'centre_inactive');
        $settings=AuthSmsSetting::forCentre($centreId)?->resolved();
        if(!$user && !$settings?->registration_enabled)return $result(null,'registration_disabled');
        return $result($settings,$settings?->ready()?'centre_ready':'centre_not_ready');
    }
}
