import React,{useEffect,useState} from 'react';
import {createRoot} from 'react-dom/client';
import {BrowserRouter,Routes,Route,Link} from 'react-router-dom';
import {getJson,siteState} from './api.mjs';
import './site.css';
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
  return <div className="site" style={{'--primary':info.primaryColor??'#125f5b'}}>
    <header><div className="brand">{info.title??config.title}</div><nav aria-label="منوی اصلی"><Link to="/">خانه</Link><Link to="/about">درباره مرکز</Link></nav><a className="login" href={config.login}>{account?.authenticated?'حساب '+account.name:'ورود'}</a></header>
    <main><StatePanel state={state} onRetry={()=>setRevision(x=>x+1)}>
      <Routes><Route path="/" element={<><section className="hero"><span>مرکز مشاوره</span><h1>{info.title??config.title}</h1><p>{info.description||'خدمات مرکز را مشاهده کنید.'}</p><a className="cta" href="#services">مشاهده خدمات</a></section><section id="services"><h2>خدمات مشاوره</h2>{services.length?<div className="services">{services.map(c=><article className="panel" key={c.id}><h3>{c.name}</h3>{c.topics?.length?<ul>{c.topics.map(t=><li key={t.id}>{t.name}</li>)}</ul>:<p>هنوز خدمتی منتشر نشده است.</p>}</article>)}</div>:<p className="panel">هنوز خدمتی منتشر نشده است.</p>}</section></>}/><Route path="/about" element={<article className="panel"><h1>درباره {info.title??config.title}</h1><p>{info.description||'اطلاعات معرفی مرکز هنوز ثبت نشده است.'}</p></article>}/><Route path="*" element={<><h1>برگه پیدا نشد</h1><Link to="/">بازگشت به خانه</Link></>}/></Routes>
    </StatePanel></main><footer>{info.title??config.title}</footer>
  </div>;
}
if(root){const config={...root.dataset};createRoot(root).render(<BrowserRouter basename={config.base}><Site config={config}/></BrowserRouter>);}
