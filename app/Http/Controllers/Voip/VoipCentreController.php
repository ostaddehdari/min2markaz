<?php
namespace App\Http\Controllers\Voip;

use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Voip\{ScenarioTemplate,ShiftRoster,VoipAuthorizer,VoipWebhookGuard};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt,DB};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** VoIP 0.46.0: multi-DID settings, shared SIP pool, mobile credentials and shift snapshots. */
final class VoipCentreController extends Controller
{
    public function ensure(int $centreId): void
    {
        // Compatibility row for v0.45 reservation locking. All PBX configuration is in voip_lines.
        DB::table('voip_centre_settings')->insertOrIgnore([
            'centre_id'=>$centreId,'line_title'=>'خط مرکز',
            'webhook_token_enc'=>Crypt::encryptString(bin2hex(random_bytes(32))),
            'event_token_enc'=>Crypt::encryptString(bin2hex(random_bytes(32))),
            'enabled'=>false,'created_at'=>now(),'updated_at'=>now(),
        ]);
        if (!DB::table('voip_shift_schedules')->where('centre_id',$centreId)->exists()) {
            foreach ([['صبح','06:00:00'],['عصر','14:00:00']] as [$label,$time])
                DB::table('voip_shift_schedules')->insertOrIgnore([
                    'centre_id'=>$centreId,'label'=>$label,'starts_at'=>$time,
                    'enabled'=>true,'created_at'=>now(),'updated_at'=>now(),
                ]);
        }
    }

    public function data(int $centreId): array
    {
        $this->ensure($centreId);
        $lines=DB::table('voip_lines')->where('centre_id',$centreId)->orderBy('id')->get();
        $accounts=DB::table('voip_sip_accounts')->where('centre_id',$centreId)->orderBy('extension')->get();
        $staff=DB::table('users as u')->join('user_role_centres as ur','ur.user_id','=','u.id')
            ->join('roles as r','r.id','=','ur.role_id')
            ->where('ur.centre_id',$centreId)->where('r.slug','counselor')->where('u.is_active',true)
            ->whereNull('u.deleted_at')->select('u.id','u.name')->distinct()->orderBy('u.name')->get();
        $devices=DB::table('voip_device_tokens as d')->join('users as u','u.id','=','d.user_id')
            ->where('d.centre_id',$centreId)->whereNull('d.revoked_at')
            ->select('d.id','d.device_label','d.created_at','d.last_used_at','u.name as user_name')->orderByDesc('d.id')->get();
        $shifts=DB::table('voip_shift_schedules')->where('centre_id',$centreId)->orderBy('starts_at')->get();
        $activeShift=app(ShiftRoster::class)->activeShift($centreId);
        $roster=collect();
        if($activeShift) $roster=DB::table('voip_shift_roster as r')->join('users as u','u.id','=','r.advisor_user_id')
            ->where('r.centre_id',$centreId)->where('r.shift_id',$activeShift['shift']->id)
            ->where('r.shift_date',$activeShift['start']->toDateString())
            ->select('r.*','u.name as advisor_name')->orderBy('r.next_appointment_at')->get();
        $scripts=DB::table('voip_script_drafts')->where('centre_id',$centreId)->whereNotNull('line_id')
            ->orderByDesc('id')->limit(40)->get()->groupBy('line_id');
        $logs=DB::table('voip_webhook_logs as l')->leftJoin('voip_lines as n','n.id','=','l.line_id')
            ->where('l.centre_id',$centreId)->select('l.*','n.title as line_title')
            ->orderByDesc('l.id')->limit(80)->get();
        $leases=DB::table('voip_call_leases as l')->join('voip_sip_accounts as s','s.id','=','l.sip_account_id')
            ->join('users as u','u.id','=','l.advisor_user_id')
            ->leftJoin('voip_lines as n','n.id','=','l.line_id')
            ->where('l.centre_id',$centreId)->select('l.*','s.extension','u.name as advisor_name','n.title as line_title')
            ->orderByDesc('l.id')->limit(30)->get();
        return compact('lines','accounts','staff','devices','shifts','activeShift','roster','scripts','logs','leases');
    }

