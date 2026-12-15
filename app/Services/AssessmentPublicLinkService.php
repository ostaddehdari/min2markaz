<?php
namespace App\Services;

use App\Models\{AssessmentAssignment,AssessmentBundleEnrollment,CentreIntegration};
use Illuminate\Support\Facades\{Crypt,DB};
use Illuminate\Support\Str;

/** A high-entropy bearer capability, scoped to one assignment and never stored in clear text. */
final class AssessmentPublicLinkService
{
    public function token(AssessmentAssignment $assignment, bool $rotate=false): string
    {
        return DB::transaction(function () use ($assignment,$rotate) {
            DB::table('assessment_assignments')->where('id',$assignment->id)->lockForUpdate()->first();
            $row=DB::table('assessment_public_links')->where('assignment_id',$assignment->id)->lockForUpdate()->first();
            if($row && !$rotate && !$row->revoked_at) return Crypt::decryptString($row->encrypted_token);
            $plain=bin2hex(random_bytes(32));
            $data=['centre_id'=>$assignment->centre_id,'token_hash'=>hash('sha256',$plain),'encrypted_token'=>Crypt::encryptString($plain),'revoked_at'=>null,'updated_at'=>now()];
            if($row) DB::table('assessment_public_links')->where('id',$row->id)->update($data);
            else DB::table('assessment_public_links')->insert(['assignment_id'=>$assignment->id,'created_at'=>now(),...$data]);
            return $plain;
        },3);
    }

    public function find(int $centreId,string $plain): AssessmentAssignment
    {
        abort_unless((bool)preg_match('/\A[a-f0-9]{64}\z/D',$plain),404);
        $link=DB::table('assessment_public_links')->where('centre_id',$centreId)->where('token_hash',hash('sha256',$plain))->whereNull('revoked_at')->first();
        abort_unless($link,404,'این لینک معتبر نیست یا باطل شده است.');
        $assignment=AssessmentAssignment::with(['assessment','version','enrollment'])->where('centre_id',$centreId)->findOrFail($link->assignment_id);
        abort_if($assignment->expires_at && $assignment->expires_at->isPast(),410,'مهلت این آزمون پایان یافته است.');
        abort_if($assignment->status==='expired',410,'مهلت این آزمون پایان یافته است.');
        return $assignment;
    }

    public function wordpressSettings(int $centreId): array
    {
        $row=CentreIntegration::where('centre_id',$centreId)->where('driver','wordpress')->first();
        return $row?->settings ?? [];
    }
    public function baseUrl(int $centreId): ?string
    {
        $settings=$this->wordpressSettings($centreId);
        $candidate=trim((string)($settings['test_page_url']??''));
        if(!$candidate){$site=rtrim((string)($settings['site_url']??$settings['endpoint']??''),'/');$candidate=$site ? $site.'/testpage/' : '';}
        if(!$candidate || !filter_var($candidate,FILTER_VALIDATE_URL) || parse_url($candidate,PHP_URL_SCHEME)!=='https')return null;
        return $candidate;
    }
    public function url(AssessmentAssignment $assignment): ?string
    {
        $base=$this->baseUrl((int)$assignment->centre_id);
        if(!$base)return null;
        $token=$this->token($assignment);
        return $base.(str_contains($base,'?')?'&':'?').http_build_query(['ensha_test'=>$token], '', '&', PHP_QUERY_RFC3986);
    }
    public function bundleItems(AssessmentBundleEnrollment $enrollment): array
    {
        return $enrollment->assignments()->with('assessment')->orderBy('bundle_position')->get()->map(function($a){
            return ['title'=>$a->assessment?->title,'status'=>$a->status,'locked'=>app(AssessmentBundleService::class)->locked($a),
                'url'=>$this->url($a), 'id'=>$a->public_id];
        })->all();
    }
    public function bundleMessage(AssessmentBundleEnrollment $enrollment,string $mode='all'): string
    {
        $rows=$this->bundleItems($enrollment);
        if($mode==='first')$rows=array_slice(array_values(array_filter($rows,fn($x)=>$x['status']!=='submitted' && $x['status']!=='expired')),0,1);
        $lines=['بسته آزمون «'.($enrollment->snapshot['title']??'مشاوره').'» برای شما فعال شد:'];
        foreach($rows as $i=>$r) if($r['url']){$lines[]=($i+1).'. '.$r['title'];$lines[]=$r['url'];}
        $lines[]='لینک‌ها شخصی‌اند؛ آنها را در اختیار دیگران قرار ندهید.';
        return implode("\n",$lines);
    }
}
