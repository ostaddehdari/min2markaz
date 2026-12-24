<?php
namespace App\Http\Controllers\Mind2;
use App\Http\Controllers\Controller;
use App\Models\{Assessment,AssessmentBundle,BranchIntegration,CentreBranch,CentreSite,Client,Mind2AssessmentOrder};
use App\Services\{AssessmentCatalog,AssessmentPortalService,AssessmentBundleService};
use App\Services\Mind2\PortalIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,DB,Http};
use Illuminate\Support\Str;

final class AssessmentShopController extends Controller {
 public function __construct(private PortalIdentity $identity,private AssessmentCatalog $catalog){}
 private function json($data,int $status=200){return response()->json($data,$status)->header('Cache-Control','private, no-store');}
 private function products(int $centre){return collect($this->catalog->products($centre))->filter(fn($p)=>$p['active']&&$p['price']>=0)->values();}
 public function catalogue(Request $r,string $slug){
  $s=$this->identity->site($slug);$d=$r->validate(['category'=>'nullable|string|max:190','q'=>'nullable|string|max:100']);
  $all=$this->products($s->centre_id);$rows=$all->filter(fn($p)=>(empty($d['category'])||$p['category_path']===$d['category'])&&(empty($d['q'])||mb_stripos($p['title'],$d['q'])!==false))->values();
  return $this->json(['categories'=>$all->pluck('category_path')->unique()->values(),'data'=>$rows,'demo'=>(bool)$s->centre->is_demo]);
 }
 public function product(Request $r,string $slug,string $product){$s=$this->identity->site($slug);$p=$this->products($s->centre_id)->firstWhere('id',$product);abort_unless($p,404);return $this->json($p+['demo'=>(bool)$s->centre->is_demo]);}
 private function payload(Mind2AssessmentOrder $o):array {
  return ['id'=>$o->public_id,'status'=>$o->status,'items'=>$o->items,'amount'=>$o->amount,'currency'=>$o->currency,'reference'=>$o->status==='paid'?$o->bank_reference:null,'paid_at'=>$o->paid_at?->toIso8601String(),'redirect_url'=>$o->status==='pending'?'https://www.zarinpal.com/pg/StartPay/'.$o->authority:null];
 }
 public function orders(Request $r,string $slug){$s=$this->identity->site($slug);$c=$this->identity->client($r,$s);return $this->json(Mind2AssessmentOrder::where('site_id',$s->id)->where('centre_id',$s->centre_id)->where('client_id',$c->id)->latest()->limit(100)->get()->map(fn($o)=>$this->payload($o)));}
 public function receipt(Request $r,string $slug,string $order){$s=$this->identity->site($slug);$c=$this->identity->client($r,$s);return $this->json($this->payload(Mind2AssessmentOrder::where('site_id',$s->id)->where('centre_id',$s->centre_id)->where('client_id',$c->id)->where('public_id',$order)->firstOrFail()));}
 private function snapshot(int $centre,array $ids):array{
  $products=$this->products($centre)->keyBy('id');$items=[];
  foreach($ids as $id){
   $p=$products->get($id);abort_unless($p&&$p['currency']==='IRR',422,'آزمون یا مبلغ قابل خرید نیست.');
   $version=$p['kind']==='test'?Assessment::where('centre_id',$centre)->where('public_id',$id)->value('current_version_id'):AssessmentBundle::where('centre_id',$centre)->where('public_id',$id)->firstOrFail()->load('items.assessment')->items->map(fn($i)=>[$i->assessment_id,$i->assessment?->current_version_id,$i->position])->values()->all();
   $items[]=['id'=>$id,'title'=>$p['title'],'kind'=>$p['kind'],'price'=>$p['price'],'version'=>$version];
  }
  return $items;
 }
 private function grant(Mind2AssessmentOrder $o,Client $c):void{
  $s=CentreSite::whereKey($o->site_id)->where('centre_id',$o->centre_id)->with('centre')->firstOrFail();
  $this->identity->live($s);
  abort_unless($c->centre_id==$o->centre_id && !$c->merged_into_id && $c->status==='active',409);
  abort_unless($this->snapshot($o->centre_id,array_column($o->items,'id'))==$o->items,409,'نسخه یا مبلغ محصول تغییر کرده است.');
  foreach($o->items as $i){
   $reference='mind2-order:'.$o->public_id.':'.$i['id'];$meta=['native_site_id'=>$s->id,'native_order'=>$o->public_id];
   if($i['kind']==='test'){
    $a=Assessment::where('centre_id',$s->centre_id)->where('public_id',$i['id'])->firstOrFail();
    app(AssessmentPortalService::class)->grant($s->centre,$c,$a,$reference,30,$meta,'mind2_native');
   }else{
    $b=AssessmentBundle::where('centre_id',$s->centre_id)->where('public_id',$i['id'])->firstOrFail();
    app(AssessmentBundleService::class)->grant($b,$c,'mind2_native',$reference,30,$meta);
   }
  }
 }
 public function checkout(Request $r,string $slug){
  $s=$this->identity->site($slug);$this->identity->live($s);$c=$this->identity->client($r,$s);
  $d=$r->validate(['items'=>'required|array|min:1|max:10','items.*'=>'required|uuid|distinct','key'=>'required|uuid']);sort($d['items']);$domain=$r->attributes->get('mind2.external_credential')?->domain;
  return Cache::lock('mind2-shop:'.$s->id.':'.$c->id.':'.$d['key'],60)->block(5,function()use($s,$c,$d,$domain){
   $old=Mind2AssessmentOrder::where('site_id',$s->id)->where('client_id',$c->id)->where('idempotency_key',$d['key'])->first();
   if($old){abort_unless(array_column($old->items,'id')===$d['items'],409);return $this->json($this->payload($old));}
   $items=$this->snapshot($s->centre_id,$d['items']);$amount=array_sum(array_column($items,'price'));abort_if($amount>10000000000,422);
   $branch=CentreBranch::where('centre_id',$s->centre_id)->where('is_default',true)->where('is_active',true)->first();
   $merchant=$amount?BranchIntegration::where('centre_id',$s->centre_id)->where('branch_id',$branch?->id)->where('category','payment')->where('driver','zarinpal')->where('is_active',true)->first()?->secret('merchant_id'):null;
   abort_if($amount&&!filled($merchant),422,'درگاه پرداخت فروشگاه فعال نیست.');
   $o=Mind2AssessmentOrder::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$s->centre_id,'site_id'=>$s->id,'client_id'=>$c->id,'idempotency_key'=>$d['key'],'items'=>$items,'amount'=>$amount,'currency'=>'IRR','status'=>'requesting','merchant_snapshot'=>$merchant,'external_domain'=>$domain]);
   if(!$amount){
    DB::transaction(function()use($o,$c){$this->grant($o,$c);$o->update(['status'=>'paid','paid_at'=>now()]);},3);
    return $this->json($this->payload($o),201);
   }
   try{
    $callback=rtrim(config('app.url'),'/').route('mind2.shop.callback',['order'=>$o->public_id],false);
    $res=Http::timeout(15)->post('https://api.zarinpal.com/pg/v4/payment/request.json',['merchant_id'=>$merchant,'amount'=>$amount,'currency'=>'IRR','callback_url'=>$callback,'description'=>'خرید آزمون از مرکز مشاوره']);
    $authority=$res->json('data.authority');
    if($res->successful()&&(int)$res->json('data.code')===100&&is_string($authority)&&preg_match('/^[A-Za-z0-9]{36}$/D',$authority))$o->update(['authority'=>$authority,'status'=>'pending']);
    else $o->update(['status'=>'request_failed']);
   }catch(\Throwable $e){$o->update(['status'=>'request_review']);}
   return $this->json($this->payload($o),201);
  });
 }
 public function callback(Request $r,string $order){
  $o=Mind2AssessmentOrder::where('public_id',$order)->firstOrFail();
  $site=CentreSite::whereKey($o->site_id)->where('centre_id',$o->centre_id)->with('centre')->firstOrFail();
  $this->identity->live($site);
  $destination=rtrim(config('app.url'),'/').route('mind2.shop.page',['slug'=>$site->slug],false).'?receipt='.$o->public_id;
  $credential=$site->credential()->first();
  if($o->external_domain&&$credential?->verified_at&&$credential->token_hash&&$credential->token_expires_at?->isFuture()&&hash_equals($credential->domain,$o->external_domain))$destination='https://'.$credential->domain.'/shop?receipt='.$o->public_id;
  abort_unless($o->authority&&is_string($r->query('Authority'))&&hash_equals($o->authority,$r->query('Authority')),404);
  Cache::lock('mind2-shop-callback:'.$o->id,60)->block(5,function()use($o,$r){
   $o->refresh();if(in_array($o->status,['paid','paid_review'],true))return;
   if($r->query('Status')!=='OK')return;
   abort_unless(in_array($o->status,['pending','verification_review','verified'],true),409);
   if($o->status!=='verified'){
    try{
     $response=Http::timeout(15)->post('https://api.zarinpal.com/pg/v4/payment/verify.json',['merchant_id'=>$o->merchant_snapshot,'amount'=>$o->amount,'authority'=>$o->authority]);
     $ref=$response->json('data.ref_id');
     if(!$response->successful()||!in_array((int)$response->json('data.code'),[100,101],true)||!is_scalar($ref)||!preg_match('/^[0-9]{1,100}$/D',(string)$ref)){$o->update(['status'=>'verification_review']);return;}
     $o->update(['status'=>'verified','bank_reference'=>(string)$ref,'paid_at'=>now()]);
    }catch(\Throwable $e){$o->update(['status'=>'verification_review']);return;}
   }
   try{
    DB::transaction(function()use($o){$locked=Mind2AssessmentOrder::whereKey($o->id)->lockForUpdate()->firstOrFail();if($locked->status==='paid')return;$c=Client::where('centre_id',$locked->centre_id)->lockForUpdate()->findOrFail($locked->client_id);$this->grant($locked,$c);$locked->update(['status'=>'paid']);},3);
   }catch(\Throwable $e){$o->update(['status'=>'paid_review']);report($e);}
  });
  return redirect($destination)->header('Cache-Control','no-store');
 }
}
