<?php
namespace App\Http\Controllers;

use App\Models\{Centre,MessengerAccount,MessengerTemplate,User};
use App\Services\Messengers\MessageTemplates;
use App\Services\Messengers\EitaaGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,RateLimiter,Validator};
use Ostaddehdari\EitaaClient\EitaaRpcException;

final class MessengerAccountController extends Controller
{
    private function scope(Request $r,?Centre $centre):array
    {
        $actor=$r->user();
        $original=User::find($actor->id);
        abort_unless($original?->isActive()&&!$r->session()->has('impersonator_id'),403);
        $global=$original->roleAssignments()->whereNull('centre_id')->whereHas('role',fn($q)=>$q->where('slug','super_admin')->where('is_active',true))->exists()||($original->role==='super_admin'&&$original->assignedRole?->slug==='super_admin');
        if($r->routeIs('admin.messengers.*')){abort_unless($global,403);return ['global',null];}
        abort_unless($centre?->exists&&($global||($actor->role==='manager'&&$actor->hasPermission('integrations.manage')&&(int)$actor->centre_id===(int)$centre->id)),403);
        return ['centre:'.$centre->id,$centre->id];
    }
    private function redirectTo(?int $centre,string $message,bool $ok=true){return redirect()->route($centre?'centres.messengers.index':'admin.messengers.index',$centre?['centre'=>$centre]:[])->with($ok?'messenger_success':'messenger_error',$message);}
    private function digits(string $v):string{return strtr(trim($v),array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789')));}
    private function phone(string $v):string{$v=preg_replace('/[\s\-()]/u','',$this->digits($v));if(preg_match('/^09[0-9]{9}$/D',$v))return '+98'.substr($v,1);if(preg_match('/^989[0-9]{9}$/D',$v))return '+'.$v;if(preg_match('/^00989[0-9]{9}$/D',$v))return '+'.substr($v,2);return $v;}
    public function index(Request $r,?Centre $centre=null){
        [$scope,$centreId]=$this->scope($r,$centre);
        $a=MessengerAccount::where('scope_key',$scope)->where('provider','eitaa')->first();
        $p=$a?->pending;$pending=is_array($p)&&($p['actor']??null)===$r->user()->id&&($p['expires']??0)>time()&&($p['attempts']??5)<5?$p:null;
        $phone=$a?->auth_session['phone']??null;
        $masked=$phone?substr($phone,0,5).'••••'.substr($phone,-3):null;
        $status=$a?->status??'disconnected';$checked=$a?->checked_at;
        $runtime=PHP_VERSION_ID>=80300&&extension_loaded('curl')&&extension_loaded('openssl')&&extension_loaded('zlib');
        // Never pass credentials, challenge hash, or session token to the view.
        $stage=$pending?($pending['password_needed']?'password':'code'):'start';$delivery=$pending['challenge']['delivery']??null;$length=$pending['challenge']['length']??null;
        $resend=$pending?max(0,($pending['resend_at']??0)-time()):0;
        $tab=in_array($r->query('tab'),['account','templates','settings'],true)?$r->query('tab'):'account';
        $contexts=MessageTemplates::contexts(!$centreId);$templates=$a?MessengerTemplate::where('messenger_account_id',$a->id)->orderBy('context')->get():collect();$prefs=$a?->preferences??[];
        $reports=$a?DB::table('messenger_deliveries')->where('messenger_account_id',$a->id)->latest('id')->limit(30)->get():collect();
        return response()->view('messengers.index',compact('tab','contexts','templates','prefs','reports','centreId','centre','status','checked','masked','runtime','stage','delivery','length','resend'))->header('Cache-Control','private, no-store');
    }
    public function action(Request $r,EitaaGateway $gateway,?Centre $centre=null){
        [$scope,$centreId]=$this->scope($r,$centre);
        $action=$r->input('action');
        if(in_array($action,['save_settings','save_template','delete_template'],true))return $this->configure($r,$scope,$centreId,$action);
        if(!is_string($action)||!in_array($action,['request','verify','password','check','disconnect','cancel'],true))abort(422);
        if(!extension_loaded('curl')||!extension_loaded('openssl')||!extension_loaded('zlib')||PHP_VERSION_ID<80300)return $this->redirectTo($centreId,'پیش‌نیازهای PHP برای اتصال ایتا فعال نیستند.',false);
        $key='ensha:eitaa:'.hash('sha256',$scope.':'.$action);
        if(RateLimiter::tooManyAttempts($key,$action==='request'?3:10))return $this->redirectTo($centreId,'تعداد درخواست‌ها زیاد است. چند دقیقه دیگر دوباره تلاش کنید.',false);
        RateLimiter::hit($key,300);
        try{
            MessengerAccount::firstOrCreate(['scope_key'=>$scope,'provider'=>'eitaa'],['centre_id'=>$centreId]);
            [$ok,$message]=DB::transaction(function()use($r,$scope,$action,$gateway){
                $a=MessengerAccount::where('scope_key',$scope)->where('provider','eitaa')->lockForUpdate()->firstOrFail();
                $p=$a->pending;
                $actor=$r->user()->id;
                if($action==='cancel'){
                    if($p&&($p['actor']??null)!==$actor&&($p['expires']??0)>time())return [false,'درخواست اتصال دیگری در حال انجام است.'];
                    $a->pending=null;if(!$a->auth_session)$a->credentials=null;$a->save();return [true,'درخواست اتصال لغو شد.'];
                }
                if($action==='request'){
                    if($a->auth_session)return [false,'ابتدا اتصال فعلی را قطع کنید.'];
                    if($p&&($p['expires']??0)>time()&&(($p['actor']??null)!==$actor||($p['resend_at']??0)>time()))return [false,'درخواست قبلی هنوز معتبر است.'];
                    $d=$r->only(['phone','confirm_owner']);
                    if(Validator::make($d,['phone'=>'required|string|max:32','confirm_owner'=>'accepted'])->fails())return [false,'شماره همراه معتبر و تأیید مالکیت حساب الزامی هستند.'];
                    $phone=$this->phone($d['phone']);if(!preg_match('/^\+989[0-9]{9}$/D',$phone))return [false,'شماره موبایل ایران معتبر نیست.'];
                    $phoneKey='ensha:eitaa:phone:'.hash('sha256',$phone);if(RateLimiter::tooManyAttempts($phoneKey,3)||RateLimiter::tooManyAttempts($phoneKey.':cooldown',1))return [false,'درخواست کد برای این شماره محدود شده است.'];RateLimiter::hit($phoneKey,300);RateLimiter::hit($phoneKey.':cooldown',60);
                    $creds=$gateway->defaultCredentials();
                    $challenge=$gateway->client($creds)->requestCode($phone);
                    RateLimiter::clear($phoneKey.':cooldown');RateLimiter::hit($phoneKey.':cooldown',max(60,$challenge->resendTimeout??0));
                    $a->credentials=$creds;$a->pending=['actor'=>$actor,'expires'=>time()+300,'resend_at'=>time()+max(60,$challenge->resendTimeout??0),'attempts'=>0,'password_needed'=>false,'challenge'=>$gateway->packChallenge($challenge)];$a->status='disconnected';$a->save();
                    return [true,'درخواست کد از ایتا پذیرفته شد. کد حساب خود را وارد کنید.'];
                }
                if(in_array($action,['verify','password'],true)){
                    if(!$p||($p['actor']??null)!==$actor||($p['expires']??0)<=time()||($p['attempts']??5)>=5)return [false,'درخواست تأیید معتبر نیست؛ دوباره اتصال را آغاز کنید.'];
                    if(($action==='password')!==($p['password_needed']??false))return [false,'مرحله تأیید صحیح نیست.'];
                    $code=$r->input('eitaa_code');$password=$r->input('eitaa_password');
                    if(!is_string($code)||!preg_match('/^[0-9]{1,32}$/D',$code=$this->digits($code))||($action==='password'&&(!is_string($password)||$password===''||strlen($password)>4096)))return [false,'کد یا رمز دوم معتبر نیست.'];
                    $p['attempts']++;$a->pending=$p;$a->save();
                    try{
                        $client=$gateway->client($a->credentials);$challenge=$gateway->challenge($p['challenge']);
                        $session=$action==='password'?$client->verifyPassword($challenge,$code,$password):$client->verifyCode($challenge,$code);
                    }catch(EitaaRpcException $e){
                        if($e->reason==='SESSION_PASSWORD_NEEDED'&&$action==='verify'){$p['password_needed']=true;$a->pending=$p;$a->save();return [true,'حساب ایتا رمز دوم دارد. کد و رمز دوم را وارد کنید.'];}
                        if(in_array($e->reason,['PHONE_CODE_EXPIRED','PHONE_CODE_HASH_EMPTY'],true)){$a->pending=null;$a->credentials=null;$a->save();return [false,'کد منقضی شده است. دوباره درخواست بدهید.'];}
                        return [false,'ایتا تأیید را نپذیرفت. کد یا رمز را بررسی کنید.'];
                    }catch(\Throwable){return [false,'تأیید اتصال انجام نشد. ممکن است ارتباط یا روش تأیید حساب پشتیبانی نشود.'];}
                    $a->auth_session=$gateway->packSession($session);$a->pending=null;$a->status='connected';$a->checked_at=now();$a->save();return [true,'حساب ایتا متصل شد.'];
                }
                if(!$a->auth_session)return [false,'حساب متصل وجود ندارد.'];
                $client=$gateway->client($a->credentials);$session=$gateway->session($a->auth_session);
                if($action==='check'){
                    if(!$client->checkSession($session)){$a->auth_session=null;$a->credentials=null;$a->status='expired';$a->checked_at=now();$a->save();return [false,'نشست ایتا منقضی شده است؛ دوباره متصل شوید.'];}
                    $a->status='connected';$a->checked_at=now();$a->save();return [true,'نشست ایتا معتبر است.'];
                }
                $client->logout($session);$a->auth_session=null;$a->credentials=null;$a->pending=null;$a->status='disconnected';$a->checked_at=now();$a->save();return [true,'اتصال ایتا قطع شد.'];
            });
        }catch(\Throwable){$ok=false;$message='ارتباط با ایتا یا ذخیره اتصال انجام نشد. وضعیت قبلی حفظ شد؛ بعداً دوباره تلاش کنید.';}
        return $this->redirectTo($centreId,$message,$ok);
    }
    private function configure(Request $r,string $scope,?int $centreId,string $action){
        $contexts=MessageTemplates::contexts(!$centreId);$tab=$action==='save_settings'?'settings':'templates';
        try{DB::transaction(function()use($r,$scope,$centreId,$action,$contexts){
            MessengerAccount::firstOrCreate(['scope_key'=>$scope,'provider'=>'eitaa'],['centre_id'=>$centreId]);
            $a=MessengerAccount::where('scope_key',$scope)->where('provider','eitaa')->lockForUpdate()->firstOrFail();
            if($action==='save_settings'){
                $events=$r->input('events',[]);if(!is_array($events)||array_filter($events,fn($v)=>!is_string($v))||array_diff($events,array_keys($contexts)))throw new \InvalidArgumentException;
                if(!$centreId&&in_array('otp',$events,true)&&!$r->boolean('exclusive'))throw new \InvalidArgumentException;
                $a->preferences=['events'=>array_values(array_unique($events)),'allow_import'=>$r->boolean('allow_import'),'automatic'=>$r->boolean('automatic')&&!$centreId,'exclusive'=>$r->boolean('exclusive')&&!$centreId];$a->save();return;
            }
            $id=$r->input('template_id');$row=$id?MessengerTemplate::where('messenger_account_id',$a->id)->findOrFail($id):new MessengerTemplate(['messenger_account_id'=>$a->id]);
            if($action==='delete_template'){if(!$row->exists)throw new \InvalidArgumentException;$row->delete();return;}
            $d=Validator::make($r->only(['name','context','body']),['name'=>'required|string|max:150','context'=>'required|string','body'=>'required|string|max:3000']);
            if($d->fails())throw new \InvalidArgumentException;$v=$d->validated();
            if(!isset($contexts[$v['context']])||!MessageTemplates::validate($v['context'],$v['body']))throw new \InvalidArgumentException;
            if(!$row->exists&&MessengerTemplate::where('messenger_account_id',$a->id)->count()>=200)throw new \InvalidArgumentException;
            $active=$r->boolean('is_active');if($active)MessengerTemplate::where('messenger_account_id',$a->id)->where('context',$v['context'])->update(['is_active'=>false]);
            $row->fill($v+['is_active'=>$active])->save();
        });$ok=true;$msg='تنظیمات ذخیره شد.';}catch(\Throwable){$ok=false;$msg='ذخیره انجام نشد. موقعیت، متغیرهای قالب و اطلاعات را بررسی کنید.';}
        return redirect()->route($centreId?'centres.messengers.index':'admin.messengers.index',($centreId?['centre'=>$centreId]:[])+['tab'=>$tab])->with($ok?'messenger_success':'messenger_error',$msg);
    }

}
