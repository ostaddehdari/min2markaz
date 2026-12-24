<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>مدیریت وب‌سایت‌های مرکز</title><style>
body{font:16px/1.8 Tahoma,sans-serif;background:#f3f7f6;color:#183b38;margin:0}main{max-width:1080px;margin:auto;padding:24px}section,article{background:white;border:1px solid #d9e6e2;border-radius:14px;padding:20px;margin:14px 0}h1,h2,h3{margin:.4em 0}button,a.action{font:inherit;color:#fff;border:0;background:#125f5b;padding:9px 14px;border-radius:8px;cursor:pointer;text-decoration:none;display:inline-block;margin:4px}button.secondary,a.secondary{background:#e4eeeb;color:#17423d}label{display:block;margin:10px 0}input,select,textarea{font:inherit;padding:8px;border:1px solid #a9c2bb;border-radius:6px;max-width:100%;box-sizing:border-box}input[type=text]{width:440px}pre{white-space:pre-wrap;word-break:break-all;background:#e7f1ed;padding:10px;direction:ltr}.status{color:#1e6a5d}.error{color:#9c2533}
</style></head><body><main><h1>مدیریت سایت‌های {{ $centre->name }}</h1><a href="{{ route('dashboard') }}">بازگشت به پنل مرکز</a>
<section><h2>ایجاد سایت</h2><form id="create"><label>شناسه انگلیسی سایت <input name="slug" pattern="[a-z0-9]+(-[a-z0-9]+)*" required maxlength="80" dir="ltr"></label><label>عنوان سایت <input name="title" required maxlength="140"></label><button>ایجاد پیش‌نویس</button></form></section>
<p id="notice" role="status" aria-live="polite"></p>
@forelse($rows as $row)
<article data-site="{{ $row['id'] }}"><h2>{{ $row['title'] }}</h2><p class="status">وضعیت: {{ ['draft'=>'پیش‌نویس','published'=>'منتشرشده','disabled'=>'غیرفعال'][$row['status']] }} · {{ $row['documents'] }} سند</p>
<p dir="ltr">{{ $row['slug'] }} @if($row['connection']['domain']) · {{ $row['connection']['domain'] }} @endif</p>
<a class="action" href="{{ route('mind2.builder.editor',[$centre,$row['id']]) }}">برگه‌ساز</a><a class="action secondary" href="{{ route('mind2.delivery.preview',[$centre,$row['id']]) }}">پیش‌نمایش پیش‌نویس</a>
@if($row['status']==='published')<a class="action secondary" href="{{ route('mind2.site.show',$row['slug']) }}">مشاهده سایت</a><a class="action secondary" href="{{ route('mind2.delivery.export',[$centre,$row['id']]) }}">دانلود ZIP مستقل</a>@endif
<button data-action="details">مدیریت انتشار و دامنه</button><div class="detail" hidden>
<h3>انتشار نسخه</h3><p class="documents"></p><button data-action="publish">انتشار اتمیک همه برگه‌ها</button><button class="secondary" data-action="disable">غیرفعال کردن سایت</button>
<label>نسخه قبلی <select class="releases"></select></label><button class="secondary" data-action="rollback">بازگردانی نسخه منتخب</button>
<h3>اتصال به هاست مقصد</h3><p class="connection"></p><label>دامنه مقصد (بدون https) <input class="domain" dir="ltr" type="text" maxlength="253"></label><button data-action="domain">ثبت دامنه و چالش DNS</button><button data-action="verify">بررسی TXT</button><button data-action="enrollment">صدور کد نصب یکبارمصرف</button><button class="secondary" data-action="revoke">ابطال اتصال</button><pre class="result" hidden></pre><h3>سابقه عملیات</h3><ul class="events"></ul>
</div></article>
@empty<section><p>هنوز سایتی ایجاد نشده است.</p></section>@endforelse
</main><script>
const base=@json(route('mind2.delivery.index',$centre)),siteBase=@json(route('mind2.site.store',$centre)),notice=document.querySelector('#notice'),csrf=document.querySelector('meta[name=csrf-token]').content;
async function api(url,method='GET',data){const r=await fetch(url,{method,credentials:'same-origin',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},body:data===undefined?undefined:JSON.stringify(data)});const v=r.status===204?{}:await r.json().catch(()=>({}));if(!r.ok)throw Error(v.message||'عملیات ناموفق بود');return v}
const details=new Map();
async function load(a){const id=a.dataset.site,d=await api(base+'/'+id+'/details');details.set(id,d);a.querySelector('.detail').hidden=false;a.querySelector('.documents').textContent=d.documents.map(x=>x.title+' (v'+x.version+')').join('، ')||'سندی وجود ندارد';a.querySelector('.connection').textContent=(d.connection.verified?'دامنه تأیید شده':'دامنه تأیید نشده')+' | '+(d.connection.active?'توکن فعال':'اتصال غیرفعال')+' | آخرین اتصال: '+(d.connection.last_connected_at??'—');a.querySelector('.domain').value=d.connection.domain??'';const sel=a.querySelector('.releases');sel.replaceChildren(...d.releases.map(x=>new Option('نسخه '+x.sequence,x.sequence)));const ul=a.querySelector('.events');ul.replaceChildren(...d.events.map(x=>{const li=document.createElement('li');li.textContent=x.event+' — '+(x.domain??'')+' '+x.created_at;return li}));}
document.querySelector('#create').addEventListener('submit',async e=>{e.preventDefault();const f=new FormData(e.target);try{await api(siteBase,'POST',{slug:f.get('slug'),settings:{title:f.get('title')}});location.reload()}catch(err){notice.textContent=err.message;notice.className='error'}});
document.addEventListener('click',async e=>{const b=e.target.closest('[data-action]');if(!b)return;const a=b.closest('article'),id=a.dataset.site,act=b.dataset.action,result=a.querySelector('.result');b.disabled=true;notice.textContent='';try{
 if(act==='details'){await load(a);return;}const d=details.get(id);if(!d)return;
 if(act==='publish'){await api(base+'/'+id+'/publish','POST',{versions:Object.fromEntries(d.documents.map(x=>[x.id,x.version]))});location.reload();return}
 if(act==='rollback'){if(!confirm('نسخه منتخب بازگردانده شود؟'))return;await api(base+'/'+id+'/rollback','POST',{sequence:Number(a.querySelector('.releases').value)});location.reload();return}
 if(act==='disable'){if(!confirm('نمایش عمومی و اتصال سایت غیرفعال شود؟'))return;await api(siteBase+'/'+id,'PUT',{status:'disabled',settings:d.site.settings});location.reload();return}
 let data={};if(act==='domain'){if(!confirm('تغییر دامنه، اتصال قبلی را باطل می‌کند. ادامه؟'))return;data=await api(siteBase+'/'+id+'/domain','POST',{domain:a.querySelector('.domain').value});result.textContent='TXT '+data.name+' = '+data.value;result.hidden=false}
 else if(act==='verify'){await api(siteBase+'/'+id+'/domain/verify','POST',{});result.hidden=true}
 else if(act==='enrollment'){data=await api(siteBase+'/'+id+'/enrollment','POST',{});result.textContent='کد یکبارمصرف (۳۰ دقیقه): '+data.enrollment;result.hidden=false}
 else if(act==='revoke'){if(!confirm('اتصال فعلی باطل شود؟'))return;await api(siteBase+'/'+id+'/token','DELETE');result.hidden=true}
 await load(a);notice.textContent='عملیات انجام شد';notice.className='status';
}catch(err){notice.textContent=err.message;notice.className='error'}finally{b.disabled=false}});
</script></body></html>
