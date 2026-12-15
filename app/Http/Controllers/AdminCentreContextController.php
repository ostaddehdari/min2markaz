<?php
namespace App\Http\Controllers;
use App\Models\Centre;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
class AdminCentreContextController extends Controller
{
 private function check(Request $r):void { $original=User::findOrFail($r->user()->id); abort_unless(($original->isSuperAdmin() || $original->roleAssignments()->whereHas('role',fn($q)=>$q->where('slug','super_admin')->where('is_active',true))->exists()) && $original->isActive() && !$r->session()->has('impersonator_id'),403); }
 public function enter(Request $r,Centre $centre) { $this->check($r);abort_unless($centre->is_active,422); $r->session()->put('admin_centre_id',$centre->id);$r->session()->regenerate(); Audit::record('ورود مدیر سامانه به پنل مرکز',$r,'info',['centre_id'=>$centre->id],$centre,'admin.centre.enter');return redirect()->route('dashboard'); }
 public function exit(Request $r) { $this->check($r);Audit::record('بازگشت مدیر به پنل سامانه',$r,'info',[],null,'admin.centre.exit');$r->session()->forget('admin_centre_id');$r->session()->regenerate();\Illuminate\Support\Facades\Auth::setUser(User::findOrFail($r->user()->id));return redirect()->route('dashboard'); }
}
