import React,{useEffect,useState} from 'react';
import {createRoot} from 'react-dom/client';
import {BrowserRouter,Routes,Route,Link,useLocation} from 'react-router-dom';
import {getJson,siteState} from './api.mjs';
import './site.css';
import {RuntimeDesign} from './runtime.jsx';
import {ServiceCards,ServicePage,CounselorList,CounselorProfile,BookingPage} from './public-pages.jsx';
import {AccountPage,ShopPage,ProductPage,TestPage,ReportPage} from './portal.jsx';
import {useLocalLibraries} from './libraries.jsx';
import {themeStyle} from '../core/site-design.mjs';
const root=document.getElementById('mind2-site');
function StatePanel({state,children,onRetry}){
  if(state.loading)return <p role="status" className="panel">در حال دریافت اطلاعات مرکز…</p>;
  if(state.error)return <div role="alert" className="panel"><p>{state.error.message}</p><button onClick={onRetry}>تلاش مجدد</button></div>;
  return children;
}
function Site({config}){
  const [state,setState]=useState(siteState({loading:true}));
  const [account,setAccount]=useState(null);
  const [revision,setRevision]=useState(0);
  useEffect(()=>{
    const controller=new AbortController();
    setState(siteState({loading:true}));
    getJson(config.catalog,{signal:controller.signal}).then(data=>setState(siteState({data}))).catch(error=>{if(error.name!=='AbortError')setState(siteState({error}));});
    getJson(config.session,{signal:controller.signal}).then(setAccount).catch(()=>{if(!controller.signal.aborted)setAccount(null);});
    return ()=>controller.abort();
  },[config.catalog,config.session,revision]);
  const info=state.data?.site??{};
  const services=state.data?.categories??[];
  const location=useLocation();
  const page=location.pathname==='/'?'home':location.pathname==='/about'?'about':location.pathname.startsWith('/p/')?location.pathname.slice(3):'unknown';
  const layoutPage=page==='unknown'?location.pathname.split('/')[1]||'home':page;
  const design=state.data?.design;
  const options=state.data?.options;useLocalLibraries(options,layoutPage,config);const mediaIds=[...new Set([...(design?.media??[]),options?.site?.logoMediaId].filter(Boolean))];const context={siteOptions:options?.site,theme:options?.theme,menus:options?.menus,primaryMenu:options?.primaryMenu,counselors:state.data?.counselors,assessments:state.data?.assessments,site:info,categories:services,base:config.base,login:config.login,account,media:Object.fromEntries(mediaIds.map(id=>[id,(config.mediaBase||config.base)+'/media/'+id]))};
  const header=<header className="site-shell-header"><div className="brand">{options?.site?.logoMediaId&&context.media[options.site.logoMediaId]?<img className="mind2-global-logo" src={context.media[options.site.logoMediaId]} alt={info.title??config.title}/>:null}<span>{info.title??config.title}</span></div><nav className="site-shell-nav" aria-label="منوی اصلی"><Link reloadDocument to="/">خانه</Link><Link reloadDocument to="/about">درباره مرکز</Link><Link reloadDocument to="/services">خدمات</Link><Link reloadDocument to="/counselors">مشاوران</Link><Link reloadDocument to="/book">رزرو</Link><Link reloadDocument to="/shop">آزمون‌ها</Link></nav><a className="login" href={account?.authenticated?config.base+'/account':config.login}>{account?.authenticated?'حساب '+account.name:'ورود'}</a></header>;
  const fallback=<main><StatePanel state={state} onRetry={()=>setRevision(x=>x+1)}>
    <Routes><Route path="/" element={<><section className="hero"><span>مرکز مشاوره</span><h1>{info.title??config.title}</h1><p>{info.description||'خدمات مرکز را مشاهده کنید.'}</p><a className="cta" href="#services">مشاهده خدمات</a></section><section id="services"><h2>خدمات مشاوره</h2>{services.length?<div className="services">{services.map(c=><article className="panel" key={c.id}><h3>{c.name}</h3>{c.topics?.length?<ul>{c.topics.map(t=><li key={t.id}>{t.name}</li>)}</ul>:<p>هنوز خدمتی منتشر نشده است.</p>}</article>)}</div>:<p className="panel">هنوز خدمتی منتشر نشده است.</p>}</section><section><h2>آزمون‌های منتشرشده</h2>{context.assessments?.length?<div className="services">{context.assessments.map(a=><article className="panel" key={a.id}><h3>{a.title}</h3><p>{a.description}</p></article>)}</div>:<p>آزمونی منتشر نشده است.</p>}</section></>}/><Route path="/about" element={<article className="panel"><h1>درباره {info.title??config.title}</h1><p>{info.description||'اطلاعات معرفی مرکز هنوز ثبت نشده است.'}</p></article>}/><Route path="/services" element={<ServiceCards categories={services}/>}/><Route path="/services/:topic" element={<ServicePage categories={services}/>}/><Route path="/counselors" element={<CounselorList config={config} categories={services}/>}/><Route path="/counselors/:counselor" element={<CounselorProfile config={config}/>}/><Route path="/book" element={<BookingPage config={config} data={state.data??{}} account={account}/>}/><Route path="/shop" element={<ShopPage config={config} account={account}/>}/><Route path="/shop/:product" element={<ProductPage config={config} account={account}/>}/><Route path="/account" element={<AccountPage config={config} account={account}/>}/><Route path="/account/tests/:assignment" element={<TestPage config={config}/>}/><Route path="/account/reports/:report" element={<ReportPage config={config}/>}/><Route path="*" element={<><h1>برگه پیدا نشد</h1><Link reloadDocument to="/">بازگشت به خانه</Link></>}/></Routes>
  </StatePanel></main>;
  return <div className="site" style={{'--primary':info.primaryColor??'#125f5b',...themeStyle(options?.theme)}}>{config.preview&&<p className="panel" role="status">پیش‌نمایش خصوصی پیش‌نویس؛ عملیات واقعی در این نمای آزمایشی انجام نمی‌شود.</p>}<RuntimeDesign design={design} page={page} layoutPage={layoutPage} context={context} headerFallback={header} pageFallback={fallback} footerFallback={<footer className="site-shell-footer">{info.title??config.title}</footer>}/></div>;
}
class SiteBoundary extends React.Component{constructor(p){super(p);this.state={failed:false}}static getDerivedStateFromError(){return {failed:true}}render(){return this.state.failed?<main className="panel" role="alert"><h1>نمایش سایت ناموفق بود</h1><p>لطفاً دوباره تلاش کنید.</p><button onClick={()=>location.reload()}>بارگذاری دوباره</button></main>:this.props.children}}
if(root){const config={...root.dataset};createRoot(root).render(<SiteBoundary><BrowserRouter basename={config.base}><Site config={config}/></BrowserRouter></SiteBoundary>);}
