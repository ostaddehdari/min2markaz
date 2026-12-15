<?php
namespace App\Http\Controllers;
use App\Models\{Centre,CentreIntegration,GlobalIntegration};
use App\Services\{IntegrationCatalog,ActiveIntegration};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Validation\ValidationException;
class IntegrationController extends Controller {
    public function index(Request $request,Centre $centre) {
        $this->authorizeCentre($request,$centre);
        if($request->query('tab')==='sms')return redirect()->route('centres.auth-sms.index',[$centre,'tab'=>'accounts']);
        $integrations=CentreIntegration::where('centre_id',$centre->id)->get()->keyBy('driver');
        $shared=GlobalIntegration::all()->keyBy('driver');
        $catalog=IntegrationCatalog::all();
        $active=[];
        foreach(['payment','ai'] as $cat)$active[$cat]=app(ActiveIntegration::class)->selected($centre->id,$cat)?->driver;
        $voipPanel=app(\App\Http\Controllers\Voip\VoipCentreController::class)->data((int)$centre->id);
        $numbers=DB::table('integration_virtual_numbers')->where(fn($q)=>$q->where('centre_id',$centre->id)->orWhere(fn($x)=>$x->whereNull('centre_id')->where('is_global',true)))->orderBy('id','desc')->get();
        return view('centres.integrations',array_merge(compact('centre','integrations','shared','catalog','active','numbers'),$voipPanel));
    }
    public function update(Request $request,Centre $centre,string $driver) {
        $this->authorizeCentre($request,$centre);
        $provider=IntegrationCatalog::get($driver);abort_unless($provider,404);
        abort_if($provider['category']==='sms',403);
        $data=$request->validate([
            'is_active'=>'nullable|boolean','is_global'=>'nullable|boolean','endpoint'=>'nullable|url:http,https|max:500',
            'sender'=>'nullable|string|max:50','assessment_portal_url'=>'nullable|url:http,https|max:1000',
            'model'=>'nullable|string|max:120','api_key'=>'nullable|string|max:2000','merchant_id'=>'nullable|string|max:200',
            'terminal_id'=>'nullable|string|max:100','username'=>'nullable|string|max:200','password'=>'nullable|string|max:200',
            'organization'=>'nullable|string|max:120','pattern'=>'nullable|string|max:120','variable'=>'nullable|regex:/^[A-Za-z_][A-Za-z0-9_]{0,63}$/',
        ]);
        $global=$request->boolean('is_global');
        abort_if($global&&!$request->user()->isSuperAdmin(),403,'تنظیم سراسری فقط برای مدیرکل مجاز است.');
        $enabled=$request->boolean('is_active');
        if($enabled&&!$provider['supported'])throw ValidationException::withMessages(['integration'=>'این ارائه‌دهنده در فهرست موجود است، اما آداپتور عملیاتی آن هنوز پیاده‌سازی نشده است.']);
        $model=$global?GlobalIntegration::class:CentreIntegration::class;
        $integration=$global? $model::firstOrNew(['driver'=>$driver]):$model::firstOrNew(['centre_id'=>$centre->id,'driver'=>$driver]);
        $settings=$integration->settings??[];
        foreach(['endpoint','sender','model','assessment_portal_url','organization','pattern','variable'] as $key)if(array_key_exists($key,$data))$settings[$key]=$data[$key];
        // Never send credentials to a user-provided endpoint at a private/loopback address.
        if(!empty($settings['endpoint']))$this->checkPublicUrl($settings['endpoint']);
        $secrets=$integration->secret_payload?:[];
        foreach(['api_key','merchant_id','terminal_id','username','password'] as $key)if(filled($data[$key]??null))$secrets[$key]=$data[$key];
        if($driver==='wordpress'&&$enabled&&mb_strlen((string)($secrets['api_key']??''))<32)
            throw ValidationException::withMessages(['integration'=>'کلید WordPress حداقل ۳۲ کاراکتر نیاز دارد.']);
        if($enabled&&$provider['category']==='ai'&&$driver!=='whisper'&&empty($settings['model']))
            throw ValidationException::withMessages(['model'=>'برای سرویس هوش مصنوعی مدل را مشخص کنید.']);
        if($enabled&&$provider['category']==='ai'&&in_array($driver,['ai_custom','ai_gapgpt','ai_together','ai_fireworks'],true)&&empty($settings['endpoint']))
            throw ValidationException::withMessages(['endpoint'=>'برای ارائه‌دهنده انتخابی نشانی کامل API (تا مسیر chat/completions) الزامی است.']);
        if($enabled&&$driver==='whisper'&&empty($settings['endpoint']))
            throw ValidationException::withMessages(['endpoint'=>'برای Whisper نشانی کامل API تبدیل صوت به متن الزامی است.']);
        if($enabled&&$provider['category']!=='system'&&$provider['category']!=='phone'){
            $required=match($provider['adapter']){'mellat','pasargad_dorsa'=>['terminal_id','username','password'],'zarinpal'=>['merchant_id'],default=>['api_key']};
            foreach($required as $key)if(empty($secrets[$key]))throw ValidationException::withMessages(['integration'=>'اطلاعات سرویس فعال ناقص است: '.$key]);
        }
        DB::transaction(function()use($global,$centre,$provider,$driver,$integration,$settings,$secrets,$enabled){
            if($enabled&&$provider['category']!=='system'){
                $keys=array_keys(IntegrationCatalog::group($provider['category']));
                if($global)GlobalIntegration::whereIn('driver',$keys)->where('driver','!=',$driver)->update(['is_active'=>false]);
                else CentreIntegration::where('centre_id',$centre->id)->whereIn('driver',$keys)->where('driver','!=',$driver)->update(['is_active'=>false]);
            }
            $integration->is_active=$enabled;
            $integration->settings=$settings;
            $integration->secret_payload=$secrets;
            $integration->save();
        });
        return back()->with('success','تنظیمات ذخیره شد. در هر دسته، فقط یک سرویس برای این محدوده فعال است.');
    }
    public function check(Request $request,Centre $centre,string $driver){
        $this->authorizeCentre($request,$centre);abort_unless(IntegrationCatalog::get($driver),404);abort_if(IntegrationCatalog::get($driver)['category']==='sms',403);
        $global=$request->boolean('global');if($global)abort_unless($request->user()->isSuperAdmin(),403);
        $integration=$global?GlobalIntegration::where('driver',$driver)->firstOrFail():CentreIntegration::where('centre_id',$centre->id)->where('driver',$driver)->firstOrFail();
        try {
            $adapter=IntegrationCatalog::get($driver)['adapter'];
            if(!$adapter)throw new \RuntimeException('آداپتور این ارائه‌دهنده هنوز موجود نیست.');
            if($adapter==='kavenegar')Http::timeout(15)->get('https://api.kavenegar.com/v1/'.rawurlencode((string)$integration->secret('api_key')).'/account/info.json')->throw();
            elseif($adapter==='mellat'){abort_unless(class_exists(\SoapClient::class),422,'SOAP فعال نیست.');foreach(['terminal_id','username','password'] as $key)abort_unless(filled($integration->secret($key)),422,'اطلاعات ملت ناقص است.');}
            elseif($adapter==='zarinpal')abort_unless(filled($integration->secret('merchant_id')),422,'Merchant ID موجود نیست.');
            elseif($adapter==='pasargad_dorsa'){ foreach(['terminal_id','username','password'] as $key)abort_unless(filled($integration->secret($key)),422,'اطلاعات پاسارگاد ناقص است.'); }
            elseif($adapter==='wordpress')abort_unless(filled($integration->secret('api_key')),422,'کلید API موجود نیست.');
            elseif($adapter==='whisper')abort_unless(filled(data_get($integration->settings,'endpoint')),422,'Endpoint موجود نیست.');
            elseif(in_array($adapter,['openai_compatible','gemini','claude'],true)){
                abort_unless($integration->is_active,422,'برای تست واقعی ابتدا سرویس را فعال کنید.');
                $result=app(\App\Services\ActiveAiProvider::class)->generate($centre->id,'برای آزمون اتصال فقط واژه OK را برگردان.');
                abort_unless(trim($result)!=='',502,'پاسخ مدل خالی است.');
                $integration->update(['last_checked_at'=>now(),'last_status'=>'ok','last_error'=>null]);
                return back()->with('success','مدل فعال پاسخ واقعی برگرداند.');
            }
            else abort_unless(filled($integration->secret('api_key')),422,'API Key ثبت نشده است.');
            $integration->update(['last_checked_at'=>now(),'last_status'=>$adapter==='kavenegar'?'ok':'configured','last_error'=>null]);
            return back()->with('success',$adapter==='kavenegar'?'اتصال کاوه‌نگار بررسی شد.':'ساختار تنظیمات بررسی شد؛ برای تأیید اتصال واقعی، تراکنش/درخواست آزمایشی لازم است.');
        }catch(\Throwable $e){$integration->update(['last_checked_at'=>now(),'last_status'=>'failed','last_error'=>mb_substr($e->getMessage(),0,1000)]);return back()->withErrors(['integration'=>'بررسی ناموفق: '.$e->getMessage()]);}
    }
    public function storeNumber(Request $request,Centre $centre){
        $this->authorizeCentre($request,$centre);
        $data=$request->validate(['label'=>'required|string|max:120','number'=>'required|string|max:50','provider'=>'nullable|string|max:100','is_global'=>'nullable|boolean','is_active'=>'nullable|boolean']);
        $global=$request->boolean('is_global');abort_if($global&&!$request->user()->isSuperAdmin(),403);
        DB::transaction(function()use($request,$centre,$data,$global){
            if($request->boolean('is_active'))DB::table('integration_virtual_numbers')->where('centre_id',$global?null:$centre->id)->update(['is_active'=>false]);
            DB::table('integration_virtual_numbers')->insert(['centre_id'=>$global?null:$centre->id,'label'=>$data['label'],'number'=>$data['number'],'provider'=>$data['provider']??null,'route'=>null,'is_global'=>$global,'is_active'=>$request->boolean('is_active'),'created_at'=>now(),'updated_at'=>now()]);
        });return back()->with('success','شماره مجازی ذخیره شد. استفاده عملی از آن نیازمند وب‌هوک/آداپتور اپراتور است.');
    }
    public function selectNumber(Request $request,Centre $centre,int $number){
        $this->authorizeCentre($request,$centre);
        $row=DB::table('integration_virtual_numbers')->where('id',$number)->first();abort_unless($row,404);
        abort_unless((int)$row->centre_id===(int)$centre->id||($row->is_global&&$request->user()->isSuperAdmin()),403);
        DB::transaction(function()use($row,$number){
            DB::table('integration_virtual_numbers')->where('centre_id',$row->centre_id)->update(['is_active'=>false]);
            DB::table('integration_virtual_numbers')->where('id',$number)->update(['is_active'=>true,'updated_at'=>now()]);
        });return back()->with('success','شماره پیش‌فرض انتخاب شد.');
    }
    private function checkPublicUrl(string $url):void {
        $u=parse_url($url);$host=strtolower((string)($u['host']??''));
        if(($u['scheme']??'')!=='https'||!$host||!empty($u['user'])||!empty($u['pass'])||in_array($host,['localhost','metadata.google.internal'],true)||str_ends_with($host,'.local'))
            throw ValidationException::withMessages(['endpoint'=>'فقط نشانی عمومی HTTPS بدون مشخصات کاربر پذیرفته می‌شود.']);
        $ips=filter_var($host,FILTER_VALIDATE_IP)?[$host]:(gethostbynamel($host)?:[]);
        if(!$ips)throw ValidationException::withMessages(['endpoint'=>'نام دامنه Endpoint قابل شناسایی نیست.']);
        foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))throw ValidationException::withMessages(['endpoint'=>'Endpoint نباید به شبکه داخلی یا محلی اشاره کند.']);
    }
    private function authorizeCentre(Request $request,Centre $centre):void {
        abort_unless($request->user()->hasPermission('integrations.manage')&&($request->user()->isSuperAdmin()||(int)$request->user()->centre_id===(int)$centre->id),403);
    }
}
