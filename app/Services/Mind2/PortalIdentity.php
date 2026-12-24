<?php
namespace App\Services\Mind2;
use App\Models\{CentreSite,Client,User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PortalIdentity {
 public function site(string $slug):CentreSite {
  return CentreSite::publiclyVisible()->with('centre')->where('slug',$slug)->firstOrFail();
 }
 public function client(Request $r,CentreSite $site):Client {
  $u=$r->user();
  abort_unless($u && $u->is_active && $u->status==='active' &&
   (bool)data_get($u->metadata,'demo_account')===(bool)$site->centre->is_demo &&
   $u->roleAssignments()->where('centre_id',$site->centre_id)->whereHas('role',fn($q)=>$q->where('slug','client')->where('is_active',true))->exists(),403);
  return DB::transaction(function()use($u,$site){
   User::whereKey($u->id)->lockForUpdate()->firstOrFail();
   $q=Client::withTrashed()->where('centre_id',$site->centre_id)->where('user_id',$u->id);
   $existing=(clone $q)->where('status','active')->whereNull('deleted_at')->whereNull('merged_into_id')->get();
   abort_if($existing->count()>1,409,'پرونده‌های حساب نیازمند بررسی مرکز هستند.');
   if($existing->count()===1)return $existing->first();
   abort_if($q->exists() || $site->centre->is_demo,403);
   return Client::create(['centre_id'=>$site->centre_id,'user_id'=>$u->id,'client_code'=>'NATIVE-'.Str::uuid(),'status'=>'active','created_by'=>$u->id]);
  },3);
 }
 public function manager(CentreSite $site):User {
  return User::where('is_active',true)->where('status','active')->whereHas('roleAssignments',fn($q)=>$q->where('centre_id',$site->centre_id)->whereHas('role',fn($r)=>$r->where('slug','manager')->where('is_active',true)))->firstOrFail();
 }
 public function live(CentreSite $site):void {abort_if($site->centre->is_demo,403,'در محیط آزمایشی عملیات واقعی غیرفعال است.');}
}
