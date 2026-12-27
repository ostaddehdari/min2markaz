import registry from './registry.json' with {type:'json'};
export {registry};
export const kinds=['page','header','footer'];
export const breakpoints=['desktop','tablet','mobile'];
const own=(o,k)=>Object.prototype.hasOwnProperty.call(o,k);
const map=x=>x!==null&&typeof x==='object'&&(!Array.isArray(x)||x.length===0);
const ok=(v,m)=>{if(!v)throw new Error(m);};
const keys=(obj,allowed)=>{ok(map(obj),'Expected object');for(const k of Object.keys(obj))ok(allowed.includes(k),'Unknown field '+k);};
export const isSlug=v=>typeof v==='string'&&/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(v)&&v.length<=80;
export const safeUrl=v=>typeof v==='string'&&v.length<=1000&&!/[\\\x00-\x20\x7f]/.test(v)&&(/^(?:#[A-Za-z0-9_-]+|\/(?!\/)[A-Za-z0-9/_-]*(?:#[A-Za-z0-9_-]+)?)$/.test(v)||/^https?:\/\/[A-Za-z0-9][^\s]*$/i.test(v));
export function validateValue(v,def){
 if(def.type==='repeater'){
  if(!Array.isArray(v)||v.length>def.max)return false;
  const ids=new Set();
  return v.every(item=>item&&typeof item==='object'&&!Array.isArray(item)&&typeof item.id==='string'&&/^[A-Za-z0-9_-]{1,128}$/.test(item.id)&&!ids.has(item.id)&&!!ids.add(item.id)&&Object.keys(item).every(k=>k==='id'||own(def.fields,k)&&validateValue(item[k],def.fields[k])));
 }
 if(def.type==='text')return typeof v==='string'&&v.length<=10000;
 if(def.type==='url')return v===''||safeUrl(v);
 if(def.type==='media')return v===''||typeof v==='string'&&/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/.test(v);
 if(def.type==='color')return v===''||typeof v==='string'&&/^#[0-9A-Fa-f]{6}$/.test(v);
 if(def.type==='integer')return Number.isInteger(v)&&v>=def.min&&v<=def.max;
 if(def.type==='boolean')return typeof v==='boolean';
 if(def.type==='enum')return def.values.includes(v);
 return false;
}
const fields=(obj,defs)=>{keys(obj,Object.keys(defs));for(const [k,v] of Object.entries(obj))ok(validateValue(v,defs[k]),'Invalid '+k);};
export function validateDocument(doc){
 ok(new TextEncoder().encode(JSON.stringify(doc)).length<=500000,'Document too large');
 keys(doc,['product','schemaVersion','kind','settings','conditions','nodes']);
 ok(doc.product==='mind2-document'&&doc.schemaVersion===registry.version&&kinds.includes(doc.kind),'Unsupported schema');
 const settings=doc.settings;fields(settings,registry.settings);
 ok(Array.isArray(doc.conditions)&&doc.conditions.length<=32,'Invalid conditions');
 for(const c of doc.conditions){keys(c,['scope','value','exclude']);ok(typeof c.exclude==='boolean'&&((c.scope==='entire_site'&&c.value==='')||(c.scope==='page'&&isSlug(c.value))),'Invalid condition');}
 const ids=new Set();let total=0;
 function visit(list,parent,depth){ok(Array.isArray(list)&&depth<=12,'Invalid document tree');
   for(const n of list){
     keys(n,['id','type','props','style','responsive','visibility','children']);
     ok(typeof n.id==='string'&&/^[A-Za-z0-9_-]{1,128}$/.test(n.id)&&!ids.has(n.id)&&++total<=500,'Duplicate or invalid node');ids.add(n.id);
     ok(own(registry.widgets,n.type),'Unknown widget '+n.type);
     const w=registry.widgets[n.type]; fields(n.props,w.fields);fields(n.style,registry.styles);
     keys(n.responsive,['tablet','mobile']);for(const value of Object.values(n.responsive))fields(value,registry.styles);
     keys(n.visibility,breakpoints);for(const value of Object.values(n.visibility))ok(typeof value==='boolean','Invalid visibility');
     ok(Array.isArray(n.children)&&(w.container||n.children.length===0),'Leaf cannot contain children');
     ok(parent==='row'?n.type==='column':n.type!=='column','Column must be inside row');
     if(doc.kind!=='page'&&parent===null)ok(n.type==='row','Layout root must be row');
     visit(n.children,n.type,depth+1);
   }
 }
 visit(doc.nodes,null,0);return doc;
}
export const defaults=defs=>Object.fromEntries(Object.entries(defs).filter(([,v])=>v.type!=='repeater').map(([k,v])=>[k,v.default]));
export const newId=()=>globalThis.crypto.randomUUID();
export function makeNode(type,props={},children=[]){ok(own(registry.widgets,type),'Unknown widget');return {id:newId(),type,props:{...defaults(registry.widgets[type].fields),...props},style:{},responsive:{},visibility:{},children};}
export function newDocument(kind='page'){ok(kinds.includes(kind),'Bad kind');return {product:'mind2-document',schemaVersion:1,kind,settings:{...defaults(registry.settings)},conditions:[],nodes:kind==='page'?[makeNode('section',{},[makeNode('heading')])]:[makeNode('row',{},[makeNode('column',{},[makeNode(kind==='header'?'logo':'copyright')])])]};}
export function nodeMedia(doc){const found=new Set();function collect(values,defs){for(const [k,v] of Object.entries(values??{})){const def=defs[k];if(v&&def?.type==='media')found.add(v);if(def?.type==='repeater'&&Array.isArray(v))for(const item of v)collect(item,def.fields);}}function walk(nodes){for(const n of nodes){collect(n.props,registry.widgets[n.type]?.fields??{});collect(n.style,registry.styles);for(const st of Object.values(n.responsive??{}))collect(st,registry.styles);walk(n.children);}}walk(doc.nodes);return [...found];}
export const bpFor=(width,theme)=>width<(theme?.mobile??768)?'mobile':width<(theme?.tablet??1024)?'tablet':'desktop';
export const styleAt=(n,bp)=>({...n.style,...(bp==='desktop'?{}:n.responsive?.[bp])});
export function matchesConditions(doc,page){const cs=doc.conditions??[];const matches=c=>c.scope==='entire_site'||c.scope==='page'&&c.value===page;if(cs.some(c=>c.exclude&&matches(c)))return false;const includes=cs.filter(c=>!c.exclude);return !includes.length||includes.some(matches);}
export function chooseLayout(items,kind,page){return items.filter(x=>x.kind===kind&&matchesConditions(x.document,page)).sort((a,b)=>(b.document.settings.priority??50)-(a.document.settings.priority??50)||a.slug.localeCompare(b.slug,'en'))[0]?.document??null;}

export function newHomeDocument(){const doc=newDocument('page');doc.nodes=[makeNode('section',{},[makeNode('hero'),makeNode('services'),makeNode('counselors'),makeNode('assessments'),makeNode('booking')])];return validateDocument(doc);}
