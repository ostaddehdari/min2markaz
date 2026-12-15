<?php
namespace App\Http\Controllers;
use App\Models\{AuthSmsSetting,AuthSmsChallenge,SmsMessage};
use App\Rules\IranianMobile;
use App\Services\AuthSmsService;
use App\Support\{Audit,PhoneNormalizer};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class AdminAuthSmsController extends Controller {
    private function authorizeAdmin(Request $r): void {
        abort_unless($r->user()->isSuperAdmin() && !$r->session()->has('impersonator_id') && !$r->session()->has('admin_centre_id'),403);
    }
    public function index(Request $r) {
        $this->authorizeAdmin($r);
        $settings=AuthSmsSetting::current();
        $tab=in_array($r->query('tab'),['settings','otp','queue','report'],true)?$r->query('tab'):'settings';
        $status=$r->query('status'); $phone=PhoneNormalizer::normalize(is_string($r->query('phone'))?$r->query('phone'):'');
        $query=AuthSmsChallenge::query()->when($phone,fn($q)=>$q->where('phone','like',$phone.'%'));
        if(is_string($status) && in_array($status,['sending','sent','failed','verified','consumed','locked','cancelled','expired','test_sent','test_failed'],true)) $query->where('status',$status);
        $logs=$query->latest('id')->paginate(25)->withQueryString();
        $queue=SmsMessage::query()->select(['id','centre_id','branch_id','type','phone_number','status','attempts','provider_message_id','created_at'])->latest('id')->paginate(25,['*'],'queue_page')->withQueryString();
        $stats=AuthSmsChallenge::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total','status');
        return view('admin.auth-sms',compact('settings','tab','logs','queue','stats'));
    }
    public function update(Request $r) {
        $this->authorizeAdmin($r);
        $data=$r->validate(['api_key'=>'nullable|string|max:2048','sender'=>'nullable|regex:/^\+?[0-9]{3,30}$/','pattern'=>'nullable|string|max:120','variable'=>'required|regex:/^[A-Za-z_][A-Za-z0-9_]{0,63}$/','send_enabled'=>'nullable|boolean','login_enabled'=>'nullable|boolean','registration_enabled'=>'nullable|boolean']);
        DB::transaction(function()use($r,$data){
            $s=AuthSmsSetting::whereKey(1)->whereNull('centre_id')->lockForUpdate()->firstOrFail();
            if(filled($data['api_key']??null))$s->api_key=$data['api_key'];
            $s->fill(['sender'=>$data['sender']??null,'pattern'=>$data['pattern']??null,'variable'=>$data['variable'],'send_enabled'=>$r->boolean('send_enabled'),'login_enabled'=>$r->boolean('login_enabled'),'registration_enabled'=>$r->boolean('registration_enabled')]);
            if($s->registration_enabled && !$s->login_enabled) throw ValidationException::withMessages(['registration_enabled'=>'برای ثبت‌نام پیامکی، ورود پیامکی را فعال کنید.']);
            if(($s->send_enabled || $s->login_enabled) && (!filled($s->api_key)||!filled($s->sender)||!filled($s->pattern))) throw ValidationException::withMessages(['api_key'=>'کلید، فرستنده و کد پترن را کامل کنید.']);
            if($s->login_enabled && !$s->send_enabled) throw ValidationException::withMessages(['send_enabled'=>'برای ورود پیامکی، ارسال پیامک باید فعال باشد.']);
            $s->revision++; $s->save();
        });
        Audit::record('تنظیمات پیامک ورود تغییر کرد',$r,'info',[],null,'auth.sms.settings');
        return redirect()->route('admin.auth-sms.index')->with('success','تنظیمات پیامک ذخیره شد.');
    }
    public function test(Request $r,AuthSmsService $sms) {
        $this->authorizeAdmin($r);
        $r->merge(['phone'=>PhoneNormalizer::normalize((string)$r->input('phone'))]);
        $phone=$r->validate(['phone'=>['required',new IranianMobile]])['phone'];
        $s=AuthSmsSetting::current();
        if(!$s->ready())return back()->withErrors(['phone'=>'ابتدا تنظیمات را ذخیره و ارسال و ورود پیامکی را فعال کنید.']);
        $stage='challenge_create';
        try {$sms->issue($s,$phone,null,true,$stage);}
        catch(\Throwable){return back()->withErrors(['phone'=>'ارسال آزمایشی تأیید نشد. کلید، خط، پترن یا اعتبار حساب را بررسی کنید.']);}
        return back()->with('success','IPPanel درخواست آزمایشی را پذیرفت. این کد برای ورود معتبر نیست.');
    }
}
