<?php
namespace App\Http\Controllers;

use App\Models\{AssessmentAssignment,AssessmentBundleEnrollment,SmsMessage};
use App\Services\{ActiveIntegration,AssessmentPublicLinkService,AssessmentDeliveryService};
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class AssessmentLinkDeliveryController extends Controller
{
    private function check(Request $r,int $centre): void
    {
        $u=$r->user();abort_unless(($u->hasPermission('tests.assign')||$u->hasPermission('tests.manage')) &&
            ($u->isSuperAdmin() || (int)$u->centre_id===$centre) && !\App\Support\CounselorPrivacy::isCounselor($u),403);
    }
    private function provider(Request $r,int $centre): ?string
    {
        $driver=$r->input('delivery_driver');
        if(!$driver)return array_key_first($this->providerOptions($centre));
        $available=$this->providerOptions($centre);
        if(!isset($available[$driver]))throw ValidationException::withMessages(['delivery_driver'=>'سامانه پیامکی انتخاب‌شده برای این مرکز فعال نیست.']);
        return $driver;
    }
    public function providerOptions(int $centre): array
    {
        $template=\App\Models\CentreSmsPattern::where('centre_id',$centre)->where('purpose','assessment_link')->where('is_active',true)->with('account')->first();
        if($template){
            $a=$template->account;
            return $a && (int)$a->centre_id===$centre && $a->is_active
                ? [$a->driver=>\App\Services\IntegrationCatalog::get($a->driver)['label']] : [];
        }
        $opts=[];
        $active=app(ActiveIntegration::class)->selected($centre,'sms');
        if($active){$adapter=\App\Services\IntegrationCatalog::get($active->driver)['adapter']??null;
            if(in_array($adapter,['kavenegar','ippanel'],true))$opts[$active->driver]=\App\Services\IntegrationCatalog::get($active->driver)['label'];}
        // When no centre-specific provider is selected, the active global one is the default.
        return $opts;
    }
    private function queue(Request $r,int $centre,int $client,string $message,string $context,array $variables=[]): string
    {
        if($r->input('delivery_driver')==='eitaa'){
            $c=\App\Models\Client::with('user')->where('centre_id',$centre)->findOrFail($client);
            if(!$c->user||!app(\App\Services\Messengers\EitaaDelivery::class)->deliver($centre,$context,$c->user,$message,$variables))throw ValidationException::withMessages(['delivery_driver'=>'ارسال ایتا انجام نشد. فعال بودن قالب و پیوند ایتای مراجع را بررسی کنید یا روش پیامک را انتخاب کنید.']);
            return 'پیام آزمون توسط ایتا پذیرفته شد.';
        }
        $driver=$this->provider($r,$centre);
        if(!$driver)throw ValidationException::withMessages(['delivery_driver'=>'ابتدا در اتصال‌های مرکز یک سامانه پیامکی عملیاتی را فعال کنید.']);
        $user=\App\Models\Client::with('user')->findOrFail($client);
        abort_unless($user->centre_id===$centre,404);
        $phone=(string)($user->user?->phone??'');
        if(!preg_match('/^09\d{9}$/',$phone))throw ValidationException::withMessages(['phone'=>'شماره همراه مراجعه‌کننده معتبر نیست.']);
        SmsMessage::create(['centre_id'=>$centre,'client_id'=>$client,'phone_number'=>$phone,'type'=>'assessment_link',
            'body'=>$message,'status'=>'queued','delivery_driver'=>$driver,'scheduled_for'=>now(),'created_by'=>$r->user()->id]);
        return 'لینک آزمون در صف پیامک قرار گرفت.';
    }
    public function assignment(Request $r,AssessmentAssignment $assignment,AssessmentPublicLinkService $links)
    {
        $this->check($r,(int)$assignment->centre_id);
        $r->validate(['delivery_driver'=>'nullable|string|max:70']);
        $url=$links->url($assignment);
        if(!$url)throw ValidationException::withMessages(['site_url'=>'ابتدا نشانی برگه آزمون وردپرس را در تنظیمات مرکز وارد کنید.']);
        $message=$this->queue($r,$assignment->centre_id,$assignment->client_id,'آزمون «'.$assignment->assessment->title."» برای شما فعال است:\n".$url,'assessment_single',['test_name'=>$assignment->assessment->title,'link'=>$url]);
        Audit::record('ارسال مجدد لینک آزمون',$r,'info',['assignment_id'=>$assignment->id],null,'assessment.link_resent');
        return $r->expectsJson()?response()->json(['message'=>$message]):back()->with('success',$message);
    }
    public function bundle(Request $r,AssessmentBundleEnrollment $enrollment,AssessmentPublicLinkService $links)
    {
        $this->check($r,(int)$enrollment->centre_id);
        $d=$r->validate(['delivery_driver'=>'nullable|string|max:70','delivery_mode'=>'required|in:all,first']);
        $body=$links->bundleMessage($enrollment,$d['delivery_mode']);
        if(!str_contains($body,'https://'))throw ValidationException::withMessages(['site_url'=>'نشانی صفحه آزمون وردپرس تنظیم نشده است.']);
        $message=$this->queue($r,$enrollment->centre_id,$enrollment->client_id,$body,'assessment_bundle',['bundle_name'=>(string)($enrollment->snapshot['title']??'بسته آزمون'),'links'=>$body]);
        Audit::record('ارسال مجدد لینک‌های بسته آزمون',$r,'info',['enrollment_id'=>$enrollment->id,'mode'=>$d['delivery_mode']],null,'assessment.bundle_links_resent');
        return $r->expectsJson()?response()->json(['message'=>$message]):back()->with('success',$message);
    }
    public function rotate(Request $r,AssessmentAssignment $assignment,AssessmentPublicLinkService $links)
    {
        $this->check($r,(int)$assignment->centre_id);
        $links->token($assignment,true);
        Audit::record('ابطال لینک قبلی و صدور لینک جدید آزمون',$r,'warning',['assignment_id'=>$assignment->id],null,'assessment.link_rotated');
        return back()->with('success','کد قبلی باطل و لینک شخصی جدید ساخته شد. لینک جدید را ارسال کنید.');
    }
}
