import React,{useState,useEffect} from 'react';
export const shapes={
 wave:'M0 30 Q150 0 300 30 T600 30 T900 30 T1200 30 V100 H0Z',
 slope:'M0 100 L1200 0 V100Z',arc:'M0 100 Q600 -100 1200 100Z',
 peaks:'M0 100 L180 20 L360 70 L600 0 L850 70 L1020 30 L1200 100Z',
 steps:'M0 0 H240 V20 H480 V40 H720 V60 H960 V80 H1200 V100 H0Z'
};
export function Shape({type,color,height,top=false}){if(!shapes[type])return null;return <svg aria-hidden="true" className={'m2-shape '+(top?'top':'bottom')} viewBox="0 0 1200 100" preserveAspectRatio="none" style={{height:height??55,fill:color||'#fff'}}><path d={shapes[type]}/></svg>}
const lines=s=>String(s??'').split('\n').filter(Boolean).slice(0,30).map(v=>{let i=v.indexOf('|');return i<0?[v,'']:[v.slice(0,i),v.slice(i+1)]});
const icon={heart:'♡',star:'☆',check:'✓',phone:'☎',clock:'◷',user:'♙',book:'▤',shield:'⬡'};
export function Drawer({children,mobile,side='right'}){const [open,setOpen]=useState(false);useEffect(()=>{setOpen(false)},[mobile]);useEffect(()=>{if(!open)return;const cb=e=>{if(e.key==='Escape')setOpen(false)};window.addEventListener('keydown',cb);return()=>window.removeEventListener('keydown',cb)},[open]);if(!mobile)return children;return <div className="m2-drawer"><button type="button" className="m2-drawer-trigger" aria-label="باز کردن منو" aria-expanded={open} onClick={()=>setOpen(v=>!v)}>☰</button>{open&&<><button type="button" className="m2-drawer-scrim" aria-label="بستن منو" onClick={()=>setOpen(false)}/><div className={'m2-drawer-body '+side} role="dialog" aria-label="منوی سایت"><button aria-label="بستن منو" onClick={()=>setOpen(false)}>×</button>{children}</div></>}</div>}
export function ProWidget({type,p,ctx,bp,hrefFor,editing}){const entries=lines(p.items);const [active,setActive]=useState(0);const count=Math.max(1,entries.length);const index=active%count;useEffect(()=>{if(type!=='slider'||!p.autoPlay||editing||count<2)return;const t=setInterval(()=>setActive(i=>(i+1)%count),1000*p.interval);return()=>clearInterval(t)},[type,p.autoPlay,p.interval,count,editing]);const link=(url,label)=>{const href=hrefFor(url,ctx.base);return href?<a href={href}>{label}</a>:<span>{label}</span>};const image=(id,alt='')=>ctx.media?.[id]?<img src={ctx.media[id]} alt={alt} loading="lazy"/>:null;
 switch(type){
 case 'slider':{const [a,b]=entries[index]??[p.title,p.text];const media=[p.mediaId,p.mediaId2,p.mediaId3][index%3]||p.mediaId;return <div className={'m2-slider '+p.imagePosition} style={{minHeight:p.height}}><div className="m2-slider-copy"><div className="m2-slide-index">{index+1} / {count}</div><h2>{a||p.title}</h2><p>{b||p.text}</p>{p.buttonLabel&&link(p.buttonUrl,p.buttonLabel)}</div><div className="m2-slider-image">{image(media,a)}</div>{count>1&&<div className="m2-slide-controls"><button type="button" onClick={()=>setActive((index+count-1)%count)} aria-label="اسلاید قبل">‹</button><span>{entries.map((_,i)=><button type="button" className={index===i?'active':''} key={i} aria-label={'اسلاید '+(i+1)} onClick={()=>setActive(i)}>●</button>)}</span><button type="button" onClick={()=>setActive((index+1)%count)} aria-label="اسلاید بعد">›</button></div>}</div>}
 case 'icon_box':return <article className="m2-icon-card"><span aria-hidden="true">{icon[p.icon]}</span><h3>{link(p.url,p.title)}</h3><p>{p.text}</p></article>;
 case 'counter':return <div className="m2-counter"><strong>{p.number.toLocaleString('fa-IR')}{p.suffix}</strong><span>{p.title}</span></div>;
 case 'progress':return <div className="m2-progress"><span>{p.title} · {p.value}٪</span><progress max="100" value={p.value}/></div>;
 case 'tabs':return <div className="m2-tabs"><div role="tablist">{entries.map(([a],i)=><button key={i} role="tab" aria-selected={i===index} onClick={()=>setActive(i)}>{a}</button>)}</div><p role="tabpanel">{entries[index]?.[1]}</p></div>;
 case 'testimonials':return <div className="m2-quotes">{entries.map(([a,b],i)=><blockquote key={i}>{a}<cite>{b}</cite></blockquote>)}</div>;
 case 'gallery':return <div className="m2-gallery" style={{gridTemplateColumns:'repeat('+(bp==='mobile'?1:p.columns)+',1fr)'}}>{[p.mediaId,p.mediaId2,p.mediaId3].filter(Boolean).map((id,i)=><React.Fragment key={i}>{image(id)}</React.Fragment>)}</div>;
 case 'table':return <div className="m2-table-scroll"><table><thead><tr>{(entries[0]??[]).map((a,i)=><th key={i}>{a}</th>)}</tr></thead><tbody>{entries.slice(1).map(([a,b],i)=><tr key={i}><td>{a}</td><td>{b}</td></tr>)}</tbody></table></div>;
 case 'chart':return <div className="m2-native-chart"><h3>{p.title}</h3>{entries.map(([a,b],i)=><div key={i}><span>{a}</span><meter min="0" max={Math.max(1,...entries.map(x=>Number(x[1])||0))} value={Math.max(0,Number(b)||0)}/><b>{b}</b></div>)}</div>;
 case 'price_list':return <ul className="m2-price-list">{entries.map(([a,b],i)=><li key={i}><strong>{a}</strong><span>{b}</span></li>)}</ul>;
 case 'alert':return <div className="m2-notice" role="note">{p.text}</div>;
 case 'video':return /^https?:\/\/[^\s]+\.(mp4|webm)(\?.*)?$/i.test(p.url)?<video style={{width:'100%'}} controls preload="metadata" src={p.url}/>:link(p.url,p.title);
 case 'icon_list':return <ul className="m2-icon-list">{entries.map(([a,b],i)=><li key={i}>✓ {link(b,a)}</li>)}</ul>;
 default:return null;
 }
}