    public function line(Request $request, Centre $centre)
    {
        VoipAuthorizer::manage($request,$centre);
        $this->ensure((int)$centre->id);
        $v=$request->validate([
            'line_id'=>'nullable|integer|min:1',
            'title'=>'required|string|max:120',
            'did'=>['required','string','max:50','regex:/^\+?[0-9]{4,20}$/D'],
            'provider'=>'nullable|string|max:100',
            'sip_server'=>['nullable','string','max:200','regex:/^[a-zA-Z0-9.:-]+$/D'],
            'sip_username'=>'nullable|string|max:100','sip_password'=>'nullable|string|max:200',
            'max_channels'=>'nullable|integer|min:1|max:10000','max_users'=>'nullable|integer|min:1|max:10000',
            'scenario'=>['required',Rule::in(['appointment_5','disabled'])],
            'allowed_ips'=>'nullable|string|max:4000','enabled'=>'nullable|boolean',
        ]);
        $allowed=trim((string)($v['allowed_ips']??''));
        $enabled=$request->boolean('enabled');
        if($allowed!=='' && !VoipWebhookGuard::validList($allowed))
            throw ValidationException::withMessages(['allowed_ips'=>'IP یا CIDR معتبر با جداکننده ویرگول یا خط جدید وارد کنید.']);
        if($enabled && $allowed==='')
            throw ValidationException::withMessages(['allowed_ips'=>'برای فعال‌سازی وب‌هوک بدون توکن، IP ثابت مرکز تلفن الزامی است.']);
        $id=DB::transaction(function()use($centre,$v,$enabled,$allowed){
            // All changes for a centre serialize with call leases.
            DB::table('voip_centre_settings')->where('centre_id',$centre->id)->lockForUpdate()->first();
            $existing=null;
            if(!empty($v['line_id'])) {
                $existing=DB::table('voip_lines')->where('centre_id',$centre->id)->where('id',$v['line_id'])->first();
                abort_unless($existing,404);
                if($existing->did!==$v['did'] && DB::table('voip_call_leases')->where('line_id',$existing->id)
                    ->whereIn('state',['ringing','answered'])->exists())
                    throw ValidationException::withMessages(['did'=>'شماره تماس فعال دارد و فعلاً قابل ویرایش نیست.']);
            }
            if(DB::table('voip_lines')->where('centre_id',$centre->id)->where('did',$v['did'])
                ->when($existing,fn($q)=>$q->where('id','!=',$existing->id))->exists())
                throw ValidationException::withMessages(['did'=>'این شماره قبلاً برای مرکز ثبت شده است.']);
            if($enabled && $v['scenario']==='appointment_5' && !DB::table('voip_sip_accounts')
                ->where('centre_id',$centre->id)->where('enabled',true)->exists())
                throw ValidationException::withMessages(['enabled'=>'ابتدا حداقل یک داخلی SIP فعال ثبت کنید.']);
            if($enabled && (!filled($v['sip_server']??null) || !filled($v['sip_username']??null) ||
                (!filled($v['sip_password']??null) && !$existing?->sip_password_enc)))
                throw ValidationException::withMessages(['sip_password'=>'برای فعال‌سازی اطلاعات کامل سرویس SIP الزامی است.']);
            $public=DB::table('integration_virtual_numbers')->where('centre_id',$centre->id)
                ->where('number',$v['did'])->first();
            if(!$public) {
                $numberId=DB::table('integration_virtual_numbers')->insertGetId([
                    'centre_id'=>$centre->id,'label'=>$v['title'],'number'=>$v['did'],
                    'provider'=>$v['provider']??'Simotel','route'=>null,'is_global'=>false,
                    'is_active'=>false,'created_at'=>now(),'updated_at'=>now(),
                ]);
            } else $numberId=$public->id;
            $values=[
                'centre_id'=>$centre->id,'virtual_number_id'=>$numberId,'title'=>$v['title'],
                'did'=>$v['did'],'provider'=>$v['provider']??null,
                'sip_server'=>$v['sip_server']??null,'sip_username'=>$v['sip_username']??null,
                'max_channels'=>$v['max_channels']??null,'max_users'=>$v['max_users']??null,
                'scenario'=>$v['scenario'],'allowed_ips'=>$allowed,
                'enabled'=>$enabled,'updated_at'=>now(),
            ];
            if(filled($v['sip_password']??null)) $values['sip_password_enc']=Crypt::encryptString($v['sip_password']);
            if($existing) DB::table('voip_lines')->where('id',$existing->id)->update($values);
            else $numberIdNew=DB::table('voip_lines')->insertGetId($values+['created_at'=>now()]);
            // Legacy centre flag remains a concurrency lock but is derived from multi-line state.
            DB::table('voip_centre_settings')->where('centre_id',$centre->id)->update([
                'enabled'=>DB::table('voip_lines')->where('centre_id',$centre->id)->where('enabled',true)->exists(),
                'updated_at'=>now(),
            ]);
            return $existing?->id ?? $numberIdNew;
        },3);
        return redirect()->to(url('/centres/'.$centre->id.'/integrations?tab=phone&voip_tab=lines&edit_line='.$id))
            ->with('success','اطلاعات خط ذخیره شد؛ برای هر خط وب‌هوک مستقل و بدون توکن ساخته شده است.');
    }

