import React,{useEffect,useState} from 'react';
import {Link,useParams,useSearchParams} from 'react-router-dom';
import {getJson} from './api.mjs';
const modeNames={phone:'تلفنی',online:'آنلاین',in_person:'حضوری'};
const price=(value,currency='IRR')=>Number(value).toLocaleString('fa-IR')+' '+(currency==='IRR'?'ریال':currency);
const dateTime=value=>new Date(value).toLocaleString('fa-IR',{dateStyle:'medium',timeStyle:'short',timeZone:'Asia/Tehran'});
export function ServiceCards({categories=[]}){
 return <>{categories.length?categories.map(c=><section className="panel" key={c.id}><h2>{c.name}</h2>{c.topics.length?<div className="services">{c.topics.map(t=><article key={t.id}><Link to={'/services/'+t.id}>{t.name}</Link><p>{t.minutes? t.minutes+' دقیقه':''}</p></article>)}</div>:<p>خدمتی در این دسته منتشر نشده است.</p>}</section>):<p>دسته‌ای منتشر نشده است.</p>}</>;
}
export function ServicePage({categories}){
 const {topic}=useParams();const t=categories.flatMap(c=>c.topics).find(t=>String(t.id)===topic);
 return t?<section className="panel"><h1>{t.name}</h1><p>مدت جلسه: {t.minutes} دقیقه</p><p>تعرفه پایه: {price(t.basePrice)}</p><p>شیوه ارائه: {(t.modes??[]).map(x=>modeNames[x]??x).join('، ')}</p><Link className="cta" to={'/book?topic='+t.id}>انتخاب مشاور و رزرو</Link></section>:<p role="alert">خدمت پیدا نشد.</p>;
}
function useData(url){
 const [state,setState]=useState({loading:true});useEffect(()=>{const controller=new AbortController();setState({loading:true});getJson(url,{signal:controller.signal}).then(data=>setState({data})).catch(e=>{if(e.name!=='AbortError')setState({error:true});});return ()=>controller.abort()},[url]);return state;
}
export function CounselorList({config,categories}){
 const [q,setQ]=useState(''),[topic,setTopic]=useState(''),[mode,setMode]=useState(''),[page,setPage]=useState(1);const u=new URLSearchParams({page});if(q)u.set('q',q);if(topic)u.set('topic',topic);if(mode)u.set('mode',mode);const state=useData(config.base+'/data/counselors?'+u);
 return <section><h1>مشاوران مرکز</h1><div className="m2-public-filters"><label>نام<input value={q} onChange={e=>{setQ(e.target.value);setPage(1)}}/></label><label>خدمت<select value={topic} onChange={e=>{setTopic(e.target.value);setPage(1)}}><option value="">همه</option>{categories.flatMap(c=>c.topics).map(t=><option key={t.id} value={t.id}>{t.name}</option>)}</select></label><label>نوع<select value={mode} onChange={e=>{setMode(e.target.value);setPage(1)}}><option value="">همه</option>{Object.entries(modeNames).map(([k,v])=><option key={k} value={k}>{v}</option>)}</select></label></div>
 {state.loading?<p role="status">در حال دریافت مشاوران…</p>:state.error?<p role="alert">دریافت مشاوران ناموفق بود.</p>:<><div className="services">{state.data.data.map(c=><article className="panel" key={c.id}><h2>{c.name}</h2><p>{c.title} {c.specialty}</p><p>{c.bio}</p><Link to={'/counselors/'+c.id}>پروفایل مشاور</Link></article>)}</div>{!state.data.data.length&&<p>مشاوری با این ویژگی‌ها یافت نشد.</p>}<div className="m2-public-filters"><button disabled={page<=1} onClick={()=>setPage(p=>p-1)}>قبلی</button><span>صفحه {page} از {state.data.lastPage}</span><button disabled={page>=state.data.lastPage} onClick={()=>setPage(p=>p+1)}>بعدی</button></div></>}
 </section>;
}
export function CounselorProfile({config}){
 const {counselor}=useParams();const state=useData(config.base+'/data/counselors/'+counselor);
 if(state.loading)return <p role="status">در حال دریافت پروفایل…</p>;if(state.error)return <p role="alert">مشاور در دسترس نیست.</p>;const c=state.data;
 return <article className="panel"><h1>{c.name}</h1><h2>{c.title}</h2><p>{c.specialty}</p><p>{c.biography||c.bio}</p>{[['تحصیلات',c.education],['تجربه',c.experience],['رویکرد',c.approach],['توضیحات رزرو',c.notice]].map(([k,v])=>v&&<section key={k}><h3>{k}</h3><p>{String(v)}</p></section>)}<h3>خدمات</h3><ul>{(c.topics??[]).map(t=><li key={t.id}><Link to={'/book?topic='+t.id+'&counselor='+c.id}>{t.name} — رزرو</Link></li>)}</ul></article>;
}
async function post(url,body={}){
 const response=await fetch(url,{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]')?.content??''},body:JSON.stringify(body)});
 if(!response.ok){let data;try{data=await response.json()}catch{}throw Error(data?.message??'درخواست انجام نشد.');}return response.json();
}
function Waiting({booking}){
 const status=booking.status==='paid'&&booking.appointmentStatus==='confirmed'?'نوبت تأیید شده':(['paid_review','verified','verification_review','manual_review'].includes(booking.status)?'پرداخت یا نوبت نیازمند بررسی مرکز است':booking.status==='expired'?'مهلت رزرو پایان یافته':'در انتظار تکمیل پرداخت');
 return <section className="panel"><h2>{status}</h2><dl><dt>کد نوبت</dt><dd>{booking.number}</dd><dt>مشاور</dt><dd>{booking.counselor}</dd><dt>جلسه</dt><dd>{dateTime(booking.start)}</dd><dt>شعبه</dt><dd>{booking.branch}</dd>{booking.mode==='phone'&&booking.phone&&<><dt>شماره تماس مرکز</dt><dd><a href={'tel:'+String(booking.phone).replace(/[^+0-9]/g,'')}>{booking.phone}</a></dd></>}<dt>مبلغ</dt><dd>{price(booking.amount,booking.currency)}</dd>{booking.reference&&<><dt>مرجع بانکی</dt><dd>{booking.reference}</dd></>}</dl></section>;
}
export function BookingPage({config,data,account}){
 const [params]=useSearchParams();const topics=(data.categories??[]).flatMap(c=>c.topics);const [topic,setTopic]=useState(params.get('topic')??''),[branch,setBranch]=useState(''),[mode,setMode]=useState(''),[counselor,setCounselor]=useState(params.get('counselor')??''),[from,setFrom]=useState(new Date().toLocaleDateString('en-CA',{timeZone:'Asia/Tehran'})),[slots,setSlots]=useState([]),[searched,setSearched]=useState(false),[booking,setBooking]=useState(null),[error,setError]=useState(''),[busy,setBusy]=useState(false);
 const selected=topics.find(t=>String(t.id)===topic);const query=new URLSearchParams({topic:topic||'',mode:mode||''});const users=useData(config.base+'/data/counselors?'+query);
 const receipt=params.get('ensha_phone_receipt');
 useEffect(()=>{if(receipt&&account?.authenticated)getJson(config.base+'/booking/'+encodeURIComponent(receipt)+'/receipt').then(setBooking).catch(()=>setError('دریافت وضعیت نوبت ممکن نیست.'));},[receipt,account?.authenticated,config.base]);
 const reset=()=>{setSlots([]);setSearched(false);setBooking(null);setError('')};
 const selection={branch_id:Number(branch),topic_id:Number(topic),counselor_id:Number(counselor),mode};
 const run=async fn=>{setBusy(true);setError('');try{await fn()}catch(e){setError(e.message||'ارتباط با مرکز ناموفق بود.')}finally{setBusy(false)}};
 return <section><h1>رزرو نوبت مشاوره</h1>{!account?.authenticated&&<p className="panel">برای نگهداری نوبت و پرداخت باید با حساب مراجعه‌کننده وارد شوید. <a className="cta" href={config.login}>ورود</a></p>}
 {receipt&&!account?.authenticated?<p>برای مشاهده وضعیت همین نوبت وارد حساب شوید.</p>:!receipt&&<div className="panel m2-public-filters"><label>خدمت<select value={topic} onChange={e=>{setTopic(e.target.value);setMode('');setCounselor('');reset()}}><option value="">انتخاب خدمت</option>{(data.categories??[]).map(c=><optgroup key={c.id} label={c.name}>{c.topics.map(t=><option key={t.id} value={t.id}>{t.name}</option>)}</optgroup>)}</select></label><label>شعبه<select value={branch} onChange={e=>{setBranch(e.target.value);reset()}}><option value="">انتخاب شعبه</option>{(data.branches??[]).map(b=><option key={b.id} value={b.id}>{b.name}</option>)}</select></label><label>نوع مشاوره<select value={mode} onChange={e=>{setMode(e.target.value);setCounselor('');reset()}}><option value="">انتخاب نوع</option>{(selected?.modes??[]).map(m=><option key={m} value={m}>{modeNames[m]??m}</option>)}</select></label><label>مشاور<select value={counselor} onChange={e=>{setCounselor(e.target.value);reset()}}><option value="">انتخاب مشاور</option>{(users.data?.data??[]).map(u=><option key={u.id} value={u.id}>{u.name}</option>)}</select></label><label>تاریخ شروع<input type="date" value={from} onChange={e=>{setFrom(e.target.value);reset()}}/></label><button disabled={busy||!topic||!mode||!branch||!counselor||!from} onClick={()=>run(async()=>{const end=new Date(from+'T00:00:00Z');end.setUTCDate(end.getUTCDate()+7);const q=new URLSearchParams({...selection,from,to:end.toISOString().slice(0,10)});const result=await getJson(config.base+'/booking/slots?'+q);setSlots(result.data);setSearched(true);})}>جست‌وجوی ساعات آزاد</button></div>}
 {searched&&!slots.length&&<p>در این بازه زمان آزادی برای رزرو وجود ندارد.</p>}
 {!booking&&slots.length>0&&<div className="services">{slots.map(s=><article className="panel" key={s.id}><p>{dateTime(s.start)}</p><p>{price(s.amount,s.currency)}</p><button disabled={busy||!account?.authenticated} onClick={()=>run(async()=>setBooking(await post(config.base+'/booking/hold',{...selection,slot_id:s.id})))}>نگهداری این نوبت</button></article>)}</div>}
 {booking&&<><Waiting booking={booking}/>{!receipt&&booking.status==='pending'&&<button disabled={busy} onClick={()=>run(async()=>{const r=await post(config.base+'/booking/'+booking.id+'/checkout');const url=new URL(r.redirect_url);if(url.origin!=='https://www.zarinpal.com'||!url.pathname.startsWith('/pg/StartPay/'))throw Error('نشانی درگاه معتبر نیست');location.assign(url.href);})}>پرداخت امن زرین‌پال</button>}{receipt&&<button disabled={busy} onClick={()=>run(async()=>setBooking(await getJson(config.base+'/booking/'+encodeURIComponent(receipt)+'/receipt')))}>به‌روزرسانی وضعیت</button>}</>}
 {error&&<p role="alert">{error}</p>}</section>;
}
