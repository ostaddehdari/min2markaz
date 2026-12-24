<?php
namespace App\Services\Mind2;
use App\Models\{Centre, CentreSite, User, Assessment, Mind2AssessmentOrder,Client};
use App\Services\AssessmentPortalService;
use Illuminate\Support\Str;

final class DemoSiteProvisioner {
 private function node(string $id,string $type,array $props=[],array $children=[]):array{return compact('id','type','props','children')+['style'=>[],'responsive'=>[],'visibility'=>[]];}
 public function provision(Centre $centre,User $manager):CentreSite {
  abort_unless($centre->is_demo && data_get($manager->metadata,'demo_account') && $manager->centre_id==$centre->id,403);
  $existing=$centre->sites()->first();if($existing)return $existing;
  $site=$centre->sites()->create(['slug'=>'demo-'.strtolower((string)Str::ulid()),'status'=>'published','published_at'=>now(),'demo_expires_at'=>now()->addDays(14),'settings'=>['title'=>$centre->name,'description'=>'این وب‌سایت نمایشی است؛ تمام افراد و خدمات نمونه‌اند.']]);
  $doc=function($kind,$slug,$title,$nodes)use($site){
   $draft=['product'=>'mind2-document','schemaVersion'=>1,'kind'=>$kind,'settings'=>$kind==='header'?['sticky'=>true]:[],'conditions'=>[],'nodes'=>$nodes];
   app(DesignLibrary::class)->validateForSite($site,$kind,$draft);
   $d=$site->documents()->create(['kind'=>$kind,'slug'=>$slug,'title'=>$title,'version'=>1,'draft'=>$draft]);
   $rev=$d->revisions()->create(['version'=>1,'title'=>$title,'document'=>$draft]);$d->update(['published_revision_id'=>$rev->id]);
  };
  $doc('page','home','خانه',[$this->node('hero','section',[],[$this->node('title','heading',['text'=>$centre->name,'level'=>'h1']),$this->node('intro','text',['text'=>'یک سایت نمایشی با اطلاعات ساختگی']),$this->node('book','button',['text'=>'رزرو مشاوره','url'=>'/book']),$this->node('services','services',['count'=>8]),$this->node('counselors','counselors',['title'=>'مشاوران نمونه']),$this->node('assessments','assessments',['title'=>'آزمون‌های نمایشی'])])]);
  $doc('page','about','درباره مرکز',[$this->node('about','heading',['text'=>'معرفی مرکز نمونه','level'=>'h1']),$this->node('intro','text',['text'=>'تمام اطلاعات این دمو آزمایشی هستند.'])]);
  foreach(['header'=>'سایت نمونه','footer'=>'محیط نمایشی – بدون پرداخت واقعی'] as $kind=>$label){
   $children=[$this->node('label','heading',['text'=>$label,'level'=>'h3'])];
   if($kind==='header'){ $children[]=$this->node('navigation','menu',['menuId'=>'main','mobileDrawer'=>true]);$children[]=$this->node('account','account',['label'=>'ورود / ثبت‌نام']); }
   $doc($kind,$kind,$label,[$this->node('row','row',[],[$this->node('column','column',['width'=>12],$children)])]);
  }
  $options=app(SiteDesignOptions::class)->defaults();$menu=[];foreach(['/'=>'خانه','/about'=>'درباره مرکز','/services'=>'خدمات','/counselors'=>'مشاوران','/shop'=>'آزمون‌ها','/book'=>'رزرو','/account'=>'حساب'] as $path=>$name)$menu[]=['id'=>'item-'.count($menu),'parent'=>null,'label'=>$name,'url'=>$path];
  $options['menus']=[['id'=>'main','title'=>'منوی مرکز','items'=>$menu]];app(SiteDesignOptions::class)->save($site,0,$options);
  $test=Assessment::create(['centre_id'=>$centre->id,'public_id'=>(string)Str::uuid(),'code'=>'DEMO-SAMPLE','title'=>'آزمون نمایشی (غیرتشخیصی)','category'=>'آزمایشی','description'=>'تنها برای نمایش فرم آزمون؛ نتیجه بالینی ندارد.','status'=>'published','created_by'=>$manager->id,'sale_price'=>0,'currency'=>'IRR','sale_enabled'=>true,'commerce_configured'=>true]);
  $version=$test->versions()->create(['version_number'=>1,'status'=>'published','instructions'=>'یک گزینه نمونه انتخاب کنید.','estimated_minutes'=>2,'scoring_method'=>'sum','minimum_score'=>0,'maximum_score'=>1,'created_by'=>$manager->id,'published_by'=>$manager->id,'published_at'=>now()]);
  $section=$version->sections()->create(['title'=>'نمونه سؤال','sort_order'=>1]);
  $question=$section->questions()->create(['public_id'=>(string)Str::uuid(),'prompt'=>'آیا نمایش فرم برای شما واضح است؟','type'=>'single_choice','is_required'=>true,'weight'=>1,'sort_order'=>1]);
  foreach(['بله','خیر'] as $i=>$label)$question->options()->create(['label'=>$label,'value'=>(string)($i+1),'score'=>0,'sort_order'=>$i]);
  $test->update(['current_version_id'=>$version->id]);
  foreach(Client::where('centre_id',$centre->id)->get() as $client){
   app(AssessmentPortalService::class)->grant($centre,$client,$test,'demo:'.$site->id.':'.$client->id,14,['native_site_id'=>$site->id,'report_delivery'=>null],'mind2_demo');
   Mind2AssessmentOrder::create(['public_id'=>(string)Str::uuid(),'idempotency_key'=>(string)Str::uuid(),'centre_id'=>$centre->id,'site_id'=>$site->id,'client_id'=>$client->id,'items'=>[['id'=>$test->public_id,'title'=>$test->title,'kind'=>'test','price'=>0,'version'=>$version->id]],'amount'=>0,'currency'=>'IRR','status'=>'demo_paid','paid_at'=>now()]);
  }
  return $site;
 }
}
