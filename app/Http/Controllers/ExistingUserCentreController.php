<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Models\Role;
use App\Models\Centre;
use App\Support\Audit;
use App\Support\PhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ExistingUserCentreController extends Controller {
 public function store(Request $r) {
  abort_unless($r->user()->hasPermission('users.create'),403);
  $r->merge(['national_id'=>PhoneNormalizer::normalizeDigits($r->input('national_id',''))]);
  $d=$r->validate(['national_id'=>['required',new \App\Rules\IranianNationalId],'role_id'=>'required|integer','centre_id'=>'nullable|integer']);
  $centreId=$r->user()->isSuperAdmin()?($d['centre_id']??null):$r->user()->centre_id;abort_unless($centreId && Centre::whereKey($centreId)->where('is_active',true)->exists(),422);
  $role=Role::active()->assignableBy($r->user())->findOrFail($d['role_id']);abort_unless($role->scope!=='global' && !in_array($role->slug,['super_admin','manager'],true),403);
  $user=User::where('national_id',$d['national_id'])->firstOrFail();
  abort_unless(!$user->isSuperAdmin() && !$user->roleAssignments()->whereHas('role',fn($q)=>$q->whereIn('slug',['super_admin','manager']))->exists(),403);
  DB::transaction(function()use($user,$role,$centreId,$r){DB::table('users')->where('id',$user->id)->lockForUpdate()->first();$user->roleAssignments()->firstOrCreate(['role_id'=>$role->id,'centre_id'=>$centreId],['branch_id'=>null]);});
  Audit::record('افزودن فرد موجود به مرکز',$r,'info',['centre_id'=>$centreId,'role_id'=>$role->id],$user,'user.centre.link');return redirect()->route('users.show',$user)->with('success','همان شخص به مرکز اضافه شد؛ اطلاعات ورود او حفظ شد.');
 }
}
