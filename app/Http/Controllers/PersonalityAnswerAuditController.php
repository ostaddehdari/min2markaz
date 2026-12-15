<?php
namespace App\Http\Controllers;

use App\Models\{Assessment,AssessmentAssignment};
use App\Services\{PersonalityAnswerResolver,PersonalityDemoAnswerRepairService};
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Centre-scoped, staff-only audit and opt-in repair of tagged synthetic data. */
final class PersonalityAnswerAuditController extends Controller
{
    private function centre(Request $request): int
    {
        $actor=$request->user();
        abort_unless($actor && ($actor->isSuperAdmin() || $actor->hasPermission('tests.manage')),403);
        $centre=(int)$request->input('centre_id',$actor->centre_id);
        abort_unless($centre>0 && ($actor->isSuperAdmin() || (int)$actor->centre_id===$centre),403);
        return $centre;
    }

    private function attempts(int $centre)
    {
        return AssessmentAssignment::query()->where('centre_id',$centre)
            ->whereHas('assessment',fn($q)=>$q->whereIn('code',['GF-PERSONALITY-SELF','GF-PERSONALITY-OTHERS']));
    }

    private function diagnostic(AssessmentAssignment $a): array
    {
        $d=app(PersonalityAnswerResolver::class)->extract($a)['diagnostics'];
        $d['report_missing']=array_values(array_intersect($d['missing_questions'],range(1,74)));
        return $d;
    }

    public function index(Request $request)
    {
        $centre=$this->centre($request);
        if($request->input('format')==='csv')return $this->csv($request,$centre);
        $attempts=$this->attempts($centre)->with(['client.user','assessment','version.sections.questions.options','responses.question.options'])
            ->orderByDesc('submitted_at')->orderByDesc('id')->paginate(35)->withQueryString();
        $rows=[];
        foreach($attempts as $attempt) $rows[]=['attempt'=>$attempt,'diagnostic'=>$this->diagnostic($attempt),
            'demo'=>app(PersonalityDemoAnswerRepairService::class)->isDemo($attempt)];
        $summary=DB::table('assessment_assignments as aa')->join('assessments as t','t.id','=','aa.assessment_id')
            ->where('aa.centre_id',$centre)->whereIn('t.code',['GF-PERSONALITY-SELF','GF-PERSONALITY-OTHERS'])
            ->groupBy('t.code')->selectRaw('t.code, COUNT(*) as attempts, COUNT(DISTINCT aa.client_id) as clients')->get();
        return response()->view('assessment-reports.personality-answer-audit',compact('rows','attempts','summary','centre'))
            ->header('Cache-Control','private, no-store');
    }

    private function csv(Request $request,int $centre)
    {
        return response()->streamDownload(function() use($centre) {
            $f=fopen('php://output','w'); fwrite($f,"\xEF\xBB\xBF");
            fputcsv($f,['client_id','client_code','assessment','assignment','status','version_fields','effective_questions',
                'stored_responses','numeric_answers','missing_questions','unrecognized_questions','mapping_mode','synthetic']);
            $this->attempts($centre)->with(['client.user','assessment','version.sections.questions.options','responses.question.options'])
                ->orderBy('id')->chunkById(35,function($attempts)use($f) {
                    foreach($attempts as $a){
                        $d=$this->diagnostic($a);
                        $safe=fn($v)=>preg_match('/^[\s]*[=+@\-]/u',(string)$v) ? "'".(string)$v : (string)$v;
                        fputcsv($f,array_map($safe,[$a->client_id,$a->client?->client_code,$a->assessment?->code,
                            $a->public_id,$a->status,$d['version_fields'],$d['defined_questions'],$d['stored_responses'],
                            $d['recognized_answers'],implode(' ', $d['missing_questions']),implode(' ',$d['unrecognized_questions']),
                            $d['mapping_mode'],app(PersonalityDemoAnswerRepairService::class)->isDemo($a)?'yes':'no']));
                    }
                });
            fclose($f);
        },'personality-answer-audit-centre-'.$centre.'.csv',[
            'Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'no-store']);
    }

    public function repair(Request $request)
    {
        $centre=$this->centre($request);
        $request->validate(['confirm'=>'accepted']);
        $result=app(PersonalityDemoAnswerRepairService::class)->repairCentre($centre);
        Audit::record('بازسازی کنترل‌شده پاسخ‌های آزمایشی من و مردم',$request,'warning',
            ['centre_id'=>$centre,'stats'=>$result],null,'personality.demo_answers.repair');
        return redirect()->route('assessment-reports.personality-answer-audit',['centre_id'=>$centre])
            ->with('personality_audit_result',$result);
    }
}
