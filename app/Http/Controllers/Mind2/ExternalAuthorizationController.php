<?php
namespace App\Http\Controllers\Mind2;
use App\Http\Controllers\Controller;
use App\Services\Mind2\{PortalIdentity,DomainChallenge,SiteDelivery};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class ExternalAuthorizationController extends Controller{
 public function start(Request $r,string $slug,DomainChallenge $random){
  $site=$r->attributes->get('mind2.external_site');$credential=$r->attributes->get('mind2.external_credential');
  $d=$r->validate(['state'=>'required|regex:/^[a-f0-9]{64}$/D','challenge'=>'required|regex:/^[a-f0-9]{64}$/D']);
  $request=$random->randomSecret();
  DB::table('mind2_external_grants')->where('expires_at','<=',now())->where('centre_site_id',$site->id)->delete();
  DB::table('mind2_external_grants')->insert(['centre_site_id'=>$site->id,'site_hash'=>$credential->token_hash,'request_hash'=>$random->digest($request),'state'=>$d['state'],'challenge'=>$d['challenge'],'expires_at'=>now()->addMinutes(10),'created_at'=>now(),'updated_at'=>now()]);
  $url=rtrim(config('app.url'),'/').route('mind2.external.authorize',['slug'=>$slug,'request'=>$request],false);
  abort_unless(str_starts_with($url,'https://'),503);
  return response()->json(['url'=>$url]);
 }
 private function requestGrant($site,string $request){
  abort_unless(preg_match('/^[a-f0-9]{64}$/D',$request),404);
  $credential=$site->credential()->first();abort_unless($credential?->verified_at&&$credential->token_hash&&$credential->token_expires_at?->isFuture(),404);
  $grant=DB::table('mind2_external_grants')->where('centre_site_id',$site->id)->where('site_hash',$credential->token_hash)->where('request_hash',hash('sha256',$request))->where('expires_at','>',now())->whereNull('code_hash')->whereNull('access_hash')->first();
  abort_unless($grant,404);return [$grant,$credential];
 }
 public function authorize(Request $r,string $slug,string $request,PortalIdentity $identity){
  $site=$identity->site($slug);[$grant,$credential]=$this->requestGrant($site,$request);
  if(!$r->user()){
   $r->session()->put('url.intended',route('mind2.external.authorize',['slug'=>$slug,'request'=>$request],false));
   if(!$site->centre->is_demo)$r->session()->put('mind2.registration_centre',$site->centre_id);
   return redirect()->route('login',$site->centre->is_demo?['method'=>'password']:[]);
  }
  abort_if($r->user()->must_change_password,403);
  $identity->client($r,$site);
  return response()->view('mind2.external-consent',['site'=>$site,'domain'=>$credential->domain,'request'=>$request])->header('Cache-Control','private,no-store')->header('Referrer-Policy','no-referrer')->header('X-Frame-Options','DENY');
 }
 public function approve(Request $r,string $slug,string $request,PortalIdentity $identity,DomainChallenge $random){
  $site=$identity->site($slug);abort_unless($r->user()&&!$r->user()->must_change_password,403);$identity->client($r,$site);
  [$grant,$credential]=$this->requestGrant($site,$request);$code=$random->randomSecret();
  $n=DB::table('mind2_external_grants')->where('id',$grant->id)->whereNull('code_hash')->whereNull('access_hash')->where('site_hash',$credential->token_hash)->where('expires_at','>',now())->update(['user_id'=>$r->user()->id,'code_hash'=>$random->digest($code),'expires_at'=>now()->addMinutes(2),'updated_at'=>now()]);abort_unless($n===1,409);
  return redirect()->away('https://'.$credential->domain.'/auth/callback?'.http_build_query(['code'=>$code,'state'=>$grant->state], '', '&', PHP_QUERY_RFC3986))->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
 }
 public function exchange(Request $r,string $slug,DomainChallenge $random){
  $site=$r->attributes->get('mind2.external_site');$credential=$r->attributes->get('mind2.external_credential');
  $d=$r->validate(['code'=>'required|regex:/^[a-f0-9]{64}$/D','verifier'=>'required|regex:/^[a-f0-9]{64}$/D','state'=>'required|regex:/^[a-f0-9]{64}$/D']);$token=$random->randomSecret();
  DB::transaction(function()use($d,$site,$credential,$token,$random){
   $grant=DB::table('mind2_external_grants')->where('centre_site_id',$site->id)->where('site_hash',$credential->token_hash)->where('code_hash',$random->digest($d['code']))->where('expires_at','>',now())->whereNull('access_hash')->lockForUpdate()->first();
   abort_unless($grant&&$grant->user_id&&hash_equals($grant->state,$d['state'])&&hash_equals($grant->challenge,$random->digest($d['verifier'])),401);
   DB::table('mind2_external_grants')->where('id',$grant->id)->update(['code_hash'=>null,'access_hash'=>$random->digest($token),'expires_at'=>now()->addHours(2),'updated_at'=>now()]);
  },3);
  return response()->json(['token'=>$token,'expires_in'=>7200]);
 }
 public function session(Request $r,string $slug){return response()->json($r->user()?['authenticated'=>true,'name'=>$r->user()->display_name]:['authenticated'=>false]);}
 public function logout(Request $r,string $slug){
  if($id=$r->attributes->get('mind2.external_grant'))DB::table('mind2_external_grants')->where('id',$id)->delete();return response()->json(['ok'=>true]);
 }
}
