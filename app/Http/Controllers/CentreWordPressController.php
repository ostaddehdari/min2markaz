<?php
namespace App\Http\Controllers;

use App\Models\{Centre,CentreIntegration};
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Per-centre WordPress bridge settings; secret is visible exactly once after rotation. */
final class CentreWordPressController extends Controller
{
    private function authorizeChange(Request $r,Centre $centre): void
    {
        $user=$r->user();
        abort_unless($user->isSuperAdmin() || ((int)$user->centre_id===(int)$centre->id && $user->hasPermission('centre_settings.manage')),403);
    }
    public function update(Request $r,Centre $centre)
    {
        $this->authorizeChange($r,$centre);
        $d=$r->validate(['site_url'=>'required|url:http,https|max:500','test_page_url'=>'nullable|url:http,https|max:1000','is_active'=>'nullable|boolean']);
        $site=rtrim(trim($d['site_url']),'/');
        $test=trim($d['test_page_url']??'')?:$site.'/testpage/';
        foreach([$site,$test] as $candidate){
            $host=strtolower((string)parse_url($candidate,PHP_URL_HOST));
            if($host==='localhost'||str_ends_with($host,'.local')||!$host)throw ValidationException::withMessages(['site_url'=>'نشانی سایت باید دامنه عمومی HTTPS باشد.']);
            $ips=filter_var($host,FILTER_VALIDATE_IP)?[$host]:(gethostbynamel($host)?:[]);
            if(!$ips)throw ValidationException::withMessages(['site_url'=>'دامنه سایت قابل شناسایی نیست.']);
            foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))
                throw ValidationException::withMessages(['site_url'=>'نشانی شبکه داخلی برای اتصال وردپرس مجاز نیست.']);
        }
        if(parse_url($site,PHP_URL_SCHEME)!=='https'||parse_url($test,PHP_URL_SCHEME)!=='https'||
           strtolower((string)parse_url($site,PHP_URL_HOST))!==strtolower((string)parse_url($test,PHP_URL_HOST))||
           parse_url($site,PHP_URL_USER)||parse_url($test,PHP_URL_USER))
            throw ValidationException::withMessages(['site_url'=>'سایت و برگه آزمون باید HTTPS و روی یک دامنه باشند.']);
        $integration=CentreIntegration::firstOrCreate(['centre_id'=>$centre->id,'driver'=>'wordpress'],['is_active'=>false]);
        if($r->boolean('is_active') && mb_strlen((string)$integration->secret('api_key'))<32)
            throw ValidationException::withMessages(['is_active'=>'ابتدا کلید امن API را با دکمه ساخت کلید تولید و در افزونه وردپرس وارد کنید.']);
        $settings=$integration->settings??[];
        $settings['site_url']=$site;
        $settings['endpoint']=$site;
        $settings['test_page_url']=$test;
        $settings['assessment_portal_url']=$settings['assessment_portal_url']??$site.'/ensha-my-tests/';
        $integration->update(['settings'=>$settings,'is_active'=>$r->boolean('is_active')]);
        Audit::record('تنظیم نشانی وردپرس مرکز',$r,'info',['centre_id'=>$centre->id,'site_url'=>$site,'active'=>$r->boolean('is_active')],$centre,'centre.wordpress.updated');
        return back()->with('success','نشانی سایت وردپرس و برگه آزمون ذخیره شدند.');
    }
    public function generate(Request $r,Centre $centre)
    {
        $this->authorizeChange($r,$centre);
        $integration=CentreIntegration::firstOrCreate(['centre_id'=>$centre->id,'driver'=>'wordpress'],['is_active'=>false]);
        $key=bin2hex(random_bytes(32)); // 256-bit symmetric HMAC bridge key
        $secrets=$integration->secret_payload?:[];$secrets['api_key']=$key;
        $integration->update(['secret_payload'=>$secrets,'is_active'=>false]); // rotation invalidates old WP immediately
        Audit::record('تولید مجدد کلید API وردپرس',$r,'warning',['centre_id'=>$centre->id],$centre,'centre.wordpress.key_rotated');
        return back()->with('wordpress_api_key_once',$key)->with('success','کلید جدید ساخته شد. آن را همین حالا کپی و در افزونه وردپرس ثبت کنید؛ کلید پیشین غیرفعال شده است.');
    }
}