    public function sipAccount(Request $request,Centre $centre)
    {
        VoipAuthorizer::manage($request,$centre);
        $v=$request->validate([
            'account_id'=>'nullable|integer|min:1',
            'extension'=>['required','string','regex:/^[0-9]{1,8}$/D'],
            'sip_host'=>['required','string','max:200','regex:/^[a-zA-Z0-9.:-]+$/D'],
            'sip_username'=>'required|string|max:100','sip_password'=>'nullable|string|max:200',
            'transport'=>['required',Rule::in(['tls','tcp','udp'])],
            'enabled'=>'nullable|boolean',
        ]);
        DB::transaction(function()use($v,$centre,$request){
            $settings=DB::table('voip_centre_settings')->where('centre_id',$centre->id)->lockForUpdate()->first();
            $existing=empty($v['account_id'])?null:DB::table('voip_sip_accounts')
                ->where('centre_id',$centre->id)->where('id',$v['account_id'])->first();
            if(!empty($v['account_id'])) abort_unless($existing,404);
            if(!$existing && DB::table('voip_sip_accounts')->where('centre_id',$centre->id)->count()>=1000)
                throw ValidationException::withMessages(['extension'=>'حداکثر ۱۰۰۰ داخلی در هر مرکز قابل ثبت است.']);
            if(DB::table('voip_sip_accounts')->where('centre_id',$centre->id)
                ->where('extension',$v['extension'])->when($existing,fn($q)=>$q->where('id','!=',$existing->id))->exists())
                throw ValidationException::withMessages(['extension'=>'شماره داخلی تکراری است.']);
            if(!$existing && !filled($v['sip_password']??null))
                throw ValidationException::withMessages(['sip_password'=>'رمز داخلی جدید الزامی است.']);
            if($existing && DB::table('voip_call_leases')->where('sip_account_id',$existing->id)
                ->whereIn('state',['reserved','ringing','answered'])->exists() &&
                ($existing->extension!==$v['extension'] || $existing->sip_username!==$v['sip_username'] ||
                $existing->sip_host!==$v['sip_host'] || filled($v['sip_password']??null) || !$request->boolean('enabled')))
                throw ValidationException::withMessages(['extension'=>'داخلی در حال استفاده است؛ تغییر حساب بعد از تماس انجام شود.']);
            $values=['centre_id'=>$centre->id,'extension'=>$v['extension'],'sip_host'=>$v['sip_host'],
                'sip_username'=>$v['sip_username'],'transport'=>$v['transport'],
                'enabled'=>$request->boolean('enabled'),'updated_at'=>now()];
            if(filled($v['sip_password']??null)) $values['sip_password_enc']=Crypt::encryptString($v['sip_password']);
            if($existing) DB::table('voip_sip_accounts')->where('id',$existing->id)->update($values);
            else DB::table('voip_sip_accounts')->insert($values+['created_at'=>now()]);
        },3);
        return back()->with('success','کاربر SIP ذخیره شد. این عمل حسابی در پنل تلفنچی ایجاد نمی‌کند.');
    }

    public function accountState(Request $request, Centre $centre, int $accountId)
    {
        VoipAuthorizer::manage($request,$centre);
        $v=$request->validate(['enabled'=>'required|boolean']);
        DB::transaction(function()use($centre,$accountId,$v){
            DB::table('voip_centre_settings')->where('centre_id',$centre->id)->lockForUpdate()->first();
            abort_unless(DB::table('voip_sip_accounts')->where('centre_id',$centre->id)->where('id',$accountId)->exists(),404);
            if(DB::table('voip_call_leases')->where('centre_id',$centre->id)
                ->where('sip_account_id',$accountId)->whereIn('state',['reserved','ringing','answered'])->exists())
                throw ValidationException::withMessages(['enabled'=>'داخلی اکنون تخصیص دارد.']);
            DB::table('voip_sip_accounts')->where('id',$accountId)->update(['enabled'=>(bool)$v['enabled'],'updated_at'=>now()]);
        });
        return back()->with('success','وضعیت داخلی به‌روزرسانی شد.');
    }

