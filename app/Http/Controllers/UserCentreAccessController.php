<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Models\Permission;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class UserCentreAccessController extends Controller {
 private function check(Request $r,User $user):void {abort_unless($r->user()->can('update',$user),403);}
 private function permissions(Request $r){return Permission::where('is_active',true)->get()->filter(fn($p)=>!preg_match('/^(users\.|roles\.|permissions\.|centres\.|deployments\.|monitoring\.|audit_logs\.|profile_fields\.|reports\.)/',$p->slug) && $r->user()->hasPermission($p->slug));}
 public function edit(Request $r,User $user){$this->check($r,$user);abort_unless($r->user()->centre_id,422);$permissions=$this->permissions($r);$selected=DB::table('user_centre_permissions')->where('centre_id',$r->user()->centre_id)->where('user_id',$user->id)->pluck('permission_id')->all();return view('users.centre-access',compact('user','permissions','selected'));}
 public function save(Request $r,User $user){$this->check($r,$user);abort_unless($r->user()->centre_id,422);$d=$r->validate(['permissions'=>'nullable|array','permissions.*'=>'integer|distinct']);$allowed=$this->permissions($r)->pluck('id');foreach($d['permissions']??[] as $id)abort_unless($allowed->contains($id),403);DB::transaction(function()use($r,$user,$d){DB::table('users')->where('id',$user->id)->lockForUpdate()->first();DB::table('user_centre_permissions')->where('centre_id',$r->user()->centre_id)->where('user_id',$user->id)->delete();foreach($d['permissions']??[] as $id)DB::table('user_centre_permissions')->insert(['centre_id'=>$r->user()->centre_id,'user_id'=>$user->id,'permission_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);});Audit::record('تغییر دسترسی اختصاصی مرکز',$r,'warning',['target'=>$user->id,'centre_id'=>$r->user()->centre_id],$user,'user.centre.permissions');return back()->with('success','دسترسی‌های مرکز ذخیره شد.');}
 public function avatar(Request $r,User $user){
  $actor=$r->user();
  abort_unless($actor->can('update',$user)||($actor->hasPermission('staff.manage')&&$user->roleAssignments()
   ->where('centre_id',$actor->centre_id)->whereHas('role',fn($q)=>$q->where('slug','!=','client'))->exists()),403);
  $r->validate(['avatar'=>'required|image|mimes:jpeg,png,webp|max:2048']);
  $previous=$user->avatar_path;$path=$r->file('avatar')->store('avatars','public');
  $user->update(['avatar_path'=>$path]);
  if($previous&&$previous!==$path)\Illuminate\Support\Facades\Storage::disk('public')->delete($previous);
  Audit::record('تغییر تصویر کاربر',$r,'info',[],$user,'user.avatar');
  return redirect()->to(route('users.edit',$user).'#profile')->with('success','تصویر ذخیره شد.');
 }
}
