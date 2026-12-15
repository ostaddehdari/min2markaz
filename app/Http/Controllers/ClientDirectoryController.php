<?php
namespace App\Http\Controllers;
use App\Models\Client;
use App\Models\User;
use App\Models\Role;
use App\Models\Centre;
use App\Models\SessionReport;
use App\Support\ProfileForm;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class ClientDirectoryController extends Controller {
 private function check(Request $r,?Client $c=null,bool $write=false):void {
  abort_unless($r->user()->hasPermission($write?'clients.manage':'clients.view'),403);
  if($c) abort_unless($r->user()->isSuperAdmin() || (int)$c->centre_id===(int)$r->user()->centre_id,404);
 }
 public function index(Request $r) {
  $this->check($r);$profileFields=ProfileForm::fields('client')->reject(fn($f)=>in_array($f->field_type,ProfileForm::DISPLAY_TYPES,true));
  $d=$r->validate(['sort'=>'nullable|string|max:40','direction'=>'nullable|in:asc,desc','q'=>'nullable|string|max:100','centre_id'=>'nullable|integer','duplicates'=>'nullable|boolean']);
  $centreId=$r->user()->isSuperAdmin()?($d['centre_id']??null):$r->user()->centre_id;
  $q=Client::visibleTo($r->user())->whereNull('merged_into_id')->when($centreId,fn($q)=>$q->where('clients.centre_id',$centreId))->with(['user.profileValues','centre']);
  if($r->filled('q')){$term=addcslashes($d['q'],'%_\\');$q->whereHas('user',fn($u)=>$u->where('name','like',"%{$term}%")->orWhere('phone','like',"%{$term}%")->orWhere('national_id','like',"%{$term}%"));}
  if($r->boolean('duplicates')){$q->whereExists(function($s){$s->selectRaw('1')->from('clients as other')->join('users as other_u','other_u.id','=','other.user_id')->join('users as this_u','this_u.id','=','clients.user_id')->whereColumn('other.centre_id','clients.centre_id')->whereColumn('other.id','!=','clients.id')->whereNull('other.deleted_at')->whereNull('other.merged_into_id')->where(function($x){$x->where(fn($v)=>$v->whereColumn('other_u.national_id','this_u.national_id')->whereNotNull('this_u.national_id')->where('this_u.national_id','!=',''))->orWhere(fn($v)=>$v->whereColumn('other_u.phone','this_u.phone')->whereNotNull('this_u.phone')->where('this_u.phone','!=',''));});});}
  $sort=$d['sort']??'name';$dir=$d['direction']??'asc';
  if(in_array($sort,['name','phone','national_id'],true))$q->orderBy(User::select($sort)->whereColumn('users.id','clients.user_id'),$dir);
  elseif($sort==='centre')$q->orderBy(Centre::select('name')->whereColumn('centres.id','clients.centre_id'),$dir);
  elseif($sort==='status')$q->orderBy('clients.status',$dir);
  elseif(preg_match('/^field_(\d+)$/',$sort,$m) && $profileFields->contains('id',(int)$m[1]))$q->orderBy(DB::table('profile_values')->select('value')->whereColumn('profile_values.user_id','clients.user_id')->where('profile_field_id',(int)$m[1])->limit(1),$dir);
  else $q->orderByDesc('clients.id');
  $clients=$q->orderBy('clients.id')->paginate(20)->withQueryString();$centres=$r->user()->isSuperAdmin()?Centre::orderBy('name')->get():collect();
  return view('clients.directory',compact('clients','profileFields','centres','centreId'));
 }
 public function edit(Request $r,Client $client) {
  $this->check($r,$client,true);abort_if($client->merged_into_id,409);$user=$client->user->load('profileValues');$roles=Role::where('slug','client')->get();$profileFieldGroups=ProfileForm::fields('client')->groupBy('role');
  return view('clients.profile',compact('client','user','roles','profileFieldGroups'));
 }
 public function update(Request $r,Client $client) {
  $this->check($r,$client,true);abort_if($client->merged_into_id,409);$user=$client->user;
  $d=$r->validate(['first_name'=>'required|string|max:100','last_name'=>'required|string|max:100','phone'=>['required',new \App\Rules\IranianMobile,Rule::unique('users','phone')->ignore($user->id)],'national_id'=>['required',new \App\Rules\IranianNationalId,Rule::unique('users','national_id')->ignore($user->id)],'status'=>'required|in:active,inactive,archived']);
  $role=Role::where('slug','client')->firstOrFail();$values=ProfileForm::validate($r,$role);
  DB::transaction(function()use($user,$d,$client,$role,$values){$user->update(['first_name'=>$d['first_name'],'last_name'=>$d['last_name'],'name'=>trim($d['first_name'].' '.$d['last_name']),'phone'=>$d['phone'],'national_id'=>$d['national_id']]);ProfileForm::save($user,$role,$values);$client->update(['status'=>$d['status'],'profile_state'=>'complete']);});
  Audit::record('ویرایش مشخصات مراجع',$r,'info',['client_id'=>$client->id],$client,'client.profile.updated');return redirect()->route('clients.index')->with('success','مشخصات مراجع ذخیره شد.');
 }
 public function destroy(Request $r,Client $client) {
  $this->check($r,$client,true);abort_unless($r->user()->isSuperAdmin() || ($r->user()->assignedRole?->slug ?? $r->user()->role)==='manager',403);
  abort_if($client->appointments()->where('starts_at','>',now())->whereNotIn('status',['cancelled','completed','no_show'])->exists(),409,'ابتدا نوبت‌های آینده را تعیین تکلیف کنید.');
  $client->delete();Audit::record('حذف نرم مراجع',$r,'warning',['client_id'=>$client->id],$client,'client.deleted');return back()->with('success','مراجع از فهرست حذف شد؛ سوابق حفظ شدند.');
 }
 public function reports(Request $r,Client $client) {
  $this->check($r,$client);$reports=SessionReport::where('centre_id',$client->centre_id)->where('client_id',$client->id)->with(['counselor','template'])->latest()->paginate(20);
  $canRead=$r->user()->hasPermission('session_reports.view') && ($r->user()->isSuperAdmin() || ($r->user()->assignedRole?->slug ?? $r->user()->role)==='manager');
  return view('clients.reports',compact('client','reports','canRead'));
 }
}
