import {registry,defaults,safeUrl,newId,validateValue} from './schema.mjs';
export const repeaterDef=type=>registry.widgets[type]?.fields.itemsData;
export function newItem(type){return {id:newId(),...defaults(repeaterDef(type).fields)};}
const pairs=s=>String(s??'').split('\n').filter(x=>x.trim()).slice(0,100).map(line=>{let i=line.indexOf('|');return i<0?[line,'']:[line.slice(0,i),line.slice(i+1)]});
const networkFor=label=>{const s=label.toLowerCase();return [['instagram',/instagram|اینستاگرام/],['telegram',/telegram|تلگرام/],['eitaa',/eitaa|ایتا/],['whatsapp',/whatsapp|واتس/],['linkedin',/linkedin|لینکدین/],['youtube',/youtube|یوتیوب/],['facebook',/facebook|فیسبوک/],['x',/twitter|توییتر/]].find(([,re])=>re.test(s))?.[0]??'custom'};
export function readItems(type,props={}){
 const def=repeaterDef(type);if(!def)return [];
 if(Array.isArray(props.itemsData))return props.itemsData.map(item=>({...defaults(def.fields),...item}));
 const p={...defaults(registry.widgets[type].fields),...props};
 const safe=v=>safeUrl(v)?v:'';
 let entries=pairs(p.items).slice(0,def.max),rows;
 if(type==='gallery')rows=[p.mediaId,p.mediaId2,p.mediaId3].filter(Boolean).map((mediaId,i)=>({title:'تصویر '+(i+1),mediaId}));
 else if(type==='slider'){
  if(!entries.length)entries=[[p.title,p.text]];
  rows=entries.map(([title,text],i)=>({title:title||p.title,text:text||p.text,mediaId:[p.mediaId,p.mediaId2,p.mediaId3][i%3]||p.mediaId,buttonLabel:p.buttonLabel,buttonUrl:safe(p.buttonUrl),imagePosition:'inherit'}));
 }else if(type==='testimonials')rows=entries.map(([text,title])=>({title,text}));
 else if(type==='social')rows=entries.map(([title,url])=>({title,url:safe(url),network:networkFor(title)}));
 else if(['menu','icon_list'].includes(type))rows=entries.map(([title,url])=>({title,url:safe(url)}));
 else if(type==='chart')rows=entries.map(([title,value])=>({title,value:Math.min(1000000,Math.max(0,Math.round(Number(value)||0)))}));
 else rows=entries.map(([title,text])=>({title,text}));
 return rows.map((row,i)=>({id:'legacy-'+type+'-'+i,...defaults(def.fields),...Object.fromEntries(Object.entries(row).filter(([k,v])=>def.fields[k]&&validateValue(v,def.fields[k])))}));
}
export function moveItem(items,from,to){if(to<0||to>=items.length||from<0||from>=items.length)return items;const copy=[...items];copy.splice(to,0,copy.splice(from,1)[0]);return copy}
