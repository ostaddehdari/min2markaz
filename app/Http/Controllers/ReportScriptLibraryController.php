<?php
namespace App\Http\Controllers;
use App\Models\ReportScriptLibrary;
use App\Support\{Audit,CounselorPrivacy};
use App\Services\{ReportScript,ReportScriptBundle};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReportScriptLibraryController extends Controller
{
    private function centre(Request $r,?ReportScriptLibrary $script=null): int {
        abort_unless($r->user()->hasPermission('tests.manage')&&!CounselorPrivacy::isCounselor($r->user()),403);
        $id=$script?->centre_id??($r->user()->isSuperAdmin()?(int)$r->input('centre_id',$r->user()->centre_id):(int)$r->user()->centre_id);
        abort_unless($id&&\App\Models\Centre::whereKey($id)->exists(),422);
        abort_unless($r->user()->isSuperAdmin()||(int)$r->user()->centre_id===(int)$id,403);return (int)$id;
    }
    public function index(Request $r){$id=$this->centre($r);$r->validate(['q'=>'nullable|string|max:100']);return response()->json(['scripts'=>ReportScriptLibrary::where('centre_id',$id)->when($r->filled('q'),fn($q)=>$q->where('title','like','%'.$r->input('q').'%'))->latest('updated_at')->limit(100)->get(['public_id','title','description','revision','updated_at'])])->header('Cache-Control','no-store');}
    public function show(Request $r,ReportScriptLibrary $script){$this->centre($r,$script);$version=null;if($r->filled('revision')){$r->validate(['revision'=>'integer|min:1']);$version=DB::table('report_script_versions')->where('script_id',$script->id)->where('revision',$r->integer('revision'))->first();abort_unless($version,404);}return response()->json(['script'=>['public_id'=>$script->public_id,'title'=>$version?->title??$script->title,'description'=>$script->description,'revision'=>$version?->revision??$script->revision,'code'=>$version?->code??$script->code],'versions'=>DB::table('report_script_versions')->where('script_id',$script->id)->latest('revision')->limit(100)->get(['revision','created_at'])])->header('Cache-Control','no-store');}
    public function validateCode(Request $r){$this->centre($r);$d=$r->validate(['code'=>'present|string|max:30000']);try{app(ReportScript::class)->compile($d['code']);}catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['code'=>$e->getMessage()]);}return response()->json(['valid'=>true,'message'=>'ساختار کد معتبر است؛ نتیجه با داده واقعی هنگام اجرا بررسی می‌شود.']);}
    public function save(Request $r,?ReportScriptLibrary $script=null){$centre=$this->centre($r,$script);$d=$r->validate(['title'=>'required|string|max:150','description'=>'nullable|string|max:3000','code'=>'required|string|max:30000','revision'=>[$script?'required':'nullable','integer']]);try{app(ReportScript::class)->compile($d['code']);}catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['code'=>$e->getMessage()]);}
        $script=DB::transaction(function()use($script,$centre,$d,$r){if($script){$script=ReportScriptLibrary::whereKey($script->id)->lockForUpdate()->firstOrFail();abort_unless($script->revision===(int)$d['revision'],409,'اسکریپت در صفحه دیگری تغییر کرده است.');$script->update(['title'=>$d['title'],'description'=>$d['description']??null,'code'=>$d['code'],'revision'=>$script->revision+1]);}else $script=ReportScriptLibrary::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$centre,'title'=>$d['title'],'description'=>$d['description']??null,'code'=>$d['code'],'revision'=>1,'created_by'=>$r->user()->id]);DB::table('report_script_versions')->insert(['script_id'=>$script->id,'revision'=>$script->revision,'title'=>$script->title,'code'=>$script->code,'created_at'=>now()]);return $script;});
        Audit::record('ذخیره اسکریپت گزارش',$r,'info',['script_id'=>$script->public_id,'revision'=>$script->revision],null,'report_script.saved');return response()->json(['script'=>$script]);
    }
    public function destroy(Request $r,ReportScriptLibrary $script){$this->centre($r,$script);$public=$script->public_id;$script->delete();Audit::record('حذف اسکریپت از کتابخانه',$r,'info',['script_id'=>$public],null,'report_script.deleted');return response()->json(['deleted'=>true]);}
}
