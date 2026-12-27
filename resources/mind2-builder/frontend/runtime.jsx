import React,{useState,useLayoutEffect,useRef} from 'react';
import {registry,validateDocument,styleAt,bpFor,safeUrl,chooseLayout} from '../core/schema.mjs';
import './runtime.css';
import {readItems} from '../core/repeaters.mjs';
import {Shape,Drawer,ProWidget} from './pro-widgets.jsx';
import {menuTree,resolveBinding,themeStyle} from '../core/site-design.mjs';

const pairLines=s=>String(s??'').split('\n').filter(x=>x.trim()).slice(0,100).map(line=>{const i=line.indexOf('|');return i<0?[line,'']:[line.slice(0,i),line.slice(i+1)];});
export function hrefFor(value,base=''){
 if(!safeUrl(value))return undefined;
 if(value.startsWith('/'))return (base.replace(/\/$/,'')||'')+value;
 return value;
}
const TextLink=({url,ctx,children,className})=>{const href=hrefFor(url,ctx.base);return href?<a className={className} href={href}>{children}</a>:<span>{children}</span>;};
function Links({items,ctx,mobileDrawer=false,bp,p={}}){
 const mobile=mobileDrawer&&p.drawerAt!=='never'&&(bp==='mobile'||(bp==='tablet'&&p.drawerAt!=='mobile'));
 const content=<nav aria-label="منو" className={'m2-links '+(mobile?'vertical':p.orientation||'horizontal')} style={{gap:p.itemGap??12,'--m2-menu-pad':(p.itemPadding??6)+'px'}}>{(Array.isArray(items)?items:pairLines(items).map(([title,url],i)=>({id:i,title,url}))).map(item=><TextLink key={item.id} url={item.url} ctx={ctx}>{item.title}</TextLink>)}</nav>;
 return <Drawer mobile={mobile} side={p.drawerSide}>{content}</Drawer>;
}
function MenuTree({items,ctx,bp,mobileDrawer,p={}}){
 let tree;try{tree=menuTree(items)}catch{return null;}
 const mobile=mobileDrawer&&p.drawerAt!=='never'&&(bp==='mobile'||(bp==='tablet'&&p.drawerAt!=='mobile'));
 const render=nodes=><ul className="m2-menu-tree">{nodes.map(n=><li key={n.id}>{n.children.length?<details><summary>{n.label}</summary><div className="m2-submenu"><TextLink url={n.url} ctx={ctx}>مشاهده {n.label}</TextLink>{render(n.children)}</div></details>:<TextLink url={n.url} ctx={ctx}>{n.label}</TextLink>}</li>)}</ul>;
 const nav=<nav aria-label="منوی اصلی" className={'m2-pro-menu '+(mobile?'vertical':p.orientation||'horizontal')+' '+(p.indicator||'underline')} style={{'--m2-menu-gap':(p.itemGap??12)+'px','--m2-menu-pad':(p.itemPadding??6)+'px'}}>{render(tree)}</nav>;
 return <Drawer mobile={mobile} side={p.drawerSide}>{nav}</Drawer>;
}
function Image({mediaId,alt='',ctx,width}){const src=mediaId&&ctx.media?.[mediaId];return src?<img className="m2-image" src={src} alt={alt} style={width?{width}:undefined}/>:null;}
const Unavailable=({title})=><div className="m2-unavailable">{title} — هنوز داده‌ای منتشر نشده است.</div>;
const Renderers={
 heading:({p})=>React.createElement(['h1','h2','h3','h4'].includes(p.level)?p.level:'h2',null,p.text),
 text:({p,ctx})=><p className="m2-text">{resolveBinding(p.binding,ctx,p.text)}</p>,
 site_intro:({p,ctx})=><article><h2>{p.title}</h2><h3>{ctx.site?.title}</h3><p>{ctx.site?.description}</p></article>,
 hero:({p,ctx})=><div className="m2-hero"><div>{p.eyebrow&&<small>{p.eyebrow}</small>}<h1>{p.title}</h1><p>{p.text}</p>{p.buttonLabel&&<TextLink className="m2-button" url={p.buttonUrl} ctx={ctx}>{p.buttonLabel}</TextLink>}</div><Image mediaId={p.mediaId} alt="" ctx={ctx}/></div>,
 services:({p,ctx})=><div id="services" className="m2-cards">{readItems('services',p).length?readItems('services',p).slice(0,p.count??12).map(item=><article key={item.id}><Image mediaId={item.mediaId} alt={item.title} ctx={ctx}/><h3><TextLink url={item.url} ctx={ctx}>{item.title}</TextLink></h3><p>{item.text}</p></article>):(ctx.categories??[]).slice(0,p.count??12).map(c=><article key={c.id}><h3>{c.name}</h3><ul>{(c.topics??[]).map(t=><li key={t.id}><TextLink url={'/services/'+t.id} ctx={ctx}>{t.name}</TextLink></li>)}</ul></article>)}</div>,
 product_grid:({p,ctx})=><section className="m2-cards">{(ctx.assessments??[]).slice(0,p.count??12).map(a=><article key={a.id}><TextLink url={'/shop/'+a.id} ctx={ctx}>{a.title}</TextLink><p>{a.price?.toLocaleString('fa-IR')} {a.currency}</p></article>)}</section>,
 faq:({p})=><div>{readItems('faq',p).map(item=><details key={item.id} className="m2-faq"><summary>{item.title}</summary><p>{item.text}</p></details>)}</div>,
 contact_cta:({p,ctx})=><div id="contact"><h2>{p.title}</h2><p>{p.text}</p><TextLink className="m2-button" url={p.buttonUrl} ctx={ctx}>{p.buttonLabel}</TextLink></div>,
 button:({p,ctx})=><TextLink className="m2-button" url={p.url} ctx={ctx}>{p.text}</TextLink>,
 image:({p,ctx})=><Image mediaId={p.mediaId} alt={p.alt} ctx={ctx}/>,
 logo:({p,ctx})=>{const id=p.mediaId||ctx.siteOptions?.logoMediaId;return <TextLink url="/" ctx={ctx}><Image mediaId={id} alt={ctx.siteOptions?.name||p.text||ctx.site?.title} width={p.width} ctx={ctx}/>{!ctx.media?.[id]&&<strong>{ctx.siteOptions?.name||p.text||ctx.site?.title}</strong>}</TextLink>},
 menu:({p,ctx,bp})=>p.menuId?<MenuTree items={(ctx.menus??[]).find(m=>m.id===(p.menuId==='primary'?(ctx.primaryMenu??(ctx.menus??[]).find(m=>m.id==='primary')?.id??'main'):(ctx.layoutKind==='header'&&p.menuId==='main'&&ctx.primaryMenu?ctx.primaryMenu:p.menuId)))?.items??[]} ctx={ctx} mobileDrawer={p.mobileDrawer} bp={bp} p={p}/>:<Links items={readItems('menu',p)} ctx={ctx} mobileDrawer={p.mobileDrawer} bp={bp} p={p}/>,
 contact:({p})=><p>{p.text}</p>,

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
function nodeStyle(n,bp,ctx){
 const s=styleAt(n,bp),out={};
 for(const [k,to] of Object.entries({background:'backgroundColor',color:'color',radius:'borderRadius',fontSize:'fontSize',fontWeight:'fontWeight',padding:'padding',margin:'margin',gap:'gap',minHeight:'minHeight',maxWidth:'maxWidth'}))if(s[k]!==undefined&&s[k]!==''&&!(k==='fontSize'&&s[k]===0)&&!(k==='maxWidth'&&s[k]===0))out[to]=s[k];
 if(s.display)out.display=s.display;
 if(s.direction)out.flexDirection=s.direction;
 if(s.wrap)out.flexWrap=s.wrap;
 if(s.display==='grid'&&n.type!=='row')out.gridTemplateColumns='repeat('+ (bp==='mobile'?1:(s.gridColumns??2))+',minmax(0,1fr))';
 if(s.align)out.alignItems={start:'flex-start',end:'flex-end',center:'center',stretch:'stretch'}[s.align];
 if(s.justify)out.justifyContent={start:'flex-start',end:'flex-end',center:'center',between:'space-between',around:'space-around'}[s.justify];
 if(n.type==='column'){const span=s.columnSpan??(bp==='mobile'&&ctx.layoutKind!=='header'?12:(n.props.width??12));out.gridColumn='span '+span;out.flexBasis='calc('+span/12*100+'% - 12px)';out.flexGrow=1;}
 if(n.type==='row'&&s.display==='flex'){out.display='flex';out.flexDirection=s.direction??'row';out.flexWrap=s.wrap??'wrap';}
 for(const k of ['paddingTop','paddingRight','paddingBottom','paddingLeft','marginTop','marginRight','marginBottom','marginLeft','borderWidth','borderColor','borderStyle','letterSpacing','fontStyle','textAlign','textTransform','zIndex','position','top','overflow'])if(s[k]!==undefined)out[k]=s[k];
 if(s.widthPercent!==undefined)out.width=s.widthPercent+'%';
 if(s.fontFamily&&s.fontFamily!=='inherit')out.fontFamily=s.fontFamily==='site'?'var(--m2-site-font,Tahoma,sans-serif)':s.fontFamily;
 if(s.fontSize!==undefined&&s.fontSize>0){out.fontSize=s.fontSizeUnit==='rem'||s.fontSizeUnit==='em'?String(s.fontSize/10)+s.fontSizeUnit:s.fontSizeUnit==='vw'?String(s.fontSize/10)+'vw':s.fontSize+'px';out['--m2-explicit-font-size']=out.fontSize;}
 if(s.lineHeight!==undefined){out.lineHeight=s.lineHeightUnit==='px'?s.lineHeight+'px':s.lineHeight/100;out['--m2-line-height']=out.lineHeight;}
 if(s.wordSpacing!==undefined)out.wordSpacing=s.wordSpacing;
 if(s.textDecoration!==undefined)out.textDecoration=s.textDecoration;
 if(s.textStrokeWidth!==undefined){out.WebkitTextStrokeWidth=s.textStrokeWidth+'px';out.WebkitTextStrokeColor=s.textStrokeColor||'currentColor';}
 if(s.textShadow&&s.textShadow!=='none')out.textShadow={soft:'0 1px 3px #0003',medium:'1px 2px 5px #0006',strong:'2px 3px 8px #0009'}[s.textShadow];
 for(const [key,name] of [['hoverColor','--m2-hover-color'],['hoverBackground','--m2-hover-bg'],['hoverBorderColor','--m2-hover-border']])if(s[key])out[name]=s[key];
 if(s.opacity!==undefined)out.opacity=s.opacity/100;
 if(s.shadow&&s.shadow!=='none')out.boxShadow={soft:'0 4px 18px #173b3220',medium:'0 8px 32px #173b3233',strong:'0 14px 45px #173b3255'}[s.shadow];
 if(s.backgroundType==='gradient')out.backgroundImage='linear-gradient('+(s.gradientAngle??135)+'deg,'+(s.background||'#edf7f4')+','+(s.backgroundColor2||'#d8ede8')+')';
 if(s.backgroundType==='image'&&ctx.media?.[s.backgroundMediaId]){out.backgroundImage='url("'+ctx.media[s.backgroundMediaId]+'")';out.backgroundPosition=s.backgroundPosition??'center';out.backgroundSize=s.backgroundSize??'cover';}
 if(s.motion&&s.motion!=='none'){out['--m2-motion-duration']=(s.motionDuration??700)+'ms';out['--m2-motion-delay']=(s.motionDelay??0)+'ms';}
 if(s.shapeTop&&s.shapeTop!=='none'||s.shapeBottom&&s.shapeBottom!=='none')out.position='relative';
 return out;
}
function Node({node:n,ctx,bp,onSelect,selected,onInsert,onDropNode}){
 if(n.visibility?.[bp]===false)return null;
 const widget=registry.widgets[n.type];if(!widget)return null;
 const p={...Object.fromEntries(Object.entries(widget.fields).map(([k,v])=>[k,v.default])),...n.props};
 const Render=Renderers[n.type],s=styleAt(n,bp);const nodeCtx={...ctx,nodeId:n.id};
 return <div data-node={n.id} data-widget={n.type} className={'m2-node m2-'+n.type+(selected===n.id?' m2-selected':'')} style={nodeStyle(n,bp,ctx)} id={s.anchor&&/^[a-zA-Z][a-zA-Z0-9_-]{0,80}$/.test(s.anchor)?s.anchor:undefined} data-motion={onSelect?'none':s.motion} data-hover={s.hoverEffect} data-hover-color={s.hoverColor?'true':undefined} data-hover-background={s.hoverBackground?'true':undefined} data-hover-border={s.hoverBorderColor?'true':undefined} onClick={onSelect?e=>{e.preventDefault();e.stopPropagation();onSelect(n.id)}:undefined}>
 {s.shapeTop&&<Shape type={s.shapeTop} color={s.shapeColor} height={s.shapeHeight} top/>}{Render?<Render p={p} ctx={nodeCtx} bp={bp}/>:!widget.container&&<ProWidget type={n.type} p={p} ctx={nodeCtx} bp={bp} hrefFor={hrefFor} editing={!!onSelect}/>}
 {n.children.map(c=><Node key={c.id} node={c} ctx={ctx} bp={bp} onSelect={onSelect} selected={selected} onInsert={onInsert} onDropNode={onDropNode}/>)}{onInsert&&widget.container&&n.type!=='row'&&!n.children.length&&<button type="button" className="studio-empty-container" aria-label="افزودن عنصر به این بخش" onClick={e=>{e.preventDefault();e.stopPropagation();onInsert(n.id)}} onDragOver={e=>e.preventDefault()} onDrop={e=>onDropNode?.(n.id,null,e)}>＋</button>}{s.shapeBottom&&<Shape type={s.shapeBottom} color={s.shapeColor} height={s.shapeHeight}/>}
 </div>;
}
export function DocumentRenderer({document:doc,context={},width,onSelect,selected,onInsert,onDropNode}){
 const ref=useRef(null),[measured,setMeasured]=useState(width??1024);
 useLayoutEffect(()=>{if(width!==undefined){setMeasured(width);return;}const el=ref.current;if(!el)return;const ro=new ResizeObserver(([entry])=>setMeasured(entry.contentRect.width));ro.observe(el);return()=>ro.disconnect();},[width]);
 try{validateDocument(doc);}catch{return <p role="alert">سند نامعتبر است.</p>;}
 const bp=bpFor(width??measured,context?.theme);
 return <div ref={ref} dir="rtl" data-breakpoint={bp} data-kind={doc.kind} className="m2-document" style={{...themeStyle(context.theme),...(doc.settings.background?{backgroundColor:doc.settings.background}:{})}}>
 <div className="m2-doc-inner" style={{maxWidth:doc.settings.layoutFullWidth?'none':doc.settings.contentWidth??1180}}>{doc.nodes.map(n=><Node key={n.id} node={n} ctx={context} bp={bp} onSelect={onSelect} selected={selected} onInsert={onInsert} onDropNode={onDropNode}/>)}</div></div>;
}
export function LayoutRenderer({document:doc,context,width,onSelect,selected,onInsert,onDropNode}){
 const ref=useRef(null),[measured,setMeasured]=useState(width??1024);
 useLayoutEffect(()=>{if(width!==undefined){setMeasured(width);return;}if(!ref.current)return;const ro=new ResizeObserver(([entry])=>setMeasured(entry.contentRect.width));ro.observe(ref.current);return()=>ro.disconnect();},[width]);
 if(!doc)return null;
 const bp=bpFor(width??measured,context?.theme);
 const sticky=doc.kind==='header'&&doc.settings.sticky&&(bp==='desktop'||(bp==='tablet'&&(doc.settings.stickyTablet??true))||(bp==='mobile'&&doc.settings.stickyMobile));
 return <div ref={ref} className={'m2-layout'+(sticky?' m2-sticky':'')} data-sticky={sticky?'yes':'no'} style={sticky?{top:doc.settings.stickyOffset??0}:undefined}><DocumentRenderer document={doc} context={{...context,layoutKind:doc.kind}} width={width??measured} onSelect={onSelect} selected={selected} onInsert={onInsert} onDropNode={onDropNode}/></div>;
}
export function RuntimeDesign({design,page='home',layoutPage=page,context={},width,headerFallback=null,footerFallback=null,pageFallback=null}){
 const docs=design?.documents??[];
 const header=chooseLayout(docs,'header',layoutPage),footer=chooseLayout(docs,'footer',layoutPage),body=docs.find(x=>x.kind==='page'&&x.slug===page)?.document;
 return <>{header?<LayoutRenderer document={header} context={context} width={width}/>:headerFallback}<div className="m2-page">{body?<DocumentRenderer document={body} context={context} width={width}/>:pageFallback}</div>{footer?<LayoutRenderer document={footer} context={context} width={width}/>:footerFallback}</>;
}
