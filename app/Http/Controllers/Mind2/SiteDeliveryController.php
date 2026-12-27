<?php
namespace App\Http\Controllers\Mind2;
use App\Http\Controllers\Controller;
use App\Models\{Centre,CentreSite};
use App\Services\Mind2\{CentreSiteAccess,SiteDelivery,SiteDesignOptions,SiteExport};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class SiteDeliveryController extends Controller{
 public function __construct(private CentreSiteAccess $access,private SiteDelivery $delivery){}
 private function owned(Request $r,Centre $centre,?int $site=null):Centre|CentreSite{
  abort_unless($this->access->manage($r->user(),$centre),403);return $site===null?$centre:$centre->sites()->findOrFail($site);
 }
 public function index(Request $r,Centre $centre){$this->owned($r,$centre);
  $rows=$centre->sites()->withCount('documents')->orderBy('id')->get()->map(fn($s)=>['id'=>$s->id,'slug'=>$s->slug,'title'=>$s->publicSettings()['title'],'status'=>$s->status,'documents'=>$s->documents_count,'connection'=>$this->delivery->status($s)]);
  if($r->expectsJson())return response()->json(['data'=>$rows])->header('Cache-Control','private,no-store');
  return response()->view('mind2.sites',compact('centre','rows'))->header('Cache-Control','private,no-store');
 }
 public function workspace(Request $r,Centre $centre,string $section='overview'){
  $this->owned($r,$centre);$sites=$centre->sites()->orderBy('id')->get();
  $selected=$r->query('site');abort_if($selected!==null&&(!is_string($selected)||!ctype_digit($selected)),404);
  $site=$selected===null?$sites->first():$sites->firstWhere('id',(int)$selected);abort_if($selected!==null&&!$site,404);
  return response()->view('mind2.workspace',compact('centre','sites','site','section'))->header('Cache-Control','private,no-store');
 }
 public function details(Request $r,Centre $centre,int $site){
  $s=$this->owned($r,$centre,$site);
  return response()->json(['site'=>['id'=>$s->id,'slug'=>$s->slug,'title'=>$s->publicSettings()['title'],'status'=>$s->status,'settings'=>$s->settings],'connection'=>$this->delivery->status($s),'documents'=>$s->documents()->whereNull('archived_at')->get(['id','title','slug','kind','version','published_revision_id']),'releases'=>DB::table('mind2_site_releases')->where('centre_site_id',$s->id)->latest('sequence')->limit(50)->get(['sequence','created_at']),'events'=>DB::table('mind2_site_events')->where('centre_site_id',$s->id)->latest('id')->limit(30)->get(['event','domain','created_at'])])->header('Cache-Control','private,no-store');
 }
 public function preview(Request $r,Centre $centre,int $site,?string $page=null){
  $site=$this->owned($r,$centre,$site);
  $base=route('mind2.delivery.preview',[$centre,$site->id],false);$catalog=route('mind2.delivery.preview.data',[$centre,$site->id]);$session=route('mind2.site.session',['slug'=>$site->slug]);$mediaBase=route('mind2.builder.editor',[$centre,$site->id],false);
  return response()->view('mind2.site',compact('site','base','catalog','session','mediaBase')+['preview'=>true])->header('Cache-Control','private,no-store')->header('X-Robots-Tag','noindex,nofollow');
 }
 public function previewData(Request $r,Centre $centre,int $site){
  $s=$this->owned($r,$centre,$site);
  $options=app(SiteDesignOptions::class)->get($s)['options'];$siteInfo=$s->publicSettings();
  if(trim((string)($options['site']['name']??''))!=='')$siteInfo['title']=$options['site']['name'];
  if(trim((string)($options['site']['description']??''))!=='')$siteInfo['description']=$options['site']['description'];
  return response()->json(['site'=>$siteInfo,'design'=>$this->delivery->preview($s),'options'=>$options,'categories'=>[],'assessments'=>[],'counselors'=>[],'branches'=>[]])->header('Cache-Control','private,no-store');
 }
 public function publish(Request $r,Centre $centre,int $site){
  $s=$this->owned($r,$centre,$site);$d=$r->validate(['versions'=>'required|array|min:1|max:100','versions.*'=>'required|integer|min:1']);
  return response()->json(['release'=>$this->delivery->saveRelease($s,$d['versions'],$r->user()->id)]);
 }
 public function rollback(Request $r,Centre $centre,int $site){
  $s=$this->owned($r,$centre,$site);$d=$r->validate(['sequence'=>'required|integer|min:1']);
  return response()->json(['release'=>$this->delivery->rollback($s,$d['sequence'],$r->user()->id)]);
 }
 public function export(Request $r,Centre $centre,int $site,SiteExport $export){
  $s=$this->owned($r,$centre,$site);abort_unless(CentreSite::publiclyVisible()->whereKey($s->id)->exists(),409,'ابتدا سایت را منتشر کنید.');
  $path=$export->build($s);$this->delivery->audit($s,'exported',$r->user()->id);
  return response()->download($path,'mind2-'.$s->slug.'.zip',['Cache-Control'=>'private,no-store'])->deleteFileAfterSend(true);
 }
}
