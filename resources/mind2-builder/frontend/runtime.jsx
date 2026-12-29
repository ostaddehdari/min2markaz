import React,{useState,useLayoutEffect,useRef} from 'react';
import {registry,validateDocument,styleAt,bpFor,safeUrl,chooseLayout} from '../core/schema.mjs';
import './runtime.css';
import {menuTree,resolveBinding,themeStyle} from '../core/site-design.mjs';

const pairLines=s=>String(s??'').split('\n').filter(x=>x.trim()).slice(0,100).map(line=>{const i=line.indexOf('|');return i<0?[line,'']:[line.slice(0,i),line.slice(i+1)];});
export function hrefFor(value,base=''){
 if(!safeUrl(value))return undefined;
 if(value.startsWith('/'))return (base.replace(/\/$/,'')||'')+value;
 return value;
}
const TextLink=({url,ctx,children,className})=>{const href=hrefFor(url,ctx.base);return href?<a className={className} href={href}>{children}</a>:<span>{children}</span>;};
function Links({items,ctx,mobileDrawer=false,bp}){
 const content=<nav aria-label="منو" className="m2-links">{pairLines(items).map(([title,url],i)=><TextLink key={i} url={url} ctx={ctx}>{title}</TextLink>)}</nav>;
 return mobileDrawer&&bp==='mobile'?<details className="m2-menu"><summary>منو</summary>{content}</details>:content;
}
function MenuTree({items,ctx,bp,mobileDrawer}){
 let tree;try{tree=menuTree(items)}catch{return null;}
 const render=nodes=><ul className="m2-menu-tree">{nodes.map(n=><li key={n.id}>{n.children.length?<details><summary>{n.label}</summary><TextLink url={n.url} ctx={ctx}>مشاهده {n.label}</TextLink>{render(n.children)}</details>:<TextLink url={n.url} ctx={ctx}>{n.label}</TextLink>}</li>)}</ul>;
 const nav=<nav aria-label="منوی اصلی">{render(tree)}</nav>;
 return mobileDrawer&&bp==='mobile'?<details className="m2-menu"><summary>منو</summary>{nav}</details>:nav;
}
function Image({mediaId,alt='',ctx,width}){const src=mediaId&&ctx.media?.[mediaId];return src?<img className="m2-image" src={src} alt={alt} style={width?{width}:undefined}/>:null;}
const Unavailable=({title})=><div className="m2-unavailable">{title} — هنوز داده‌ای منتشر نشده است.</div>;
const Renderers={
 heading:({p})=>React.createElement(['h1','h2','h3','h4'].includes(p.level)?p.level:'h2',null,p.text),
 text:({p,ctx})=><p className="m2-text">{resolveBinding(p.binding,ctx,p.text)}</p>,
 site_intro:({p,ctx})=><article><h2>{p.title}</h2><h3>{ctx.site?.title}</h3><p>{ctx.site?.description}</p></article>,
 hero:({p,ctx})=><div className="m2-hero"><div>{p.eyebrow&&<small>{p.eyebrow}</small>}<h1>{p.title}</h1><p>{p.text}</p>{p.buttonLabel&&<TextLink className="m2-button" url={p.buttonUrl} ctx={ctx}>{p.buttonLabel}</TextLink>}</div><Image mediaId={p.mediaId} alt="" ctx={ctx}/></div>,
 services:({p,ctx})=><div id="services" className="m2-cards">{p.items?pairLines(p.items).slice(0,p.count??12).map(([a,b],i)=><article key={i}><h3>{a}</h3><p>{b}</p></article>):(ctx.categories??[]).slice(0,p.count??12).map(c=><article key={c.id}><h3>{c.name}</h3><ul>{(c.topics??[]).map(t=><li key={t.id}><TextLink url={'/services/'+t.id} ctx={ctx}>{t.name}</TextLink></li>)}</ul></article>)}</div>,
 product_grid:({p,ctx})=><section className="m2-cards">{(ctx.assessments??[]).slice(0,p.count??12).map(a=><article key={a.id}><TextLink url={'/shop/'+a.id} ctx={ctx}>{a.title}</TextLink><p>{a.price?.toLocaleString('fa-IR')} {a.currency}</p></article>)}</section>,
 faq:({p})=><div>{pairLines(p.items).map(([a,b],i)=><details key={i} className="m2-faq"><summary>{a}</summary><p>{b}</p></details>)}</div>,
 contact_cta:({p,ctx})=><div id="contact"><h2>{p.title}</h2><p>{p.text}</p><TextLink className="m2-button" url={p.buttonUrl} ctx={ctx}>{p.buttonLabel}</TextLink></div>,
 button:({p,ctx})=><TextLink className="m2-button" url={p.url} ctx={ctx}>{p.text}</TextLink>,
 image:({p,ctx})=><Image mediaId={p.mediaId} alt={p.alt} ctx={ctx}/>,
 logo:({p,ctx})=><TextLink url="/" ctx={ctx}><Image mediaId={p.mediaId} alt={p.text} width={p.width} ctx={ctx}/>{!ctx.media?.[p.mediaId]&&<strong>{p.text||ctx.site?.title}</strong>}</TextLink>,
 menu:({p,ctx,bp})=>p.menuId?<MenuTree items={(ctx.menus??[]).find(m=>m.id===(p.menuId==='primary'?(ctx.primaryMenu??(ctx.menus??[]).find(m=>m.id==='primary')?.id??'main'):(ctx.layoutKind==='header'&&p.menuId==='main'&&ctx.primaryMenu?ctx.primaryMenu:p.menuId)))?.items??[]} ctx={ctx} mobileDrawer={p.mobileDrawer} bp={bp}/>:<Links items={p.items} ctx={ctx} mobileDrawer={p.mobileDrawer} bp={bp}/>,
 contact:({p})=><p>{p.text}</p>,
 social:({p,ctx,bp})=><Links items={p.items} ctx={ctx} bp={bp}/>,
 account:({p,ctx})=>ctx.login?<a className="m2-button" href={ctx.login}>{ctx.account?.authenticated?ctx.account.name:p.label}</a>:<span>{p.label}</span>,
 copyright:({p,ctx})=><p>{(p.text??'').replaceAll('{year}',String(new Date().getFullYear())).replaceAll('{site_name}',ctx.site?.title??'')}</p>,
 cart:({p,ctx})=><TextLink url="/shop" ctx={ctx}>{p.label}</TextLink>,
 newsletter:({p})=><Unavailable title={p.title}/>,
 spacer:({p})=><div aria-hidden="true" style={{height:p.height}}/>,
 divider:()=> <hr/>,
 counselors:({p,ctx})=><section><h2>{p.title}</h2><div className="m2-cards">{(ctx.counselors??[]).map(u=><article key={u.id}><TextLink url={'/counselors/'+u.id} ctx={ctx}>{u.name}</TextLink><p>{u.specialty}</p></article>)}</div><TextLink url="/counselors" ctx={ctx}>همه مشاوران</TextLink></section>,
 assessments:({p,ctx})=><section><h2>{p.title}</h2><div className="m2-cards">{(ctx.assessments??[]).map(a=><article key={a.id}><h3><TextLink url={'/shop/'+a.id} ctx={ctx}>{a.title}</TextLink></h3><p>{a.description}</p><p>{a.price?.toLocaleString('fa-IR')} {a.currency}</p></article>)}</div>{!ctx.assessments?.length&&<p>آزمونی منتشر نشده است.</p>}</section>,
 booking:({p,ctx})=><TextLink className="m2-button" url="/book" ctx={ctx}>{p.title}</TextLink>
};
function nodeStyle(n,bp,theme){
 const s=styleAt(n,bp),out={},palette=theme?.paletteMap??{};
 for(const [k,to] of Object.entries({background:'backgroundColor',color:'color',radius:'borderRadius',fontSize:'fontSize',fontWeight:'fontWeight',padding:'padding',margin:'margin',gap:'gap',minHeight:'minHeight',maxWidth:'maxWidth'})){let value=s[k];if((k==='background'||k==='color')&&typeof value==='string')value=palette[value.toLowerCase()]??value;if(value!==undefined&&value!==''&&!(k==='fontSize'&&value===0)&&!(k==='maxWidth'&&value===0))out[to]=value;}
 if(s.display)out.display=s.display;
 if(s.direction)out.flexDirection=s.direction;
 if(s.wrap)out.flexWrap=s.wrap;
 if(s.display==='grid'&&n.type!=='row')out.gridTemplateColumns='repeat('+ (bp==='mobile'?1:(s.gridColumns??2))+',minmax(0,1fr))';
 if(s.align)out.alignItems={start:'flex-start',end:'flex-end',center:'center',stretch:'stretch'}[s.align];
 if(s.justify)out.justifyContent={start:'flex-start',end:'flex-end',center:'center',between:'space-between',around:'space-around'}[s.justify];
 if(n.type==='column')out.gridColumn=bp==='mobile'?'span 12':'span '+(n.props.width??12);
 return out;
}
function Node({node:n,ctx,bp,onSelect,selected}){
 if(n.visibility?.[bp]===false)return null;
 const widget=registry.widgets[n.type];if(!widget)return null;
 const p={...Object.fromEntries(Object.entries(widget.fields).map(([k,v])=>[k,v.default])),...n.props};
 const Render=Renderers[n.type];
 return <div data-node={n.id} data-widget={n.type} className={'m2-node m2-'+n.type+(selected===n.id?' m2-selected':'')} style={nodeStyle(n,bp,ctx?.theme)} onClick={onSelect?e=>{e.preventDefault();e.stopPropagation();onSelect(n.id)}:undefined}>
 {Render&&<Render p={p} ctx={ctx} bp={bp}/>}
 {n.children.map(c=><Node key={c.id} node={c} ctx={ctx} bp={bp} onSelect={onSelect} selected={selected}/>)}
 </div>;
}
export function DocumentRenderer({document:doc,context={},width,onSelect,selected}){
 const ref=useRef(null),[measured,setMeasured]=useState(width??1024);
 useLayoutEffect(()=>{if(width!==undefined){setMeasured(width);return;}const el=ref.current;if(!el)return;const ro=new ResizeObserver(([entry])=>setMeasured(entry.contentRect.width));ro.observe(el);return()=>ro.disconnect();},[width]);
 try{validateDocument(doc);}catch{return <p role="alert">سند نامعتبر است.</p>;}
 const bp=bpFor(width??measured,context?.theme);
 return <div ref={ref} dir="rtl" data-breakpoint={bp} data-kind={doc.kind} className="m2-document" style={{...themeStyle(context.theme),...(doc.settings.background?{backgroundColor:doc.settings.background}:{})}}>
 <div className="m2-doc-inner" style={{maxWidth:doc.settings.contentWidth??1180}}>{doc.nodes.map(n=><Node key={n.id} node={n} ctx={context} bp={bp} onSelect={onSelect} selected={selected}/>)}</div></div>;
}
export function LayoutRenderer({document:doc,context,width,onSelect,selected}){
 const ref=useRef(null),[measured,setMeasured]=useState(width??1024);
 useLayoutEffect(()=>{if(width!==undefined){setMeasured(width);return;}if(!ref.current)return;const ro=new ResizeObserver(([entry])=>setMeasured(entry.contentRect.width));ro.observe(ref.current);return()=>ro.disconnect();},[width]);
 if(!doc)return null;
 const bp=bpFor(width??measured,context?.theme);
 const sticky=doc.kind==='header'&&doc.settings.sticky&&(bp!=='mobile'||doc.settings.stickyMobile);
 return <div ref={ref} className={'m2-layout m2-layout-'+doc.kind+(sticky?' m2-sticky':'')} data-sticky={sticky?'yes':'no'}><DocumentRenderer document={doc} context={{...context,layoutKind:doc.kind}} width={width??measured} onSelect={onSelect} selected={selected}/></div>;
}
export function RuntimeDesign({design,page='home',layoutPage=page,context={},width,headerFallback=null,footerFallback=null,pageFallback=null}){
 const docs=design?.documents??[];
 const header=chooseLayout(docs,'header',layoutPage),footer=chooseLayout(docs,'footer',layoutPage),body=docs.find(x=>x.kind==='page'&&x.slug===page)?.document;
 return <>{header?<LayoutRenderer document={header} context={context} width={width}/>:headerFallback}<div className="m2-page">{body?<DocumentRenderer document={body} context={context} width={width}/>:pageFallback}</div>{footer?<LayoutRenderer document={footer} context={context} width={width}/>:footerFallback}</>;
}