    public function issueDevice(Request $request, Centre $centre)
    {
        VoipAuthorizer::manage($request,$centre);
        $v=$request->validate(['user_id'=>'required|integer','device_label'=>'required|string|max:100']);
        abort_unless(DB::table('users as u')->join('user_role_centres as ur','ur.user_id','=','u.id')
            ->join('roles as r','r.id','=','ur.role_id')->where('ur.centre_id',$centre->id)
            ->where('u.id',$v['user_id'])->where('u.is_active',true)->whereNull('u.deleted_at')
            ->where('r.slug','counselor')->exists(),422,'شخص باید مشاور فعال همین مرکز باشد.');
        $token='evp1_'.bin2hex(random_bytes(32));
        DB::transaction(function()use($centre,$v,$token){
            DB::table('voip_device_tokens')->where('centre_id',$centre->id)
                ->where('user_id',$v['user_id'])->whereNull('revoked_at')
                ->update(['revoked_at'=>now(),'updated_at'=>now()]);
            DB::table('voip_device_tokens')->insert([
                'centre_id'=>$centre->id,'user_id'=>$v['user_id'],'device_label'=>$v['device_label'],
                'token_hash'=>hash('sha256',$token),'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
        return back()->with('voip_one_time_device_token',$token)
            ->with('success','توکن گوشی صادر شد. فقط توکن گوشی نیازمند احراز هویت است؛ وب‌هوک‌ها توکن ندارند.');
    }

    public function revokeDevice(Request $request, Centre $centre, int $tokenId)
    {
        VoipAuthorizer::manage($request,$centre);
        DB::table('voip_device_tokens')->where('centre_id',$centre->id)->where('id',$tokenId)
            ->update(['revoked_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','دسترسی گوشی لغو شد.');
    }

    public function shift(Request $request,Centre $centre)
    {
        VoipAuthorizer::manage($request,$centre);
        $v=$request->validate(['shift_id'=>'nullable|integer|min:1','label'=>'required|string|max:80',
            'starts_at'=>'required|date_format:H:i','enabled'=>'nullable|boolean']);
        $start=$v['starts_at'].':00';
        $old=empty($v['shift_id'])?null:DB::table('voip_shift_schedules')->where('centre_id',$centre->id)
            ->where('id',$v['shift_id'])->first();
        if(!empty($v['shift_id'])) abort_unless($old,404);
        if(DB::table('voip_shift_schedules')->where('centre_id',$centre->id)->where('starts_at',$start)
            ->when($old,fn($q)=>$q->where('id','!=',$old->id))->exists())
            throw ValidationException::withMessages(['starts_at'=>'شیفتی با این ساعت وجود دارد.']);
        $fields=['label'=>$v['label'],'starts_at'=>$start,'enabled'=>$request->boolean('enabled'),'updated_at'=>now()];
        if($old) DB::table('voip_shift_schedules')->where('id',$old->id)->update($fields);
        else DB::table('voip_shift_schedules')->insert($fields+['centre_id'=>$centre->id,'created_at'=>now()]);
        return back()->with('success','زمان شیفت ذخیره شد؛ نوبت‌ها در شروع شیفت بعدی همگام می‌شوند.');
    }

    public function syncRoster(Request $request,Centre $centre)
    {
        VoipAuthorizer::manage($request,$centre);
        $count=app(ShiftRoster::class)->refresh((int)$centre->id);
        return back()->with('success',"فهرست نوبت‌های شیفت فعلی برای {$count} مشاور به‌روز شد.");
    }

    public function script(Request $request,Centre $centre)
    {
        VoipAuthorizer::manage($request,$centre);
        $v=$request->validate(['line_id'=>'required|integer|min:1','name'=>'required|string|max:120',
            'php_source'=>'required|string|max:50000']);
        abort_unless(DB::table('voip_lines')->where('centre_id',$centre->id)->where('id',$v['line_id'])->exists(),404);
        $version=(int)DB::table('voip_script_drafts')->where('centre_id',$centre->id)
            ->where('line_id',$v['line_id'])->max('version')+1;
        DB::table('voip_script_drafts')->insert([
            'centre_id'=>$centre->id,'line_id'=>$v['line_id'],'name'=>$v['name'],
            'php_source'=>$v['php_source'],'edited_by'=>$request->user()->id,
            'status'=>'draft','version'=>$version,'created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success','پیش‌نویس خط جداگانه ذخیره شد؛ کد از پنل اجرا نمی‌شود.');
    }
}
