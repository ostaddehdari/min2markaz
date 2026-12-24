<?php
namespace App\Http\Middleware;
use App\Models\User;
use App\Services\Mind2\{PortalIdentity,SiteDelivery};
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class Mind2ExternalRequest{
 public function handle(Request $r,Closure $next,string $scope='site'){
  if($scope==='client'&&$r->attributes->has('mind2.external_site')){abort_unless($r->user(),401);return $next($r);}
  $site=app(PortalIdentity::class)->site((string)$r->route('slug'));
  $domain=$r->header('X-Mind2-Domain');abort_unless(is_string($domain)&&$domain!=='',401);
  $c=app(SiteDelivery::class)->credential($site,(string)$r->bearerToken(),$domain);
  $r->attributes->set('mind2.external_site',$site);$r->attributes->set('mind2.external_credential',$c);
  $r->setUserResolver(fn()=>null);
  $token=$r->header('X-Mind2-Client-Token');
  if(is_string($token)&&$token!==''){
   abort_unless(preg_match('/^[a-f0-9]{64}$/D',$token),401);
   $grant=DB::table('mind2_external_grants')->where('centre_site_id',$site->id)->where('site_hash',$c->token_hash)->where('access_hash',hash('sha256',$token))->where('expires_at','>',now())->first();
   abort_unless($grant,401);
   $user=User::find($grant->user_id);abort_unless($user&&$user->is_active&&$user->status==='active'&&!$user->must_change_password,401);
   $r->setUserResolver(fn()=>$user);app(PortalIdentity::class)->client($r,$site);
   $r->attributes->set('mind2.external_grant',$grant->id);
  }
  if($scope==='client')abort_unless($r->user(),401);
  // Always no-store; neither bearer token nor private payload is cached.
  $response=$next($r);$response->headers->set('Cache-Control','private,no-store');$response->headers->set('Referrer-Policy','no-referrer');return $response;
 }
}
