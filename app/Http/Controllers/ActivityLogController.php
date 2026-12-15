<?php
namespace App\Http\Controllers;
use App\Models\AuditLog;
use App\Services\JalaliDate;
use App\Services\SimpleXlsxExporter;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
class ActivityLogController extends Controller {
 private function query(Request $r) {
  abort_unless($r->user()->isSuperAdmin() && $r->user()->hasPermission('audit_logs.view'),403);
  $d=$r->validate(['from'=>'nullable|date','to'=>'nullable|date|after_or_equal:from','actor_id'=>'nullable|integer','level'=>'nullable|in:info,warning,error','period'=>'nullable|in:day,month,year']);
  $jalali=app(JalaliDate::class);[$jy]=$jalali->fromGregorian(now());[$gy,$gm,$gd]=$jalali->toGregorian($jy,1,1);[$monthBegin]=$jalali->currentMonthRange();
  $from=$d['from']??match($d['period']??'day'){'month'=>$monthBegin->toDateString(),'year'=>Carbon::create($gy,$gm,$gd)->toDateString(),default=>now()->toDateString()};$to=$d['to']??now()->toDateString();
  abort_if(Carbon::parse($from)->diffInDays(Carbon::parse($to))>740,422);
  return AuditLog::with('actor:id,first_name,last_name')->whereBetween('created_at',[Carbon::parse($from)->startOfDay(),Carbon::parse($to)->endOfDay()])->when($d['actor_id']??null,fn($q,$v)=>$q->where('actor_id',$v))->when($d['level']??null,fn($q,$v)=>$q->where('level',$v));
 }
 public function index(Request $r) {$logs=$this->query($r)->orderByDesc('id')->paginate(50)->withQueryString();return view('admin.activity',compact('logs'));}
 public function export(Request $r,SimpleXlsxExporter $xlsx,JalaliDate $jalali) {
  $q=$this->query($r);abort_if((clone $q)->count()>50000,422,'برای خروجی، بازه یا کاربر را محدود کنید (حداکثر ۵۰٬۰۰۰ رویداد).');
  $rows=$q->orderBy('id')->lazy(500)->map(fn($l)=>[$jalali->format($l->created_at).' '.$l->created_at->format('H:i:s'),$l->actor_id,trim($l->actor?->first_name.' '.$l->actor?->last_name),$l->event,$l->action,$l->route,$l->level,$l->context['status']??'',$l->context['type']??'']);
  $file=$xlsx->create('رویدادهای سامانه',['تاریخ','شناسه کاربر','کاربر','شرح','عملیات','صفحه','سطح','وضعیت HTTP','نوع خطا'],$rows);
  Audit::record('خروجی اکسل رویدادها',$r,'info',['rows'=>$file['rows']],null,'audit.export');
  return response()->download($file['path'],'ensha-activity.xlsx')->deleteFileAfterSend(true);
 }
 public function clientError(Request $r) {
  $d=$r->validate(['page'=>'required|string|max:255','kind'=>'required|in:javascript,promise']);
  $page=parse_url($d['page'],PHP_URL_PATH) ?: '/';
  Audit::record('خطای مرورگر',$r,'error',['page'=>mb_substr($page,0,255),'type'=>$d['kind']],null,'browser.error');return response()->noContent();
 }
}
