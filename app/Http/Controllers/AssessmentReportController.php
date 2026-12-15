<?php
namespace App\Http\Controllers;
use App\Models\{Assessment,AssessmentAssignment,AssessmentReportTemplate,AssessmentReportDocument,Client,ProfileField};
use App\Services\{AssessmentReportEngine,AssessmentWordExporter,ReportAudienceResolver};
use App\Support\{Audit,CounselorPrivacy};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AssessmentReportController extends Controller
{
    private function centre(Request $r): int {
        abort_unless($r->user()->hasPermission('tests.manage')&&!CounselorPrivacy::isCounselor($r->user()),403);
        $id=$r->user()->isSuperAdmin()?(int)$r->input('centre_id',$r->user()->centre_id):(int)$r->user()->centre_id;
        abort_unless($id && \App\Models\Centre::whereKey($id)->exists(),422,'ابتدا یک مرکز را انتخاب کنید.'); return $id;
    }
    public function index(Request $r) {
        abort_unless($r->user()->hasPermission('tests.manage')&&!CounselorPrivacy::isCounselor($r->user()),403);
        $centres=$r->user()->isSuperAdmin()?\App\Models\Centre::orderBy('name')->get():collect();
        $centreId=$r->user()->isSuperAdmin()?(int)$r->input('centre_id',$r->user()->centre_id):(int)$r->user()->centre_id;
        $templates=AssessmentReportTemplate::where('centre_id',$centreId)->latest('updated_at')->get(['public_id','title','revision','updated_at','definition']);
        $personalityClients=Client::where('centre_id',$centreId)->where('client_code','like','DEMO043-%')->with('user')->orderBy('client_code')->limit(20)->get();
        $documents=AssessmentReportDocument::where('centre_id',$centreId)->latest()->paginate(15);
        return view('assessment-reports.index',compact('templates','documents','centres','centreId','personalityClients'));
    }
    public function studio(Request $r, ?AssessmentReportTemplate $template=null) {
        $centreId=$template?->centre_id??$this->centre($r);if($template)$this->authorizeRecord($r,$template);
        $assessments=Assessment::where('centre_id',$centreId)->with('versions.sections.questions.options')->orderBy('title')->get()->map(fn($a)=>[
            'id'=>$a->id,'title'=>$a->title,'code'=>$a->code,'groups'=>$a->versions->flatMap(fn($v)=>$v->sections->flatMap->questions)->map(fn($q)=>$q->settings['score_group']??'')->filter()->unique()->values(),
            'questions'=>$a->versions->flatMap(fn($v)=>$v->sections->flatMap->questions)->map(fn($q)=>['key'=>$q->settings['key']??'q_'.$q->id,'prompt'=>$q->prompt])->unique('key')->values(),
        ]);
        $profileFields=ProfileField::where('role','client')->where('is_active',true)->whereNotIn('key',['phone','national_id','mobile','password'])->orderBy('sort_order')->get(['key','label']);
        return view('assessment-reports.studio',compact('template','assessments','profileFields','centreId'));
    }
    public function people(Request $r) {
        $centre=$this->centre($r);$r->validate(['q'=>'nullable|string|max:100']);
        $rows=Client::where('centre_id',$centre)
            ->when($r->filled('q'),fn($q)=>$q->whereHas('user',fn($u)=>$u->where(fn($n)=>$n->where('first_name','like','%'.$r->input('q').'%')->orWhere('last_name','like','%'.$r->input('q').'%'))))
            ->with('user')->orderByDesc('id')->limit(30)->get()->map(fn($c)=>['id'=>$c->id,'name'=>$c->user->display_name,'code'=>$c->client_code]);
        return response()->json(['people'=>$rows])->header('Cache-Control','no-store');
    }
    public function programmingGuide(Request $r) { $this->centre($r);return view('assessment-reports.programming-guide'); }
    public function validateImport(Request $r) {
        $this->centre($r);
        abort_if(strlen($r->getContent())>2000000,413,'فایل طرح باید کمتر از ۲ مگابایت باشد.');
        return response()->json(['definition'=>$this->definition($r)])->header('Cache-Control','no-store');
    }
    public function peopleSearch(Request $r,ReportAudienceResolver $resolver) {
        $centre=$this->centre($r);$definition=$this->definition($r);$data=$r->validate(['slot_key'=>'required|string|max:41','q'=>'nullable|string|max:100']);
        return response()->json(['people'=>$resolver->search($definition,$centre,$data['slot_key'],$data['q']??'')])->header('Cache-Control','no-store');
    }
    public function results(Request $r, Client $client) {
        $centre=$this->centre($r);abort_unless((int)$client->centre_id===$centre,404);
        $rows=$client->assessmentAssignments()->with('assessment','version')->where('status','submitted')->latest('submitted_at')->limit(200)->get()->map(fn($a)=>['id'=>$a->public_id,'assessment_id'=>$a->assessment_id,'title'=>$a->assessment->title,'version'=>$a->version->version_number,'date'=>$a->submitted_at?->toIso8601String(),'manual_review'=>$a->score===null,'scored'=>$a->score!==null]);
        return response()->json(['results'=>$rows])->header('Cache-Control','no-store');
    }
    public function audiencePreview(Request $r,ReportAudienceResolver $resolver) { $centre=$this->centre($r);$definition=$this->definition($r);return response()->json($resolver->preview($definition,$centre))->header('Cache-Control','no-store'); }
    public function save(Request $r, ?AssessmentReportTemplate $template=null) {
        $centreId=$this->centre($r);if($template){$this->authorizeRecord($r,$template);abort_unless((int)$template->centre_id===$centreId,403);}
        $definition=$this->definition($r);$r->validate(['revision'=>[$template?'required':'nullable','integer']]);
        $template=DB::transaction(function()use($r,$template,$centreId,$definition){
            if($template){$template=AssessmentReportTemplate::whereKey($template->id)->lockForUpdate()->firstOrFail();abort_unless((int)$r->input('revision')===$template->revision,409,'قالب در صفحه دیگری تغییر کرده است.');DB::table('assessment_report_template_versions')->insertOrIgnore(['template_id'=>$template->id,'revision'=>$template->revision,'definition'=>json_encode($template->definition,JSON_UNESCAPED_UNICODE),'created_by'=>$r->user()->id,'created_at'=>now()]);$template->update(['title'=>$definition['title'],'definition'=>$definition,'revision'=>$template->revision+1]);}
            else $template=AssessmentReportTemplate::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$centreId,'title'=>$definition['title'],'definition'=>$definition,'revision'=>1,'created_by'=>$r->user()->id]);
            DB::table('assessment_report_template_versions')->insert(['template_id'=>$template->id,'revision'=>$template->revision,'definition'=>json_encode($template->definition,JSON_UNESCAPED_UNICODE),'created_by'=>$r->user()->id,'created_at'=>now()]);
            return $template;
        });
        Audit::record('ذخیره قالب گزارش آزمون',$r,'info',['revision'=>$template->revision],null,'assessment_report.template_saved');
        return response()->json(['id'=>$template->public_id,'revision'=>$template->revision,'url'=>route('assessment-reports.edit',$template),'history_url'=>route('assessment-reports.history',$template)]);
    }
    public function destroy(Request $r, AssessmentReportTemplate $template) {
        $this->authorizeRecord($r,$template);
        DB::transaction(function()use($template){
            DB::table('marriage_report_settings')->where('template_id',$template->id)->update(['template_id'=>null,'updated_at'=>now()]);
            DB::table('assessment_report_template_versions')->where('template_id',$template->id)->delete();
            $template->delete();
        });
        Audit::record('حذف قالب گزارش آزمون',$r,'warning',['template_id'=>$template->public_id],null,'assessment_report.template_deleted');
        return redirect()->route('assessment-reports.index')->with('success','قالب حذف شد. گزارش‌های ساخته‌شده قبلی محفوظ‌اند.');
    }
    public function generate(Request $r, AssessmentReportEngine $engine, ReportAudienceResolver $audience) {
        $centre=$this->centre($r);$definition=$this->definition($r);
        $data=$r->validate(['people'=>'present|array|max:50','people.*.client_id'=>'required|integer|distinct','people.*.label'=>'nullable|string|max:100','people.*.variable_key'=>'nullable|regex:/^[A-Za-z][A-Za-z0-9_]{0,40}$/|distinct','people.*.assignments'=>'present|array|max:100','people.*.assignments.*'=>'required|uuid|distinct','inputs'=>'array|max:30','persist'=>'boolean','template_id'=>'nullable|uuid']);
        $selections=$audience->resolve($definition,$data['people'],$centre);$snapshot=$engine->build($definition,$selections,$centre,$data['inputs']??[]);
        $template=null;if(!empty($data['template_id'])){$template=AssessmentReportTemplate::where('centre_id',$centre)->where('public_id',$data['template_id'])->firstOrFail();}
        $result=['snapshot'=>$snapshot];
        if($r->boolean('persist')){
            if(($snapshot['readiness']['block_persist']??false)&&!$snapshot['readiness']['ready'])throw \Illuminate\Validation\ValidationException::withMessages(['requirements'=>'پیش‌نیازهای گزارش کامل نیستند. پیش‌نمایش وضعیت کمبودها را ببینید.']);
            $document=AssessmentReportDocument::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$centre,'assessment_report_template_id'=>$template?->id,'title'=>$definition['title'],'snapshot'=>$snapshot,'checksum'=>hash('sha256',json_encode($snapshot,JSON_UNESCAPED_UNICODE)),'created_by'=>$r->user()->id]);
            $result['url']=route('assessment-reports.document',$document);$result['word_url']=route('assessment-reports.word',$document);
            Audit::record('ساخت گزارش ترکیبی آزمون',$r,'info',['document_id'=>$document->public_id,'people'=>count($selections)],null,'assessment_report.generated');
        }
        return response()->json($result)->header('Cache-Control','no-store');
    }
    public function document(Request $r, AssessmentReportDocument $document) { $this->authorizeRecord($r,$document);return response()->view('assessment-reports.document',compact('document'))->header('Cache-Control','private, no-store'); }
    public function word(Request $r, AssessmentReportDocument $document, AssessmentWordExporter $exporter) {
        $this->authorizeRecord($r,$document);$path=$exporter->create($document->snapshot);Audit::record('دریافت Word گزارش آزمون',$r,'info',['document_id'=>$document->public_id],null,'assessment_report.export');
        return response()->download($path,'ensha-report-'.$document->public_id.'.docx')->deleteFileAfterSend(true);
    }
    public function history(Request $r, AssessmentReportTemplate $template) {
        $this->authorizeRecord($r,$template);
        $query=DB::table('assessment_report_template_versions')->where('template_id',$template->id);
        if($r->filled('revision')){$r->validate(['revision'=>'required|integer|min:1']);$version=$query->where('revision',$r->integer('revision'))->first();abort_unless($version,404);return response()->json(['definition'=>json_decode($version->definition,true),'revision'=>$version->revision])->header('Cache-Control','no-store');}
        return response()->json(['versions'=>$query->orderByDesc('revision')->limit(100)->get(['revision','created_at'])])->header('Cache-Control','no-store');
    }
    public function dataExport(Request $r, AssessmentReportDocument $document) {
        $this->authorizeRecord($r,$document);$r->validate(['format'=>'required|in:json,csv']);$s=$document->snapshot;
        Audit::record('دریافت داده گزارش آزمون',$r,'info',['document_id'=>$document->public_id,'format'=>$r->input('format')],null,'assessment_report.export');
        if($r->input('format')==='json')return response()->streamDownload(fn()=>print(json_encode($s,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)),'ensha-report-'.$document->public_id.'.json',['Content-Type'=>'application/json; charset=UTF-8','Cache-Control'=>'no-store']);
        return response()->streamDownload(function()use($s){$f=fopen('php://output','w');fwrite($f,"\xEF\xBB\xBF");$write=function($row)use($f){fputcsv($f,array_map(function($v){if(is_array($v))$v=json_encode($v,JSON_UNESCAPED_UNICODE);$v=(string)($v??'');return preg_match('/^[\s]*[=+@\-]/u',$v)?"'".$v:$v;},$row));};foreach($s['blocks'] as $b){if(!in_array($b['type'],['table','dataset','matrix','details','personality_compact'],true))continue;$write([$b['title']??'']);if($b['type']==='table'){$write(array_merge(['شاخص'],array_column($b['columns'],'title')));foreach($b['computed_rows'] as $row){$values=[$row['label']];foreach($b['columns'] as $c)$values[]=$row['cells'][$c['key']]??null;$write($values);}}else{$write(array_column($b['data_columns'],'title'));foreach($b['data_rows'] as $row){$values=[];foreach($b['data_columns'] as $c)$values[]=$row[$c['key']]??null;$write($values);}}$write([]);}fclose($f);},'ensha-report-'.$document->public_id.'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'no-store']);
    }
    private function authorizeRecord(Request $r, $record): void { abort_unless($r->user()->hasPermission('tests.manage')&&!CounselorPrivacy::isCounselor($r->user())&&($r->user()->isSuperAdmin()||(int)$r->user()->centre_id===(int)$record->centre_id),403); }
    private function definition(Request $r): array {
        $raw=$r->input('definition',[]);$requirements=$raw['requirements']??['min_people'=>0,'assessments'=>[],'profiles'=>[],'block_persist'=>false];$legacyAudience=!array_key_exists('audience',$raw);
        $raw['published_variables']??=[];$raw['audience']??=[];$raw['audience']['mode']??='manual';$raw['audience']['min_people']??=(int)($requirements['min_people']??0);$raw['audience']['max_people']??=8;$raw['audience']['include_all_profiles']??=$legacyAudience;
        $raw['audience']['profile_fields']??=[];$raw['audience']['slots']??=[];$raw['audience']['person_slots']??=[];if(!$raw['audience']['person_slots']){foreach($raw['audience']['slots'] as $slot){$count=max(1,(int)($slot['count']??1));for($i=0;$i<$count;$i++)$raw['audience']['person_slots'][]=['key'=>$count===1?($slot['key']??'person_1'):($slot['key']??'person').'_'.($i+1),'label'=>$count===1?($slot['label']??'فرد اول'):($slot['label']??'فرد').' '.($i+1),'required'=>true,'match'=>$slot['match']??'all','filters'=>$slot['filters']??[]];}}$raw['audience']['person_count']??=count($raw['audience']['person_slots']);$raw['audience']['assessment_selection']??=[];foreach($raw['audience']['assessment_selection'] as $i=>&$policy){$policy['key']??='test_'.($i+1);$policy['label']??='آزمون '.($i+1);$policy['required']??=false;}unset($policy);$r->merge(['definition'=>$raw]);
        $d=$r->validate(array_merge([
            'definition'=>'required|array','definition.title'=>'required|string|max:200','definition.page'=>'required|array','definition.page.size'=>'required|in:A4,A5','definition.page.orientation'=>'required|in:portrait,landscape','definition.page.margin'=>'required|integer|between:6,30','definition.page.font_size'=>'required|integer|between:9,18','definition.page.accent'=>'required|regex:/^#[a-fA-F0-9]{6}$/','definition.page.header'=>'nullable|string|max:300','definition.page.footer'=>'nullable|string|max:300','definition.page.density'=>'nullable|in:comfortable,compact',
            'definition.sources'=>'array|max:100','definition.sources.*.key'=>'required|regex:/^[A-Za-z][A-Za-z0-9_]{0,40}$/|distinct','definition.sources.*.assessment_id'=>'required|integer','definition.sources.*.metric'=>'required|in:score,group,question','definition.sources.*.group'=>'nullable|string|max:100','definition.sources.*.question'=>'nullable|string|max:64','definition.sources.*.question_mode'=>'nullable|in:answer,score','definition.sources.*.attempt'=>'nullable|integer|between:1,20',
            'definition.blocks'=>'required|array|min:1|max:60','definition.blocks.*.id'=>'required|regex:/^[A-Za-z][A-Za-z0-9_]{0,40}$/|distinct','definition.blocks.*.type'=>'required|in:profile,text,table,chart,metric,page_break,personality_compact,dataset,readiness,card,progress,person_card,callout,matrix,details','definition.blocks.*.title'=>'nullable|string|max:200','definition.blocks.*.text'=>'nullable|string|max:20000','definition.blocks.*.fields'=>'array|max:50','definition.blocks.*.fields.*'=>'string|max:100',
            'definition.blocks.*.rows'=>'array|max:100','definition.blocks.*.rows.*.key'=>'required|regex:/^[A-Za-z][A-Za-z0-9_]{0,40}$/','definition.blocks.*.rows.*.label'=>'required|string|max:200','definition.blocks.*.rows.*.formula'=>'required|string|max:4000',
            'definition.blocks.*.columns'=>'array|max:12','definition.blocks.*.columns.*.key'=>'required|regex:/^[A-Za-z][A-Za-z0-9_]{0,40}$/','definition.blocks.*.columns.*.title'=>'required|string|max:100','definition.blocks.*.columns.*.kind'=>'required|in:person,formula','definition.blocks.*.columns.*.person'=>'nullable|integer|between:0,49','definition.blocks.*.columns.*.formula'=>'nullable|string|max:4000','definition.blocks.*.precision'=>'nullable|integer|between:0,6','definition.blocks.*.height'=>'nullable|integer|between:100,500','definition.blocks.*.chart_type'=>'nullable|in:bar,line,radar,donut,heatmap,area,horizontal,scatter,stacked,percent_stacked,pie,bubble,gauge,waterfall,histogram,boxplot,funnel,treemap','definition.blocks.*.table_id'=>'nullable|string|max:41','definition.blocks.*.formula'=>'nullable|string|max:4000','definition.blocks.*.unit'=>'nullable|string|max:50',
        ],\App\Services\ReportStudioRules::rules()))['definition'];
        if (($d['personality_engine']['studio']??null)==='0.44.5') {
            $allowed=\App\Services\PersonalityReportStudio445::formulas();
            $formulas=$d['personality_formulas']??[];
            abort_if(array_diff(array_keys($formulas),array_keys($allowed)),422,'نام فرمول شخصیت‌شناسی معتبر نیست.');
            $sample=['raw_answer'=>3,'corrected'=>3,'weight'=>2,'weighted_sum'=>1000,'total_weight'=>475,'divisor'=>95,
                'main_value'=>3,'secondary_value'=>4,'main_percent'=>65,'secondary_percent'=>35,
                'self_validation'=>3,'people_validation'=>4,'raw'=>3,'mirror_score'=>60,'expected_score'=>50,
                'difference'=>10,'mirror_raw'=>3,'expected_raw'=>4];
            foreach($allowed as $key=>$default) {
                try {app(\App\Services\ReportFormula::class)->evaluate($formulas[$key]??$default,$sample);}
                catch(\InvalidArgumentException $e) {throw \Illuminate\Validation\ValidationException::withMessages(['definition'=>'فرمول '.$key.': '.$e->getMessage()]);}
            }
        }
        $centre=$this->centre($r);$ids=array_unique(array_merge(array_column($d['sources']??[],'assessment_id'),$d['requirements']['assessments']??[],array_column($d['audience']['assessment_selection']??[],'assessment_id')));abort_unless(Assessment::where('centre_id',$centre)->whereIn('id',$ids)->count()===count($ids),422,'منبع آزمون خارج از مرکز است.');
        $profileKeys=ProfileField::where('role','client')->where('is_active',true)->whereNotIn('key',['phone','national_id','mobile','password'])->pluck('key')->all();abort_if(array_diff($d['audience']['profile_fields']??[],$profileKeys),422,'فیلد نمایه انتخاب‌شده مجاز نیست.');foreach($d['audience']['person_slots']??[] as $slot)abort_if(array_diff($slot['profile_fields']??[],$profileKeys),422,'فیلد نمایه انتخاب‌شده برای شخص مجاز نیست.');
        $direct=['first_name','last_name','gender','age','date_of_birth','client_code','status'];foreach(array_merge($d['audience']['person_slots']??[],$d['audience']['slots']??[]) as $slot)foreach($slot['filters']??[] as $filter){$field=$filter['field'];abort_unless(in_array($field,$direct,true)||(str_starts_with($field,'profile.')&&in_array(substr($field,8),$profileKeys,true)),422,'فیلد شرط مخاطب مجاز نیست.');}
        foreach($d['blocks'] as $b)if($b['type']==='table'){
            abort_unless(count(array_column($b['rows']??[],'key'))===count(array_unique(array_column($b['rows']??[],'key'))),422,'کلید ردیف تکراری است.');
            abort_if(empty($b['rows'])||empty($b['columns']),422,'جدول به ردیف و ستون نیاز دارد.');$keys=array_column($b['columns'],'key');abort_unless(count($keys)===count(array_unique($keys)),422,'کلید ستون تکراری است.');
            foreach($b['columns'] as $c){if($c['kind']==='person')abort_unless(isset($c['person']),422,'شخص ستون مشخص نیست.');else abort_if(empty($c['formula']),422,'فرمول ستون خالی است.');}
        }
        app(\App\Services\ReportLayoutPolicy::class)->validate($d);
        app(\App\Services\AssessmentReportDefinition::class)->validate($d);
        return $d;
    }
}
