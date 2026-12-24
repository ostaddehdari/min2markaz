import React,{useState} from 'react';
import {defaultOptions,menuTree} from '../core/site-design.mjs';
import {isSlug} from '../core/schema.mjs';
const uid=()=>crypto.randomUUID();
export function DesignOptions({record,onSave,documents=[]}){
 const [options,setOptions]=useState(()=>structuredClone(record.options??defaultOptions())),[selected,setSelected]=useState(''),[name,setName]=useState(''),[error,setError]=useState('');
 const menu=options.menus.find(m=>m.id===selected),setMenus=menus=>setOptions(o=>({...o,menus})),updateMenu=patch=>setMenus(options.menus.map(m=>m.id===selected?{...m,...patch}:m)),change=(id,patch)=>updateMenu({items:menu.items.map(i=>i.id===id?{...i,...patch}:i)});
 const add=()=>{const id=name.trim();if(!isSlug(id)||options.menus.some(m=>m.id===id)){setError('شناسه لاتین یکتا وارد کنید');return;}setMenus([...options.menus,{id,title:id,items:[]}]);setSelected(id);setName('');setError('');};
 const delItem=id=>updateMenu({items:menu.items.filter(i=>i.id!==id).map(i=>i.parent===id?{...i,parent:null}:i)});
 const move=(i,n)=>{const items=[...menu.items];if(n<0||n>=items.length)return;[items[i],items[n]]=[items[n],items[i]];updateMenu({items});};
 const t=options.theme,setTheme=(key,value)=>setOptions(o=>({...o,theme:{...o.theme,[key]:value}}));
 return <div className="m2-design-options"><h3>تنظیمات سراسری سایت</h3>
 <div className="m2-fields">{[['primary','رنگ اصلی'],['background','پس‌زمینه'],['text','رنگ متن']].map(([k,label])=><label key={k}>{label}<input type="color" value={t[k]} onChange={e=>setTheme(k,e.target.value)}/></label>)}
 <label>قلم<select value={t.font} onChange={e=>setTheme('font',e.target.value)}>{['Tahoma','Arial','system-ui'].map(f=><option key={f}>{f}</option>)}</select></label>
 { [['fontSize','اندازه متن'],['mobile','حد موبایل'],['tablet','حد تبلت']].map(([k,label])=><label key={k}>{label}<input type="number" value={t[k]} onChange={e=>setTheme(k,Number(e.target.value))}/></label>)}</div>
 <h3>منوساز مستقل</h3><label>شناسه منوی جدید<input value={name} onChange={e=>setName(e.target.value)}/></label><button onClick={add}>افزودن منو</button>
 <label>منوی منتخب<select value={selected} onChange={e=>setSelected(e.target.value)}><option value="">انتخاب کنید</option>{options.menus.map(m=><option key={m.id} value={m.id}>{m.title}</option>)}</select></label>
 {menu&&<><label>عنوان منو<input value={menu.title} onChange={e=>updateMenu({title:e.target.value})}/></label>
 {menu.items.map((i,index)=><fieldset key={i.id}><legend>{index+1}</legend><label>عنوان<input value={i.label} onChange={e=>change(i.id,{label:e.target.value})}/></label><label>پیوند<input list="m2-known-pages" value={i.url} onChange={e=>change(i.id,{url:e.target.value})}/></label><label>والد<select value={i.parent??''} onChange={e=>change(i.id,{parent:e.target.value||null})}><option value="">سطح اول</option>{menu.items.filter(x=>x.id!==i.id).map(x=><option key={x.id} value={x.id}>{x.label}</option>)}</select></label><div><button onClick={()=>move(index,index-1)}>↑</button><button onClick={()=>move(index,index+1)}>↓</button><button className="danger" onClick={()=>delItem(i.id)}>حذف</button></div></fieldset>)}
 <datalist id="m2-known-pages">{['/','/about','/services','/counselors','/book',...documents.filter(d=>d.kind==='page'&&d.published_revision_id).map(d=>'/p/'+d.slug)].map(p=><option value={p} key={p}/>)}</datalist>
 <button onClick={()=>updateMenu({items:[...menu.items,{id:uid(),parent:null,label:'پیوند جدید',url:'/'}]})}>افزودن آیتم</button> <button className="danger" onClick={()=>{if(confirm('منو حذف شود؟')){setMenus(options.menus.filter(m=>m.id!==selected));setSelected('');}}}>حذف منو</button></>}
 {error&&<p role="alert">{error}</p>}<button className="publish" onClick={async()=>{try{options.menus.forEach(m=>menuTree(m.items));await onSave({version:record.version,options});setError('ذخیره شد');}catch(e){setError(e.message)}}}>ذخیره تنظیمات و منوها</button></div>;
}
