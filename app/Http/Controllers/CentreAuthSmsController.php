<?php
namespace App\Http\Controllers;
use App\Models\{Centre,CentreSmsAccount,CentreSmsPattern,AuthSmsSetting,AuthSmsChallenge,SmsMessage,User};
use App\Services\{AuthSmsService,AuthSmsScope,IntegrationCatalog,CentreSmsTemplates,SmsProviderService};
use App\Rules\IranianMobile;
use App\Support\{Audit,PhoneNormalizer};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,RateLimiter};
use Illuminate\Validation\ValidationException;
final class CentreAuthSmsController extends Controller {
    private function authorizeCentre(Request $r,Centre $centre): void {
        $u=$r->user();
        abort_unless(!$r->session()->has('impersonator_id') && ($this->canManageTrustedGateway($r) || ($u->hasPermission('integrations.manage') && ($u->isSuperAdmin() || (int)$u->centre_id===(int)$centre->id))),403);
    }
    private function canManageTrustedGateway(Request $r): bool {
        if($r->session()->has('impersonator_id'))return false;
        // ApplyActiveRole can present a super administrator as a centre manager. Always reload the real account.
        $original=User::find($r->user()->id);
        return $original && $original->isActive() && ($original->roleAssignments()->whereNull('centre_id')->whereHas('role',fn($q)=>$q->where('slug','super_admin')->where('is_active',true))->exists() || ($original->role==='super_admin' && $original->assignedRole?->slug==='super_admin'));
    }
    private function lockPolicy(Centre $centre): AuthSmsSetting {
        Centre::whereKey($centre->id)->lockForUpdate()->firstOrFail();
        $s=AuthSmsSetting::where('centre_id',$centre->id)->lockForUpdate()->first();
        if(!$s){$s=new AuthSmsSetting;$s->centre_id=$centre->id;$s->revision=1;$s->save();$s->refresh();}
        return $s;
    }
    private function redirectTo(Centre $centre,string $tab,string $message){return redirect()->route('centres.auth-sms.index',[$centre,'tab'=>$tab])->with('success',$message);}
    private function touch(AuthSmsSetting $s): void {
        // Deactivation or credential changes must invalidate all outstanding challenges.
        if($s->login_enabled && !$s->resolved()->ready()){$s->login_enabled=false;$s->registration_enabled=false;}
        $s->revision++;$s->save();
    }
    public function index(Request $r,Centre $centre){
        $this->authorizeCentre($r,$centre);
        $tab=$r->query('tab','accounts');
        if($tab==='queue')return redirect()->route('centres.auth-sms.index',[$centre,'tab'=>'report']);
        if(!in_array($tab,['accounts','patterns','otp','report'],true))$tab='accounts';
        $catalog=IntegrationCatalog::group('sms');
        $accounts=CentreSmsAccount::where('centre_id',$centre->id)->orderBy('id')->get();
        $patterns=CentreSmsPattern::where('centre_id',$centre->id)->with('account')->orderBy('id')->get();
        $settings=AuthSmsSetting::forCentre($centre->id)??new AuthSmsSetting;
        $ready=$settings->resolved()->ready();
        $canManageTrustedGateway=$this->canManageTrustedGateway($r);
        $trustedSettings=$canManageTrustedGateway?AuthSmsSetting::current():null;
        $trustedReady=$trustedSettings?->ready()??false;
        $purposes=CentreSmsTemplates::PURPOSES;
        $report=null;
        if($tab==='report'){
            $global=$canManageTrustedGateway && $r->query('scope')==='global';
            $otp=DB::table('auth_sms_challenges')->when($global,fn($q)=>$q->whereNull('centre_id'),fn($q)=>$q->where('centre_id',$centre->id))
                ->selectRaw("id, phone as recipient, CASE WHEN status IN ('test_sent','test_failed') THEN 'account_test' ELSE 'otp' END as kind, status as raw_status, delivery_status, send_attempts, attempts as verify_attempts, created_at");
            $service=DB::table('sms_messages')->where('centre_id',$centre->id)
                ->selectRaw("id, phone_number as recipient, type as kind, status as raw_status, CASE WHEN status IN ('queued','sending') THEN 'queued' WHEN status IN ('sent','delivered') THEN 'sent' WHEN status = 'cancelled' THEN 'cancelled' ELSE 'failed' END as delivery_status, attempts as send_attempts, NULL as verify_attempts, created_at");
            $union=$global?$otp:$otp->unionAll($service);
            $query=DB::query()->fromSub($union,'messages');
            $phone=is_string($r->query('phone'))?PhoneNormalizer::normalize($r->query('phone')):'';
            if($phone!=='')$query->where('recipient','like','%'.$phone.'%');
            if(in_array($r->query('status'),['queued','sent','failed','cancelled'],true))$query->where('delivery_status',$r->query('status'));
            if(is_string($r->query('kind')) && ($r->query('kind')==='account_test'||isset($purposes[$r->query('kind')])))$query->where('kind',$r->query('kind'));
            $report=$query->orderByDesc('created_at')->orderByDesc('id')->orderBy('kind')->paginate(25)->withQueryString();
        }
        return response()->view('centres.auth-sms',compact('centre','tab','catalog','accounts','patterns','settings','ready','canManageTrustedGateway','trustedReady','trustedSettings','purposes','report'))->header('Cache-Control','private, no-store');
    }
    public function account(Request $r,Centre $centre){
        $this->authorizeCentre($r,$centre);
        $d=$r->validate(['id'=>'nullable|integer','label'=>'required|string|max:120','driver'=>'required|string|max:64','api_key'=>'nullable|string|max:2048','sender'=>'nullable|regex:/^\+?[0-9]{3,30}$/','is_active'=>'nullable|boolean','is_service_default'=>'nullable|boolean']);
        abort_unless(isset(IntegrationCatalog::group('sms')[$d['driver']]),422);
        DB::transaction(function()use($r,$centre,$d){
            $s=$this->lockPolicy($centre);
            $a=isset($d['id'])?CentreSmsAccount::where('centre_id',$centre->id)->findOrFail($d['id']):new CentreSmsAccount;
            if($a->exists && $a->driver!==$d['driver']) throw ValidationException::withMessages(['driver'=>'برای تغییر ارائه‌دهنده، حساب جدید بسازید.']);
            $a->centre_id=$centre->id;$a->fill(['label'=>$d['label'],'driver'=>$d['driver'],'sender'=>$d['sender']??null,'is_active'=>$r->boolean('is_active')]);
            if(filled($d['api_key']??null))$a->api_key=$d['api_key'];
            if($a->is_active && (!AuthSmsService::supported($a->driver)||!filled($a->api_key)||(in_array($a->driver,['sms_ippanel','sms_faraz'],true)&&!filled($a->sender))))throw ValidationException::withMessages(['api_key'=>'آداپتور عملیاتی، کلید معتبر و (در صورت نیاز) فرستنده الزامی است.']);
            $default=$r->boolean('is_service_default');
            if($default && (!$a->is_active || !in_array($a->driver,['sms_ippanel','sms_faraz','sms_kavenegar'],true)))throw ValidationException::withMessages(['is_service_default'=>'حساب پیش‌فرض خدمات باید فعال و دارای ارسال متن آزاد باشد.']);
            if($default)CentreSmsAccount::where('centre_id',$centre->id)->when($a->exists,fn($q)=>$q->where('id','!=',$a->id))->update(['is_service_default'=>false]);
            $a->is_service_default=$default;
            $a->last_test_status=null;$a->last_test_at=null;
            $a->save();$this->touch($s);
        });
        Audit::record('حساب پیامکی مرکز ذخیره شد',$r,'info',['centre_id'=>$centre->id],null,'centre.auth.sms.account');
        return $this->redirectTo($centre,'accounts','حساب ذخیره شد.');
    }
    public function deleteAccount(Request $r,Centre $centre,int $account){
        $this->authorizeCentre($r,$centre);
        DB::transaction(function()use($centre,$account){
            $s=$this->lockPolicy($centre);
            $a=CentreSmsAccount::where('centre_id',$centre->id)->findOrFail($account);
            if($a->patterns()->exists())throw ValidationException::withMessages(['account'=>'ابتدا قالب‌های وابسته به این حساب را حذف یا به حساب دیگری منتقل کنید.']);
            $a->delete();$this->touch($s);
        });
        return $this->redirectTo($centre,'accounts','حساب حذف شد.');
    }
    public function testAccount(Request $r,Centre $centre,int $account,AuthSmsService $sms,SmsProviderService $plain){
        $this->authorizeCentre($r,$centre);
        $r->merge(['phone'=>PhoneNormalizer::normalize((string)$r->input('phone'))]);
        $phone=$r->validate(['phone'=>['required',new IranianMobile]])['phone'];
        $a=CentreSmsAccount::where('centre_id',$centre->id)->findOrFail($account);
        if(!$a->is_active)return back()->withErrors(['phone'=>'ابتدا این حساب را فعال کنید.']);
        if(!RateLimiter::attempt('centre-account-test:'.$centre->id.':'.$r->user()->id,1,fn()=>true,60))return back()->withErrors(['phone'=>'برای آزمایش مجدد ۶۰ ثانیه صبر کنید.']);
        $p=CentreSmsPattern::where('centre_id',$centre->id)->where('account_id',$a->id)->where('is_active',true)->orderByRaw("CASE WHEN id = ? THEN 0 WHEN purpose = 'otp' THEN 1 ELSE 2 END",[(int)(AuthSmsSetting::forCentre($centre->id)?->pattern_id??0)])->orderBy('id')->first();
        $row=SmsMessage::create(['centre_id'=>$centre->id,'phone_number'=>$phone,'type'=>'account_test','body'=>'آزمایش اتصال پیامکی','status'=>'sending','attempts'=>1,'last_attempt_at'=>now(),'delivery_driver'=>$a->driver,'created_by'=>$r->user()->id]);
        try{
            if($p){
                $temp=new AuthSmsSetting;
                $temp->fill(['driver'=>$a->driver,'api_key'=>$a->api_key,'sender'=>$a->sender,'pattern'=>$p->pattern,'variable'=>$p->variable,'send_enabled'=>true,'login_enabled'=>true]);
                $id=$sms->send($temp,$phone,$p->purpose==='otp'?(string)random_int(100000,999999):'آزمایش اتصال');
            }else $id=$plain->sendPlain($a->driver,(string)$a->api_key,$a->sender,$phone,'آزمایش اتصال پیامکی انشا');
            $row->update(['status'=>'sent','sent_at'=>now(),'provider_message_id'=>$id]);
            $a->update(['last_test_status'=>'sent','last_test_at'=>now()]);
        }catch(\Throwable){
            $row->update(['status'=>'failed','last_error'=>'ارسال آزمایشی پذیرفته نشد.']);
            $a->update(['last_test_status'=>'failed','last_test_at'=>now()]);
            return back()->withErrors(['phone'=>'ارسال آزمایشی پذیرفته نشد؛ حساب و قالب فعال آن را بررسی کنید.']);
        }
        return $this->redirectTo($centre,'accounts','پیامک آزمایشی پذیرفته شد؛ دریافت آن را بررسی کنید. کد آزمایشی قابل استفاده برای ورود نیست.');
    }
    public function pattern(Request $r,Centre $centre){
        $this->authorizeCentre($r,$centre);
        $d=$r->validate(['id'=>'nullable|integer','account_id'=>'required|integer','label'=>'required|string|max:120','pattern'=>'required|string|max:120','variable'=>'required|regex:/^[A-Za-z_][A-Za-z0-9_]{0,63}$/','is_active'=>'nullable|boolean','purpose'=>'nullable|in:'.implode(',',array_keys(CentreSmsTemplates::PURPOSES))]);
        DB::transaction(function()use($r,$centre,$d){
            $s=$this->lockPolicy($centre);$a=CentreSmsAccount::where('centre_id',$centre->id)->findOrFail($d['account_id']);
            $p=isset($d['id'])?CentreSmsPattern::where('centre_id',$centre->id)->findOrFail($d['id']):new CentreSmsPattern;
            if($r->boolean('is_active')&& !AuthSmsService::validConfiguration($a->driver,$a->api_key,$a->sender,$d['pattern'],$d['variable']))throw ValidationException::withMessages(['variable'=>'پارامترهای الگو برای این ارائه‌دهنده معتبر نیستند. کاوه‌نگار: token؛ SMS.ir: شناسه عددی؛ IPPanel/فراز: فرستنده و نام متغیر.']);
            $purpose=$d['purpose']??'otp';
            if($r->boolean('is_active') && !in_array($purpose,['otp','custom'],true)){
                $used=CentreSmsPattern::where('centre_id',$centre->id)->where('purpose',$purpose)->where('is_active',true);
                if($p->exists)$used->where('id','!=',$p->id);
                if($used->exists())throw ValidationException::withMessages(['purpose'=>'برای این رویداد یک قالب فعال وجود دارد؛ ابتدا آن را غیرفعال کنید.']);
            }
            $p->centre_id=$centre->id;$p->fill(['account_id'=>$a->id,'label'=>$d['label'],'purpose'=>$purpose,'pattern'=>$d['pattern'],'variable'=>$d['variable'],'is_active'=>$r->boolean('is_active')]);$p->save();$this->touch($s);
        });
        return $this->redirectTo($centre,'patterns','پترن ذخیره شد.');
    }
    public function deletePattern(Request $r,Centre $centre,int $pattern){
        $this->authorizeCentre($r,$centre);
        DB::transaction(function()use($centre,$pattern){
            $s=$this->lockPolicy($centre);
            $p=CentreSmsPattern::where('centre_id',$centre->id)->findOrFail($pattern);
            if((int)$s->pattern_id===$p->id)throw ValidationException::withMessages(['pattern'=>'ابتدا قالب ورود را در سیاست ورود تغییر دهید یا انتخاب آن را بردارید.']);
            $p->delete();$this->touch($s);
        });
        return $this->redirectTo($centre,'patterns','قالب حذف شد.');
    }
    public function policy(Request $r,Centre $centre){
        $this->authorizeCentre($r,$centre);$d=$r->validate(['pattern_id'=>'nullable|integer','send_enabled'=>'nullable|boolean','login_enabled'=>'nullable|boolean','registration_enabled'=>'nullable|boolean']);
        DB::transaction(function()use($r,$centre,$d){
            $s=$this->lockPolicy($centre);
            if(!empty($d['pattern_id']))CentreSmsPattern::where('centre_id',$centre->id)->where('purpose','otp')->findOrFail($d['pattern_id']);
            $s->fill(['pattern_id'=>$d['pattern_id']??null,'send_enabled'=>$r->boolean('send_enabled'),'login_enabled'=>$r->boolean('login_enabled'),'registration_enabled'=>$r->boolean('registration_enabled')]);
            if(($s->login_enabled && !$s->resolved()->ready())||($s->registration_enabled&&!$s->login_enabled))throw ValidationException::withMessages(['pattern_id'=>'برای فعال‌سازی، ارسال پیامک، حساب و پترن معتبر و فعال لازم است.']);
            $s->revision++;$s->save();
        });
        Audit::record('سیاست ورود پیامکی مرکز تغییر کرد',$r,'info',['centre_id'=>$centre->id],null,'centre.auth.sms.policy');
        return $this->redirectTo($centre,'otp','تنظیمات ورود همین مرکز ذخیره شد.');
    }
    /** Independent global settings: no mutable centre policy can change these credentials. */
    public function trustedGateway(Request $r,Centre $centre){
        $this->authorizeCentre($r,$centre);
        abort_unless($this->canManageTrustedGateway($r),403);
        $d=$r->validate(['mode'=>'required|in:save,disable,copy_tested','confirm_trust'=>'nullable|boolean','api_key'=>'nullable|string|max:2048','sender'=>'nullable|regex:/^\+?[0-9]{3,30}$/','pattern'=>'nullable|string|max:120','variable'=>'nullable|regex:/^[A-Za-z_][A-Za-z0-9_]{0,63}$/']);
        if($d['mode']!=='disable' && !$r->boolean('confirm_trust'))throw ValidationException::withMessages(['confirm_trust'=>'تأیید کنید حساب IPPanel فقط تحت کنترل مدیر کل است و کاربران مرکز به محتوای پیامک‌های آن دسترسی ندارند.']);
        DB::transaction(function()use($d,$centre,$r){
            $s=AuthSmsSetting::whereKey(1)->whereNull('centre_id')->lockForUpdate()->firstOrFail();
            if($d['mode']==='disable'){
                $s->fill(['send_enabled'=>false,'login_enabled'=>false,'registration_enabled'=>false]);
            }elseif($d['mode']==='copy_tested'){
                // Explicit super-admin ownership attestation is required. Copy a fixed
                // snapshot, never make global authentication depend on a mutable centre account.
                $local=AuthSmsSetting::where('centre_id',$centre->id)->lockForUpdate()->first();
                $source=$local?->resolved();
                $phone=PhoneNormalizer::normalize(User::findOrFail($r->user()->id)->phone);
                if(!$source?->ready() || $source->driver!=='sms_ippanel' ||
                    !AuthSmsChallenge::where('setting_id',$local->id)->where('centre_id',$centre->id)
                        ->where('revision',$local->revision)->where('phone',$phone)->where('status','test_sent')->exists()){
                    throw ValidationException::withMessages(['confirm_trust'=>'ابتدا با تنظیمات فعلی IPPanel مرکز، به شماره ثبت‌شده حساب خود پیامک آزمایشی بفرستید.']);
                }
                $s->fill(['api_key'=>$source->api_key,'sender'=>$source->sender,'pattern'=>$source->pattern,'variable'=>$source->variable,'send_enabled'=>true,'login_enabled'=>true,'registration_enabled'=>false]);
            }else{
                if(filled($d['api_key']??null))$s->api_key=$d['api_key'];
                $s->sender=$d['sender']??null;$s->pattern=$d['pattern']??null;$s->variable=$d['variable']??'code';
                if(!AuthSmsService::validConfiguration('sms_ippanel',$s->api_key,$s->sender,$s->pattern,$s->variable))throw ValidationException::withMessages(['pattern'=>'کلید، فرستنده، پترن و نام متغیر IPPanel را کامل کنید.']);
                $s->fill(['send_enabled'=>true,'login_enabled'=>true,'registration_enabled'=>false]);
            }
            $s->revision++;$s->save();
        });
        Audit::record('سیاست پیامک حساب‌های سراسری تغییر کرد',$r,'warning',['centre_id'=>$centre->id,'mode'=>$d['mode']],null,'auth.sms.trusted.gateway');
        return $this->redirectTo($centre,'accounts',$d['mode']==='disable'?'ورود پیامکی سراسری غیرفعال شد.':'اتصال مستقل حساب‌های سراسری ذخیره شد؛ اکنون ارسال به شماره حساب خود را آزمایش کنید.');
    }
    public function testOwn(Request $r,Centre $centre,AuthSmsService $sms){
        $this->authorizeCentre($r,$centre);
        $user=User::findOrFail($r->user()->id);
        $phone=PhoneNormalizer::normalize($user->phone);
        $decision=AuthSmsScope::decision($phone);$s=$decision['settings'];
        if(!$s?->ready() || (int)$decision['user']?->id!==(int)$user->id)return back()->withErrors(['phone'=>'اتصال ورود حساب شما هنوز آماده نیست؛ وضعیت و اتصال انتخاب‌شده را در همین صفحه بررسی کنید.']);
        if(!RateLimiter::attempt('auth-sms-own-test:'.$user->id,1,fn()=>true,60))return back()->withErrors(['phone'=>'برای آزمایش مجدد ۶۰ ثانیه صبر کنید.']);
        $stage='challenge_create';
        try{$sms->issue($s,$phone,(int)$user->id,true,$stage);}
        catch(\Throwable){return back()->withErrors(['phone'=>'ارسال آزمایشی از مسیر ورود حساب شما پذیرفته نشد؛ اعتبار حساب، فرستنده، پترن و متغیر را در پنل پیامکی بررسی کنید.']);}
        return $this->redirectTo($centre,'accounts','درخواست آزمایشی با همان مسیر واقعی ورود حساب شما پذیرفته شد. دریافت پیامک را بررسی کنید؛ کد آزمایشی برای ورود معتبر نیست.');
    }
    public function test(Request $r,Centre $centre,AuthSmsService $sms){
        $this->authorizeCentre($r,$centre);$r->merge(['phone'=>PhoneNormalizer::normalize((string)$r->input('phone'))]);
        $phone=$r->validate(['phone'=>['required',new IranianMobile]])['phone'];$s=AuthSmsSetting::forCentre($centre->id)?->resolved();
        if(!$s?->ready())return back()->withErrors(['phone'=>'ابتدا حساب، پترن و ورود پیامکی مرکز را فعال کنید.']);
        if(!RateLimiter::attempt('centre-auth-sms-test:'.$centre->id.':'.$phone,1,fn()=>true,60))return back()->withErrors(['phone'=>'برای آزمایش مجدد ۶۰ ثانیه صبر کنید.']);
        $stage='challenge_create';
        try{$sms->issue($s,$phone,null,true,$stage);}catch(\Throwable){return back()->withErrors(['phone'=>'ارسال آزمایشی تأیید نشد.']);}
        $message='اتصال مرکز، پیامک آزمایشی را پذیرفت؛ کد آزمایشی برای ورود معتبر نیست.';
        // A test of this centre is not proof that the recipient's login is routed here.
        $own=User::findOrFail($r->user()->id);
        if(PhoneNormalizer::normalize($own->phone)===$phone){
            try {
                $actual=AuthSmsScope::decision($phone)['settings'];
                if(!$actual?->ready() || (int)$actual->id!==(int)$s->id)
                    $message.=' اتصال واقعی ورود حساب شما با اتصال آزمایش‌شده مرکز متفاوت است؛ بخش «وضعیت واقعی ورود حساب من» را بررسی کنید.';
            } catch (\Throwable) {
                $message.=' وضعیت مسیر ورود حساب شما هنوز بررسی نشده است.';
            }
        }
        return back()->with('success',$message);
    }
}
