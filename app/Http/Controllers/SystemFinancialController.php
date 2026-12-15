<?php
namespace App\Http\Controllers;
use App\Models\Centre;
use App\Services\JalaliDate;
use App\Services\SimpleXlsxExporter;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
class SystemFinancialController extends Controller {
 public function index(Request $r,JalaliDate $jalali) {
  $data=$this->data($r,$jalali);return view('admin.financial',$data);
 }
 private function data(Request $r,JalaliDate $jalali):array {
  abort_unless($r->user()->isSuperAdmin(),403);
  $d=$r->validate(['centre_id'=>'nullable|integer|exists:centres,id','period'=>'nullable|in:month,year,custom','year'=>'nullable|integer|min:1300|max:1600','month'=>'nullable|integer|min:1|max:12','from'=>'nullable|date','to'=>'nullable|date|after_or_equal:from']);
  [$jy,$jm]=$jalali->fromGregorian(now());$year=$d['year']??$jy;$month=$d['month']??$jm;$period=$d['period']??'year';$centreId=$d['centre_id']??null;
  $startMonth=$period==='month'?$month:1;$endYear=$period==='month'&&$month<12?$year:$year+1;$endMonth=$period==='month'&&$month<12?$month+1:1;
  [$gy,$gm,$gd]=$jalali->toGregorian($year,$startMonth,1);$begin=Carbon::create($gy,$gm,$gd)->startOfDay();
  [$gy,$gm,$gd]=$jalali->toGregorian($endYear,$endMonth,1);$end=Carbon::create($gy,$gm,$gd)->subDay()->endOfDay();
  if($period==='custom'){$begin=Carbon::parse($d['from']??now()->startOfMonth())->startOfDay();$end=Carbon::parse($d['to']??now())->endOfDay();}
  abort_if($begin->gt($end)||$begin->diffInDays($end)>740,422,'بازه باید حداکثر دو سال باشد.');
  $from=$begin->toDateString();$to=$end->toDateString();
  $scoped=fn($table)=>DB::table($table)->when($centreId,fn($q)=>$q->where('centre_id',$centreId));
  $appointments=$scoped('appointments')->whereBetween('starts_at',[$begin,$end]);
  $payments=$scoped('payment_transactions')->where('status','posted')->whereBetween('occurred_at',[$begin,$end]);
  $settlements=$scoped('counselor_settlements')->where('status','paid')->whereBetween('paid_at',[$begin,$end]);
  $payroll=$scoped('staff_payroll_runs')->where('status','paid')->whereBetween('paid_at',[$begin,$end]);
  $attendance=$scoped('staff_work_sessions')->whereIn('status',['closed','corrected'])->whereBetween('started_at',[$begin,$end]);
  $incoming=(int)(clone $payments)->where('signed_amount','>',0)->sum('signed_amount');$refunds=abs((int)(clone $payments)->where('signed_amount','<',0)->sum('signed_amount'));
  $counselorPaid=(int)(clone $settlements)->sum('paid_amount');$staffPaid=(int)(clone $payroll)->sum('total_payable_amount');
  // Current financial system uses IRR. Never combine unlike currencies.
  $currencies=(clone $appointments)->distinct()->pluck('currency')->concat((clone $payments)->distinct()->pluck('currency'))->concat((clone $settlements)->distinct()->pluck('currency'))->filter()->unique()->values();
  abort_if($currencies->contains(fn($c)=>$c!=='IRR'),422,'این گزارش تجمیعی برای ریال است؛ مراکز دارای ارز متفاوت را جدا بررسی کنید.');
  $metrics=[['label'=>'تعداد مراکز','value'=>$centreId?1:Centre::count()],['label'=>'مراجعین دارای نوبت','value'=>(clone $appointments)->distinct()->count('client_id')],
   ['label'=>'تعداد نوبت‌ها','value'=>(clone $appointments)->count()],['label'=>'جلسات انجام‌شده','value'=>(clone $appointments)->where('status','completed')->count()],
   ['label'=>'جلسات انجام‌نشده','value'=>(clone $appointments)->where('starts_at','<=',now())->where('status','!=','completed')->count()],
   ['label'=>'نوبت لغوشده','value'=>(clone $appointments)->where('status','cancelled')->count()],['label'=>'عدم حضور مراجع','value'=>(clone $appointments)->where('status','no_show')->count()],
   ['label'=>'جلسات حضوری','value'=>(clone $appointments)->where('mode','in_person')->count()],['label'=>'جلسات مجازی','value'=>(clone $appointments)->whereIn('mode',['video','phone'])->count()],
   ['label'=>'ارزش نوبت‌های لغونشده (ریال)','value'=>(int)(clone $appointments)->where('status','!=','cancelled')->sum('final_price')],
   ['label'=>'دریافت‌ها (ریال)','value'=>$incoming],['label'=>'برگشت وجه (ریال)','value'=>$refunds],['label'=>'خالص دریافت (ریال)','value'=>$incoming-$refunds],
   ['label'=>'مانده نوبت‌های لغونشده (ریال)','value'=>(int)(clone $appointments)->where('status','!=','cancelled')->sum('balance_amount')],
   ['label'=>'پرداخت به مشاوران (ریال)','value'=>$counselorPaid],['label'=>'حقوق پرداخت‌شده کارکنان (ریال)','value'=>$staffPaid],
   ['label'=>'خالص پس از تسویه و حقوق (ریال)','value'=>$incoming-$refunds-$counselorPaid-$staffPaid],
   ['label'=>'ساعات حضور ثبت‌شده','value'=>round((int)(clone $attendance)->sum('duration_minutes')/60,1)],
   ['label'=>'افراد دارای حضور','value'=>(clone $attendance)->distinct()->count('staff_id')]];
  // Group in SQL before loading; each result is one day per centre.
  $daily=(clone $payments)->selectRaw('DATE(occurred_at) as day, SUM(signed_amount) as received')->groupByRaw('DATE(occurred_at)')->get();
  $paidDaily=(clone $settlements)->selectRaw('DATE(paid_at) as day, SUM(paid_amount) as paid')->groupByRaw('DATE(paid_at)')->get();
  $wageDaily=(clone $payroll)->selectRaw('DATE(paid_at) as day, SUM(total_payable_amount) as paid')->groupByRaw('DATE(paid_at)')->get();
  $months=collect();[$sy,$sm]=$jalali->fromGregorian($begin);[$ey,$em]=$jalali->fromGregorian($end);
  for($y=$sy,$m=$sm;$y<$ey||($y===$ey&&$m<=$em);){$key=sprintf('%04d-%02d',$y,$m);$months[$key]=['label'=>$jalali->monthLabel($key),'received'=>0,'paid'=>0];$m++;if($m>12){$m=1;$y++;}}
  foreach($daily as $row){$key=$jalali->monthKey($row->day);$v=$months[$key]??['label'=>$jalali->monthLabel($key),'received'=>0,'paid'=>0];$v['received']+=(int)$row->received;$months[$key]=$v;}
  foreach($paidDaily->concat($wageDaily) as $row){$key=$jalali->monthKey($row->day);$v=$months[$key]??['label'=>$jalali->monthLabel($key),'received'=>0,'paid'=>0];$v['paid']+=(int)$row->paid;$months[$key]=$v;}
  $months=$months->sortKeys()->values();$centres=Centre::orderBy('name')->get(['id','name']);
  return compact('metrics','months','centres','centreId','period','year','month','from','to');
 }
 public function export(Request $r,JalaliDate $jalali,SimpleXlsxExporter $xlsx) {
  $d=$this->data($r,$jalali);$rows=collect($d['metrics'])->map(fn($v)=>[$v['label'],$v['value']])->concat($d['months']->map(fn($v)=>[$v['label'],$v['received'],$v['paid']]));
  $file=$xlsx->create('گزارش مالی سامانه',['عنوان / ماه','مقدار / خالص دریافت (ریال)','پرداخت مشاور و حقوق (ریال)'],$rows);Audit::record('خروجی گزارش مالی سامانه',$r,'info',['centre_id'=>$d['centreId'],'from'=>$d['from'],'to'=>$d['to']],null,'system.finance.export');
  return response()->download($file['path'],'ensha-financial-summary.xlsx')->deleteFileAfterSend(true);
 }
}
