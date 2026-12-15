<?php
namespace App\Http\Controllers;

use App\Models\Centre;
use App\Services\{AssessmentPortalService,AssessmentPublicLinkService};
use Illuminate\Http\Request;

/** Accessible only through the HMAC-authenticated WordPress server bridge. No WordPress login needed. */
final class PublicAssessmentBridgeController extends Controller
{
    public function resolve(Request $r,Centre $centre,AssessmentPublicLinkService $links,AssessmentPortalService $portal)
    {
        $d=$r->validate(['token'=>'required|string|size:64']);
        $a=$links->find($centre->id,$d['token']);
        $data=$portal->assignmentPayload($a,true);
        // The bearer link is scoped to one assignment. The payload includes only the
        // examinee's name and case code for identity confirmation, never a phone number.
        // Never disclose WP identity, phone, scores, confidential report or full bundle snapshot.
        unset($data['result'],$data['score'],$data['result_label'],$data['bundle']);
        $other=$this->remaining($a,$links);
        $message=$a->status==='submitted'
            ? ($a->version->form_settings['success_message']??'این آزمون قبلاً با موفقیت ثبت نهایی شده است.')
            : '';
        return response()->json(['data'=>$data,'remaining'=>$other,'message'=>$message])
            ->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }
    public function save(Request $r,Centre $centre,AssessmentPublicLinkService $links,AssessmentPortalService $portal)
    {
        $d=$r->validate(['token'=>'required|string|size:64','answers'=>'present|array|max:500']);
        $a=$links->find($centre->id,$d['token']);
        $a=$portal->save($a,$d['answers']);
        return response()->json(['message'=>'پاسخ‌های شما ذخیره شدند.','status'=>$a->status])->header('Cache-Control','no-store');
    }
    public function upload(Request $r,Centre $centre,AssessmentPublicLinkService $links,\App\Services\AssessmentUploadService $uploads)
    {
        $d=$r->validate(['token'=>'required|string|size:64','question_id'=>'required|uuid','file_name'=>'required|string|max:200','file_base64'=>'required|string|max:14000000']);
        $a=$links->find($centre->id,$d['token']);
        abort_unless($a->status!=='submitted' && app(\App\Services\AssessmentBundleService::class)->locked($a)===false,423,'این آزمون قابل تغییر نیست.');
        $raw=base64_decode($d['file_base64'],true);
        abort_unless($raw!==false && strlen($raw)<=10*1024*1024,422,'حجم فایل بیش از حد مجاز است.');
        $tmp=tempnam(sys_get_temp_dir(),'ensha-test-');abort_unless($tmp,500);
        try{
            file_put_contents($tmp,$raw);
            $file=new \Illuminate\Http\UploadedFile($tmp,basename($d['file_name']),null,null,true);
            $record=$uploads->store($a,$d['question_id'],$file,(int)$a->client->user_id);
            return response()->json(['id'=>(string)$record->id])->header('Cache-Control','no-store');
        }finally{if(is_file($tmp))unlink($tmp);}
    }
    public function submit(Request $r,Centre $centre,AssessmentPublicLinkService $links,AssessmentPortalService $portal)
    {
        $d=$r->validate(['token'=>'required|string|size:64','answers'=>'present|array|max:500']);
        $a=$links->find($centre->id,$d['token']);
        // A submission may have been committed even if the caller lost its
        // response. Retrying the same bearer link must report the saved state
        // without submitting, scoring, or sending deliveries twice.
        if ($a->status!=='submitted') {
            try {
                $a=$portal->submit($a,$d['answers']);
            } catch (\Illuminate\Validation\ValidationException $error) {
                $a=$a->fresh();
                if ($a->status!=='submitted') throw $error;
            }
        }
        $remaining=$this->remaining($a,$links);
        $message=trim((string)($a->version->form_settings['success_message']??''))
            ?: 'آزمون شما با موفقیت ثبت نهایی شد.';
        return response()->json([
            'message'=>$message,
            'status'=>'submitted',
            'submitted_at'=>$a->submitted_at?->toIso8601String(),
            'remaining'=>$remaining,
        ])->header('Cache-Control','no-store');
    }
    private function remaining(\App\Models\AssessmentAssignment $assignment, AssessmentPublicLinkService $links): array
    {
        if (!$assignment->bundle_enrollment_id) return [];
        try {
            $enrollment=$assignment->enrollment;
            if (!$enrollment || (int)$enrollment->centre_id!==(int)$assignment->centre_id) return [];
            return collect($links->bundleItems($enrollment))->map(fn($item)=>[
                'title'=>$item['title'], 'status'=>$item['status'],
                'locked'=>$item['locked'], 'url'=>$item['url'],
                'current'=>$item['id']===$assignment->public_id,
            ])->all();
        } catch (\Throwable $error) {
            // A bundle-link problem must not hide a successfully completed test.
            \Illuminate\Support\Facades\Log::error('Failed to load remaining bundle links', [
                'assignment_id'=>$assignment->id,
                'exception_class'=>get_class($error),
            ]);
            return [];
        }
    }

}
