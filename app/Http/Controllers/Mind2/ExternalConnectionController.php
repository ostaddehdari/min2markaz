<?php
namespace App\Http\Controllers\Mind2;
use App\Http\Controllers\Controller;
use App\Models\CentreSite;
use App\Services\Mind2\{PortalIdentity,SiteDelivery,DomainChallenge};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class ExternalConnectionController extends Controller{
 public function activate(Request $r,string $slug,PortalIdentity $identity,DomainChallenge $secrets,SiteDelivery $delivery){
  $s=$identity->site($slug);$d=$r->validate(['domain'=>'required|string|max:253','enrollment'=>'required|regex:/^[a-f0-9]{64}$/D']);
  $token=$secrets->randomSecret();
  DB::transaction(function()use($s,$d,$token,$secrets,$delivery){
   $c=$s->credential()->lockForUpdate()->first();
   abort_unless($c?->verified_at&&hash_equals($c->domain,$d['domain'])&&$c->enrollment_hash&&$c->enrollment_expires_at?->isFuture()&&hash_equals($c->enrollment_hash,$secrets->digest($d['enrollment'])),401);
   $c->update(['token_hash'=>$secrets->digest($token),'token_expires_at'=>now()->addDays(90),'enrollment_hash'=>null,'enrollment_expires_at'=>null,'last_connected_at'=>now()]);
   DB::table('mind2_external_grants')->where('centre_site_id',$s->id)->delete();
   $delivery->audit($s,'activated',null,$c->domain);
  },3);
  return response()->json(['token'=>$token,'domain'=>$d['domain'],'expires_in'=>7776000,'scope'=>'catalogue:read'])->header('Cache-Control','no-store');
 }
}
