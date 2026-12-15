<!doctype html>
<html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>پیشخوان نوبت تلفنی — {{ $centre->name }}</title>
<style>
body{font:16px/1.85 Tahoma,sans-serif;background:#f4f7f5;color:#18362d;margin:0}main{max-width:1250px;margin:auto;padding:24px}
header,.toolbar,.cards,.links{display:flex;align-items:center;gap:14px;flex-wrap:wrap}header{justify-content:space-between}.links a,.button{display:inline-block;background:#145f4b;color:white;padding:9px 14px;border-radius:9px;text-decoration:none}
form,.panel{background:white;border:1px solid #d9e5dd;border-radius:14px;padding:17px;margin:16px 0}form{display:flex;gap:12px;flex-wrap:wrap;align-items:end}label{display:grid;gap:5px}input,select{padding:9px;border:1px solid #9cb6a7;border-radius:8px;min-width:130px;font:inherit}button{cursor:pointer;border:0;background:#145f4b;color:white;padding:11px 20px;border-radius:9px;font:inherit}.cards div{background:#e5f3eb;padding:10px 17px;border-radius:12px}table{width:100%;border-collapse:collapse;min-width:790px}th,td{text-align:right;padding:11px;border-bottom:1px solid #e4eee7;vertical-align:top}th{background:#eff7f1}.table-wrap{overflow-x:auto}.muted{color:#607970}.danger{color:#aa4f20}.pagination{display:flex;gap:14px;align-items:center;margin:15px 0}@media(max-width:650px){main{padding:10px}form{display:grid}input,select{width:100%}}
.telephone-calendar-grid{display:grid;grid-template-columns:repeat(7,minmax(130px,1fr));gap:7px;overflow-x:auto}.telephone-calendar-day{background:#f5faf6;border:1px solid #d9e6dd;border-radius:8px;padding:8px;min-height:95px}.telephone-calendar-day h3{font-size:.88rem;margin:0}.telephone-calendar-day p{font-size:.8rem;margin:6px 0;background:#e0f1e7;border-radius:6px;padding:4px}@media(max-width:650px){.telephone-calendar-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style></head><body><main>
<header><div><h1>نوبت‌های تلفنی {{ $centre->name }}</h1><p class="muted">گزارش بر اساس ساعت تهران؛ اطلاعات نوبت از سامانهٔ اصلی خوانده می‌شود.</p></div>
<nav class="links" aria-label="بخش‌های مدیریت"><a href="{{ route('dashboard') }}">پیشخوان</a>
@if(auth()->user()->isSuperAdmin() || \App\Models\UserRoleCentre::where('user_id',auth()->id())->where('centre_id',$centre->id)->whereNull('branch_id')->exists())
<a href="{{ route('appointments.calendar') }}">تقویم روز، هفته و ماه</a>
@endif
@if(auth()->user()->hasPermission('integrations.manage') && (auth()->user()->isSuperAdmin() || \App\Models\UserRoleCentre::where('user_id',auth()->id())->where('centre_id',$centre->id)->whereNull('branch_id')->exists()))<a href="{{ route('centres.telephone-integrations.index',$centre) }}">اتصال پرداخت و پیامک</a>@endif</nav></header>
<section class="panel" id="telephone-calendar" data-events-url="{{ route('centres.telephone-desk.events',$centre) }}">
<div class="toolbar"><h2>تقویم شمسی نوبت‌ها</h2>
<label>نمای تقویم<select data-view><option value="month">ماه</option><option value="week">هفته</option><option value="day">روز</option></select></label>
<button type="button" data-prev aria-label="بازه پیشین">قبلی</button><button type="button" data-today>امروز</button><button type="button" data-next aria-label="بازه بعدی">بعدی</button><strong data-title></strong></div>
<p role="status" data-calendar-status></p><div data-calendar-grid class="telephone-calendar-grid"></div>
</section>
<form method="get"><label>از تاریخ میلادی (فیلتر)<input type="date" name="from" value="{{ request('from',now('Asia/Tehran')->toDateString()) }}"></label>
<label>تا تاریخ میلادی (فیلتر)<input type="date" name="to" value="{{ request('to',now('Asia/Tehran')->addMonth()->toDateString()) }}"></label>
<label>شعبه<select name="branch_id"><option value="">شعب مجاز</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)request('branch_id')===(string)$branch->id)>{{ $branch->name }}</option>@endforeach</select></label>
<label>وضعیت<select name="status"><option value="">همه</option>@foreach(['pending'=>'در انتظار','confirmed'=>'تأییدشده','cancelled'=>'لغوشده','completed'=>'انجام‌شده','no_show'=>'عدم حضور'] as $code=>$label)<option value="{{ $code }}" @selected(request('status')===$code)>{{ $label }}</option>@endforeach</select></label>
<label>شماره نوبت / نام مراجع<input name="q" maxlength="100" value="{{ request('q') }}"></label><button type="submit">نمایش</button></form>
<div class="toolbar"><div class="cards"><div>نتایج: {{ $rows->total() }}</div><div>در این صفحه تأییدشده: {{ $counts->get('confirmed',0) }}</div><div>در انتظار: {{ $counts->get('pending',0) }}</div></div>
<a class="button" href="{{ route('centres.telephone-desk.export',array_merge(['centre'=>$centre->id],request()->except('page'))) }}">دریافت CSV (حداکثر ۵۰۰۰ ردیف)</a></div>
<section class="panel"><h2>فهرست نوبت‌ها</h2><div class="table-wrap"><table><thead><tr><th>شماره</th><th>مراجع</th><th>شعبه</th><th>مشاور / خدمت</th><th>زمان تهران</th><th>وضعیت</th><th>مبلغ</th></tr></thead><tbody>
@forelse($rows as $a)<tr><td>{{ $a->appointment_number }}</td><td>{{ $a->client?->user?->name ?? '—' }}</td><td>{{ $a->branch?->name ?? '—' }}</td>
<td>{{ $a->counselor?->display_name ?? '—' }}<br><span class="muted">{{ $a->topic?->name ?? $a->topic_name_snapshot }}</span></td>
<td><time datetime="{{ $a->starts_at->toIso8601String() }}">{{ strtr(app(\App\Services\JalaliDate::class)->format($a->starts_at->copy()->timezone('Asia/Tehran')).' '.$a->starts_at->copy()->timezone('Asia/Tehran')->format('H:i'),'0123456789','۰۱۲۳۴۵۶۷۸۹') }}</time></td>
<td>{{ ['pending'=>'در انتظار','confirmed'=>'تأییدشده','cancelled'=>'لغوشده','completed'=>'انجام‌شده','no_show'=>'عدم حضور'][$a->status] ?? $a->status }}</td><td>{{ number_format($a->final_price) }} ریال</td></tr>
@empty<tr><td colspan="7">در این بازه نوبت تلفنی ثبت نشده است.</td></tr>@endforelse
</tbody></table></div></section>
<div class="pagination"><span>صفحه {{ $rows->currentPage() }} از {{ $rows->lastPage() }}</span>
@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">صفحه قبل</a>@endif
@if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">صفحه بعد</a>@endif</div>
<p class="muted">تغییر وضعیت و جابه‌جایی نوبت از تقویم مرکز، با مجوز مدیریت و سیاست‌های مالی آن انجام می‌شود. برای نوبت پرداخت‌شده پیش از لغو، وضعیت وجه را بررسی کنید.</p>
</main><script>
(()=>{const root=document.getElementById('telephone-calendar'),zone='Asia/Tehran',one=86400000;
const grid=root.querySelector('[data-calendar-grid]'),title=root.querySelector('[data-title]'),status=root.querySelector('[data-calendar-status]'),view=root.querySelector('[data-view]');
const fa=new Intl.DateTimeFormat('fa-IR-u-ca-persian',{timeZone:zone,year:'numeric',month:'long',day:'numeric',weekday:'long'});
const clock=new Intl.DateTimeFormat('fa-IR',{timeZone:zone,hour:'2-digit',minute:'2-digit'});
const iso=d=>new Intl.DateTimeFormat('en-CA',{timeZone:zone,year:'numeric',month:'2-digit',day:'2-digit'}).format(d);
const parts=d=>Object.fromEntries(fa.formatToParts(d).map(p=>[p.type,p.value]));
const persianDay=new Intl.DateTimeFormat('en-u-ca-persian',{timeZone:zone,day:'numeric'});
const add=(d,n)=>new Date(d.getTime()+n*one);
let anchor=new Date(),seq=0;
const monthStart=d=>{let cursor=new Date(iso(d)+'T12:00:00Z');for(let i=0;i<32&&Number(persianDay.format(cursor))!==1;i++)cursor=add(cursor,-1);return cursor;};
const make=(tag,text)=>{const el=document.createElement(tag);el.textContent=text;return el;};
async function render(){const token=++seq,mode=view.value;let first,last;
 if(mode==='month'){first=monthStart(anchor);last=add(monthStart(add(first,35)),-1);}
 else if(mode==='week'){const d=new Date(iso(anchor)+'T12:00:00Z');first=add(d,-((d.getUTCDay()+1)%7));last=add(first,6);}
 else {first=new Date(iso(anchor)+'T12:00:00Z');last=first;}
 title.textContent=mode==='month'?parts(first).month+' '+parts(first).year:fa.format(first)+(mode==='week'?' تا '+fa.format(last):'');
 status.textContent='در حال دریافت تقویم…';grid.replaceChildren();
 const query=new URLSearchParams({from:iso(first),to:iso(last)});
 const branch=new URLSearchParams(location.search).get('branch_id');if(branch)query.set('branch_id',branch);
 try{const response=await fetch(root.dataset.eventsUrl+'?'+query,{credentials:'same-origin',headers:{Accept:'application/json'}});
 const data=await response.json();if(!response.ok)throw Error(data.message||'تقویم در دسترس نیست.');if(token!==seq)return;
 const map=new Map();for(const item of data.data||[]){const day=iso(new Date(item.start));if(!map.has(day))map.set(day,[]);map.get(day).push(item);}
 for(let d=first;d<=last;d=add(d,1)){const cell=make('article','');cell.className='telephone-calendar-day';
 cell.append(make('h3',fa.format(d)));for(const item of map.get(iso(d))||[]){const e=make('p',clock.format(new Date(item.start))+' · '+item.counselor+' · '+item.branch+' · '+item.number);cell.append(e);}
 grid.append(cell);}status.textContent='';}catch(e){if(token===seq)status.textContent=e.message;}}
 root.querySelector('[data-prev]').onclick=()=>{anchor=add(anchor,view.value==='month'?-31:view.value==='week'?-7:-1);render()};
 root.querySelector('[data-next]').onclick=()=>{anchor=add(anchor,view.value==='month'?31:view.value==='week'?7:1);render()};
 root.querySelector('[data-today]').onclick=()=>{anchor=new Date();render()};view.onchange=render;render();})();
</script></body></html>
