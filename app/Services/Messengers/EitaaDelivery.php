<?php
namespace App\Services\Messengers;
use App\Models\{MessengerAccount,MessengerBinding,MessengerTemplate,User,Centre,Client};
use App\Services\AuthSmsScope;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
final class EitaaDelivery {
 public function __construct(private EitaaGateway $gateway){}
 public static function account(?int $centre):?MessengerAccount{return MessengerAccount::where('scope_key',$centre?'centre:'.$centre:'global')->where('provider','eitaa')->first();}
 public static function enabled(?int $centre,string $context):bool {
  try{$a=self::account($centre);return $a&&self::allows($a,$context)&&MessengerTemplate::where('messenger_account_id',$a->id)->where('context',$context)->where('is_active',true)->exists();}catch(\Throwable){return false;}
 }
 public static function allows(MessengerAccount $a,string $context):bool{return $a->status==='connected'&&($a->centre_id||self::exclusiveSender($a))&&isset($a->auth_session['token'])&&in_array($context,$a->preferences['events']??[],true)&&isset(MessageTemplates::contexts(!$a->centre_id)[$context]);}
 private static function exclusiveSender(MessengerAccount $a):bool {
  if(!($a->preferences['exclusive']??false)||empty($a->auth_session['phone']))return false;
  foreach(MessengerAccount::where('provider','eitaa')->whereNotNull('centre_id')->where('status','connected')->cursor() as $other){if(($other->auth_session['phone']??null)===$a->auth_session['phone'])return false;}
  return true;
 }
 public static function fingerprint(MessengerAccount $a):string{return hash('sha256',(string)($a->auth_session['token']??''));}
 public static function belongs(User $u,?int $centre):bool {
  if(!$u->isActive())return false;
  if(!$centre)return $u->roleAssignments()->whereHas('role',fn($q)=>$q->where('is_active',true))->exists();
  return Centre::whereKey($centre)->where('is_active',true)->exists()&&($u->roleAssignments()->where('centre_id',$centre)->whereHas('role',fn($q)=>$q->where('is_active',true))->exists()||Client::where('centre_id',$centre)->where('user_id',$u->id)->whereNull('merged_into_id')->exists());
 }
 public static function binding(MessengerAccount $a,User $u):?MessengerBinding {
  if(!self::belongs($u,$a->centre_id))return null;
  $b=MessengerBinding::where('messenger_account_id',$a->id)->where('user_id',$u->id)->first();
  return $b&&$b->expires_at->isFuture()&&$b->phone===PhoneNormalizer::normalize($u->phone)&&hash_equals($b->sender_digest,self::fingerprint($a))?$b:null;
 }
 public function peer(MessengerAccount $a,string $phone):?array {
  if(!preg_match('/^09[0-9]{9}$/D',$phone))return null;
  return $this->gateway->messaging($this->gateway->session($a->auth_session))->contactForPhone('+98'.substr($phone,1),(bool)($a->preferences['allow_import']??false));
 }
 public function raw(MessengerAccount $a,array $peer,#[\SensitiveParameter] string $text):void {$this->gateway->messaging($this->gateway->session($a->auth_session))->send($peer,$text);}
 /** Return a guard only after Eitaa accepts a private message to a verified recipient. */
 public function deliver(?int $centre,string $context,User $u,#[\SensitiveParameter] string $message,array $variables=[]):?array {
  $a=self::account($centre);if(!$a)return null;
  try{return DB::transaction(function()use($a,$context,$u,$message,$variables){
   $a=MessengerAccount::whereKey($a->id)->lockForUpdate()->first();$u=User::find($u->id);
   if(!$a||!$u||!self::allows($a,$context)||!($b=self::binding($a,$u)))return null;
   $identity=AuthSmsScope::identity($b->phone);if((int)($identity['user']?->id??0)!==(int)$u->id)return null;
   $template=MessengerTemplate::where('messenger_account_id',$a->id)->where('context',$context)->where('is_active',true)->first();if(!$template)return null;
   $id=DB::table('messenger_deliveries')->insertGetId(['messenger_account_id'=>$a->id,'context'=>$context,'recipient'=>$b->phone,'status'=>'failed','attempts'=>1,'created_at'=>now(),'updated_at'=>now()]);
   try{
    $peer=$this->peer($a,$b->phone);if(!$peer||$peer['id']!==$b->peer['id'])return null;
    $text=MessageTemplates::render($context,$template->body,['OTP'=>$message,'message'=>$message,'site_name'=>$a->centre_id?(Centre::find($a->centre_id)?->name??'انشا'):'انشا']+$variables);
    $this->raw($a,$peer,$text);
    DB::table('messenger_deliveries')->where('id',$id)->update(['status'=>'sent','updated_at'=>now()]);
    return ['account_id'=>$a->id,'binding_id'=>$b->id,'sender'=>self::fingerprint($a),'phone'=>$b->phone,'peer_id'=>$peer['id']];
   }catch(\Throwable){return null;}
  });}catch(\Throwable){return null;}
 }
 public static function validGuard(array $guard,?User $u):bool {
  $a=self::account(null);return $u&&$a&&self::allows($a,'otp')&&(int)$a->id===(int)($guard['account_id']??0)&&($b=self::binding($a,$u))&&(int)$b->id===(int)($guard['binding_id']??0)&&hash_equals(self::fingerprint($a),(string)($guard['sender']??''))&&$b->phone===($guard['phone']??null)&&$b->peer['id']===($guard['peer_id']??null);
 }
}
