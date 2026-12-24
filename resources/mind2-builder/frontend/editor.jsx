import React,{useEffect,useState,useRef} from 'react';
import {createRoot} from 'react-dom/client';
import {registry,newDocument,newHomeDocument,makeNode,validateDocument,validateValue,isSlug} from '../core/schema.mjs';
import {importWoact} from '../core/import.mjs';
import {findNode,insert,remove,move,patchNode,history,change,undo,redo} from '../core/tree.mjs';
import {LayoutRenderer,DocumentRenderer} from './runtime.jsx';
import './editor.css';
import {DesignOptions} from './design-options.jsx';
import {defaultOptions,widthsFor} from '../core/site-design.mjs';

const kinds={page:'برگه',header:'هدر',footer:'فوتر'};
const csrf=()=>document.querySelector('meta[name=csrf-token]')?.content??'';
async function request(base,path='',method='GET',body){
 const headers={Accept:'application/json','X-CSRF-TOKEN':csrf()};
 if(body!==undefined&&!(body instanceof FormData))headers['Content-Type']='application/json';
 const response=await fetch(base.replace(/\/$/,'')+path,{method,headers,credentials:'same-origin',body:body===undefined?undefined:body instanceof FormData?body:JSON.stringify(body),cache:'no-store'});
 if(!response.ok){let error;try{error=await response.json();}catch{}throw Error(error?.errors?.document?.[0]??error?.message??('خطا '+response.status));}
 return response.status===204?null:response.json();
}
function Fields({defs,values,onChange,media,menus=[]}){
 return <div className="m2-fields">{Object.entries(defs).map(([key,def])=>{
  const labels={menuId:'منوی ذخیره‌شده',binding:'اتصال داده',text:'متن',title:'عنوان',label:'برچسب',level:'سطح عنوان',items:'هر مورد در یک خط (عنوان | مقدار)',url:'پیوند',eyebrow:'پیش‌عنوان',buttonLabel:'متن دکمه',buttonUrl:'پیوند دکمه',mediaId:'تصویر از کتابخانه',alt:'متن جایگزین تصویر',width:'عرض ستون/لوگو',mobileDrawer:'منوی جمع‌شونده موبایل',background:'رنگ زمینه',color:'رنگ متن',fontSize:'اندازه قلم',fontWeight:'وزن قلم',padding:'فاصله داخلی',margin:'فاصله بیرونی',radius:'گردی گوشه',gap:'فاصله عناصر',display:'چیدمان',direction:'جهت',align:'تراز',justify:'توزیع',minHeight:'ارتفاع کمینه',maxWidth:'عرض بیشینه',sticky:'هدر چسبان',stickyMobile:'چسبان در موبایل',priority:'اولویت نمایش',contentWidth:'عرض محتوا'};
  const v=values?.[key]??def.default;
  const set=value=>{if(validateValue(value,def))onChange({...values,[key]:value});};
  return <label key={key}><span>{labels[key]??key}</span>{key==='menuId'?<select value={v} onChange={e=>set(e.target.value)}><option value="">منوی دستی</option>{menus.map(m=><option key={m.id} value={m.id}>{m.title}</option>)}</select>:def.type==='boolean'?<input type="checkbox" checked={v} onChange={e=>set(e.target.checked)}/>:def.type==='enum'?<select value={v} onChange={e=>set(e.target.value)}>{def.values.map(x=><option key={x}>{x}</option>)}</select>:def.type==='media'?<select value={v} onChange={e=>set(e.target.value)}><option value="">بدون تصویر</option>{media.map(m=><option key={m.id} value={m.id}>{m.mime} — {m.id.slice(0,8)}</option>)}</select>:def.type==='integer'?<input type="number" min={def.min} max={def.max} value={v} onChange={e=>set(Number(e.target.value))}/>:def.type==='text'?<textarea rows={key==='items'||key==='text'?3:1} value={v} onChange={e=>set(e.target.value)}/>:def.type==='color'?<div className="m2-color"><input aria-label={labels[key]??key} type="color" value={v||'#ffffff'} onChange={e=>set(e.target.value)}/><button type="button" className="quiet" onClick={()=>set('')}>پیش‌فرض</button></div>:<input key={v} defaultValue={v} onBlur={e=>{if(validateValue(e.target.value,def))set(e.target.value);else{e.target.value=v;e.target.setCustomValidity('پیوند نامعتبر');e.target.reportValidity();e.target.setCustomValidity('');}}} onKeyDown={e=>{if(e.key==='Enter')e.currentTarget.blur();}}/>}</label>
 })}</div>;
}
function Layers({nodes,parent=null,selected,onSelect,onDrop,onDrag}){
 return <ul className="m2-layers">{nodes.map((n,i)=><li key={n.id}>
 <div className="m2-drop-slot" onDragOver={e=>e.preventDefault()} onDrop={e=>{e.preventDefault();onDrop(parent,i,e)}}/>
 <button className={'m2-layer'+(selected===n.id?' active':'')} draggable onDragStart={e=>onDrag(e,n.id)} onDragOver={e=>{if(registry.widgets[n.type].container)e.preventDefault()}} onDrop={e=>{if(registry.widgets[n.type].container){e.preventDefault();e.stopPropagation();onDrop(n.id,null,e);}}} onClick={()=>onSelect(n.id)}>{registry.widgets[n.type].label}<small>{n.id.slice(0,6)}</small></button>
 {n.children.length>0&&<Layers nodes={n.children} parent={n.id} selected={selected} onSelect={onSelect} onDrop={onDrop} onDrag={onDrag}/>}</li>)}
 <li className="m2-drop-slot end" onDragOver={e=>e.preventDefault()} onDrop={e=>{e.preventDefault();onDrop(parent,null,e)}}>رها کردن در این سطح</li></ul>;
}
function Editor({config}){
 const [list,setList]=useState([]),[media,setMedia]=useState([]),[record,setRecord]=useState(null),[h,setH]=useState(null),[title,setTitle]=useState(''),[sel,setSel]=useState(null),[bp,setBp]=useState('desktop'),[tab,setTab]=useState('props'),[status,setStatus]=useState(''),[busy,setBusy]=useState(false),[kind,setKind]=useState('page'),[slug,setSlug]=useState('home'),[newTitle,setNewTitle]=useState('صفحه اصلی'),[showNew,setShowNew]=useState(false),[rev,setRev]=useState('');
 const [options,setOptions]=useState({version:0,options:defaultOptions()}),[optionsOpen,setOptionsOpen]=useState(false);const widths=widthsFor(options.options.theme);
 const importRef=useRef(null),uploadRef=useRef(null);
 const doc=h?.present,node=doc&&findNode(doc.nodes,sel),dirty=record&&(JSON.stringify(doc)!==JSON.stringify(record.draft)||title!==record.title);
 const api=(path,method,body)=>request(config.api,path,method,body);
 const refresh=async()=>{let r=await api('/documents');setList(r.documents);setMedia(r.media);return r;};
 useEffect(()=>{refresh().catch(e=>setStatus(e.message));api('/options').then(setOptions).catch(()=>{});},[]);
 const activate=r=>{setRecord(r);setH(history(r.draft));setTitle(r.title);setSel(null);setRev('');};
 const guard=()=>!dirty||window.confirm('تغییرات ذخیره نشده‌اند. ادامه می‌دهید؟');
 const run=async(fn)=>{if(busy)return;setBusy(true);setStatus('در حال انجام…');try{await fn();setStatus('انجام شد');}catch(e){setStatus(e.message);}finally{setBusy(false);}};
 function apply(next){try{validateDocument(next);setH(old=>change(old,next));setStatus('تغییر ذخیره‌نشده');}catch(e){setStatus(e.message);}}
 function edit(patch){if(!node)return;try{apply(patchNode(doc,node.id,patch));}catch(e){setStatus(e.message);}}
 function add(type,parent=null){try{
  let n=makeNode(type);
  if(type==='row')n=makeNode('row',{},[makeNode('column',{width:6}),makeNode('column',{width:6})]);
  let target=parent;
  if(target===null&&node&&registry.widgets[node.type].container&&node.type!=='row'&&type!=='column'&&type!=='row')target=node.id;
  if(doc.kind!=='page'&&target===null&&type!=='row')throw Error('برای ویجت، ابتدا یک ستون انتخاب کنید');
  apply(insert(doc,n,target));setSel(n.id);
 }catch(e){setStatus(e.message);}}
 const drop=(parent,index,e)=>{e.stopPropagation();try{const id=e.dataTransfer.getData('application/mind2-node'),type=e.dataTransfer.getData('application/mind2-widget');if(id)apply(move(doc,id,parent,index));else if(type){let n=type==='row'?makeNode('row',{},[makeNode('column',{width:6}),makeNode('column',{width:6})]):makeNode(type);apply(insert(doc,n,parent,index));setSel(n.id);}}catch(error){setStatus(error.message);}};
 const save=async()=>{if(!record)return;const r=await api('/documents/'+record.id,'PUT',{version:record.version,title,document:doc});setRecord(r);setTitle(r.title);await refresh();return r;};
 const publish=()=>run(async()=>{const r=dirty?await save():record;const p=await api('/documents/'+r.id+'/publish','POST',{version:r.version});setRecord(p);await refresh();});
 const create=()=>run(async()=>{if(!isSlug(slug))throw Error('شناسه لاتین معتبر وارد کنید');const r=await api('/documents','POST',{kind,slug,title:newTitle,document:kind==='page'&&slug==='home'?newHomeDocument():newDocument(kind)});activate(r);setShowNew(false);await refresh();});
 const upload=async f=>run(async()=>{if(!f)return;const data=new FormData();data.append('file',f);await api('/media','POST',data);await refresh();});
 const ctx={theme:options.options.theme,menus:options.options.menus,site:{title:config.title},base:config.public,login:config.login,media:Object.fromEntries(media.map(m=>[m.id,config.api+'/media/'+m.id]))};
 const updateSettings=(settings)=>apply({...doc,settings});
 const responsive=node?.responsive?.[bp]??{};
 return <div className="m2-editor" dir="rtl">
 <header className="m2-toolbar"><div><a href={config.dashboard} className="quiet">داشبورد</a><strong>برگه‌ساز {config.title}</strong><button onClick={()=>setOptionsOpen(v=>!v)}>منو و طراحی سراسری</button></div><div className="m2-devices">{Object.keys(widths).map(x=><button key={x} aria-pressed={bp===x} className={bp===x?'active':'quiet'} onClick={()=>setBp(x)}>{({desktop:'دسکتاپ',tablet:'تبلت',mobile:'موبایل'})[x]}</button>)}</div><div><button className="quiet" disabled={!h?.past.length} onClick={()=>setH(undo)}>واگرد</button><button className="quiet" disabled={!h?.future.length} onClick={()=>setH(redo)}>انجام مجدد</button><button disabled={!record||busy||!dirty} onClick={()=>run(save)}>ذخیره</button><button className="publish" disabled={!record||busy} onClick={publish}>انتشار</button></div></header>
 <div className="m2-status" role="status">{status|| (record?dirty?'تغییرات ذخیره نشده':'نسخه '+record.version:'یک برگه یا قالب ایجاد کنید')}</div>
 <div className="m2-workspace">
 <aside className="m2-sidebar">{optionsOpen&&<DesignOptions key={options.version} record={options} documents={list} onSave={async body=>setOptions(await api('/options','PUT',body))}/>}<div className="m2-section-title"><h2>اسناد</h2><button onClick={()=>{if(guard())setShowNew(v=>!v)}}>+</button></div>
 {showNew&&<div className="m2-create"><label>نوع<select value={kind} onChange={e=>setKind(e.target.value)}>{Object.entries(kinds).map(([k,v])=><option value={k} key={k}>{v}</option>)}</select></label><label>شناسه<input value={slug} onChange={e=>setSlug(e.target.value)}/></label><label>عنوان<input value={newTitle} onChange={e=>setNewTitle(e.target.value)}/></label><button onClick={create} disabled={busy}>ایجاد سند</button></div>}
 <div className="m2-doc-list">{list.map(d=><button key={d.id} onClick={()=>{if(guard())run(async()=>activate(await api('/documents/'+d.id)));}} className={record?.id===d.id?'active':'quiet'}>{kinds[d.kind]} · {d.title}<small>{d.published_revision_id?'منتشر شده':'پیش‌نویس'}</small></button>)}</div>
 {doc&&<><div className="m2-section-title"><h2>عناصر</h2><button className="quiet" onClick={()=>importRef.current.click()}>ورود JSON</button><input hidden type="file" accept=".json,application/json" ref={importRef} onChange={async e=>{const f=e.target.files[0];if(!f)return;try{if(f.size>500000)throw Error('فایل بیش از حد بزرگ است');let v=JSON.parse(await f.text());let imported=v.product==='mind2-document'?v:importWoact(v).find(x=>x.document.kind===doc.kind)?.document;if(!imported||imported.kind!==doc.kind)throw Error('نوع سند هم‌خوان نیست');apply(validateDocument(imported));setSel(null);}catch(error){setStatus(error.message);}e.target.value='';}}/></div>
 <div className="m2-palette">{Object.entries(registry.widgets).map(([type,w])=><button key={type} draggable onDragStart={e=>e.dataTransfer.setData('application/mind2-widget',type)} onClick={()=>add(type)}>{w.label}</button>)}</div>
 <h2>لایه‌ها</h2><Layers nodes={doc.nodes} selected={sel} onSelect={setSel} onDrop={drop} onDrag={(e,id)=>e.dataTransfer.setData('application/mind2-node',id)}/>
 <button className="danger quiet" disabled={!node} onClick={()=>{try{apply(remove(doc,sel));setSel(null)}catch(e){setStatus(e.message)}}}>حذف عنصر</button></>}
 </aside>
 <section className="m2-canvas"><div className="m2-canvas-label">{record?kinds[record.kind]+' · '+title:'پیش‌نمایش'} <span>{widths[bp]}px</span></div>{doc?<div className="m2-preview-scroll"><div className="m2-preview" style={{width:widths[bp]}} onDragOver={e=>e.preventDefault()} onDrop={e=>drop(null,null,e)}>
 {doc.kind==='page'?<DocumentRenderer document={doc} width={widths[bp]} context={ctx} selected={sel} onSelect={setSel}/>:<LayoutRenderer document={doc} width={widths[bp]} context={ctx} selected={sel} onSelect={setSel}/>}
 </div></div>:<div className="m2-empty"><h2>طراحی سایت مرکز</h2><p>یک سند جدید ایجاد یا یک سند موجود را انتخاب کنید.</p><button onClick={()=>setShowNew(true)}>ایجاد سند</button></div>}</section>
 <aside className="m2-inspector">{doc&&<><div className="m2-section-title"><h2>{node?registry.widgets[node.type].label:'تنظیمات سند'}</h2>{node&&<button className="quiet" onClick={()=>setSel(null)}>تنظیمات سند</button>}</div>
 <div className="m2-inspector-tabs"><button className={tab==='props'?'active':'quiet'} onClick={()=>setTab('props')}>محتوا</button><button className={tab==='style'?'active':'quiet'} onClick={()=>setTab('style')}>ظاهر</button><button className={tab==='visibility'?'active':'quiet'} onClick={()=>setTab('visibility')}>نمایش</button></div>
 {node?tab==='props'?<Fields defs={registry.widgets[node.type].fields} values={node.props} media={media} menus={options.options.menus} onChange={props=>edit({props})}/>:tab==='style'?<><Fields defs={registry.styles} values={bp==='desktop'?node.style:responsive} media={media} onChange={style=>edit(bp==='desktop'?{style}:{responsive:{...node.responsive,[bp]:style}})}/>{bp!=='desktop'&&<button className="quiet" onClick={()=>edit({responsive:{...node.responsive,[bp]:{}}})}>حذف تنظیمات این دستگاه</button>}</>:<div className="m2-fields">{Object.keys(widths).map(k=><label key={k}>{k}<input type="checkbox" checked={node.visibility?.[k]!==false} onChange={e=>edit({visibility:{...node.visibility,[k]:e.target.checked}})}/></label>)}</div>:<>
 <label>عنوان سند<input value={title} onChange={e=>setTitle(e.target.value)}/></label><Fields defs={registry.settings} values={doc.settings} media={media} onChange={updateSettings}/>
 {doc.kind!=='page'&&<div className="m2-conditions"><h3>شرایط نمایش</h3>{doc.conditions.map((c,i)=><div key={i}><select value={c.scope} onChange={e=>apply({...doc,conditions:doc.conditions.map((v,j)=>i===j?{...v,scope:e.target.value,value:e.target.value==='page'?'home':''}:v)})}><option value="entire_site">کل سایت</option><option value="page">برگه</option></select>{c.scope==='page'&&<select value={c.value} onChange={e=>apply({...doc,conditions:doc.conditions.map((v,j)=>i===j?{...v,value:e.target.value}:v)})}>{[...new Set(['home','about',...list.filter(d=>d.kind==='page').map(d=>d.slug),c.value])].map(p=><option key={p}>{p}</option>)}</select>}<label>استثنا<input type="checkbox" checked={c.exclude} onChange={e=>apply({...doc,conditions:doc.conditions.map((v,j)=>i===j?{...v,exclude:e.target.checked}:v)})}/></label><button className="quiet danger" onClick={()=>apply({...doc,conditions:doc.conditions.filter((_,j)=>j!==i)})}>حذف</button></div>)}<button className="quiet" onClick={()=>apply({...doc,conditions:[...doc.conditions,{scope:'entire_site',value:'',exclude:false}]})}>افزودن شرط</button></div>}
 </>}
 <h3>رسانه</h3><button className="quiet" onClick={()=>uploadRef.current.click()}>بارگذاری تصویر</button><input ref={uploadRef} hidden type="file" accept="image/png,image/jpeg,image/webp,image/gif" onChange={e=>{upload(e.target.files[0]);e.target.value='';}}/>
 <h3>کتابخانه قالب‌ها</h3><button onClick={()=>{const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([JSON.stringify(doc,null,2)],{type:'application/json'}));a.download=record.slug+'.json';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),1000);}}>خروجی JSON نسخه‌دار</button><button onClick={()=>{const copySlug=prompt('شناسه نسخه کپی');if(copySlug&&isSlug(copySlug))run(async()=>{const r=await api('/documents','POST',{kind:doc.kind,slug:copySlug,title:title+' (کپی)',document:doc});activate(r);await refresh();});}}>تکثیر قالب</button><h3>تاریخچه</h3><select value={rev} onChange={e=>setRev(e.target.value)}><option value="">انتخاب نسخه</option>{record.revisions.map(r=><option value={r.id} key={r.id}>نسخه {r.version} · {r.title}</option>)}</select><button disabled={!rev||busy} className="quiet" onClick={()=>{if(guard())run(async()=>{activate(await api('/documents/'+record.id+'/restore','POST',{version:record.version,revision:Number(rev)}));await refresh();});}}>بازگردانی به پیش‌نویس</button>
 <button className="danger quiet" onClick={()=>{if(window.confirm('این سند بایگانی و از سایت حذف شود؟'))run(async()=>{await api('/documents/'+record.id,'DELETE',{version:record.version});setRecord(null);setH(null);await refresh();});}}>بایگانی سند</button>
 <a className="m2-public-link" href={config.public} target="_blank" rel="noopener">مشاهده سایت عمومی</a>
 </>}</aside></div></div>;
}
const root=document.getElementById('mind2-editor');if(root)createRoot(root).render(<Editor config={{...root.dataset}}/>);
