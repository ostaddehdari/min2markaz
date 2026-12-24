import {validateWoactDocument} from '../document.mjs';
import {registry,validateDocument,validateValue,defaults} from './schema.mjs';
const select=(data,defs)=>Object.fromEntries(Object.entries(data??{}).filter(([k,v])=>Object.hasOwn(defs,k)&&validateValue(v,defs[k])));
function convertStyle(input){return select(input,registry.styles);}
function node(id,type,props={},style={},responsive={},visibility={},children=[]){
 if(!Object.hasOwn(registry.widgets,type))throw Error('Unknown native widget '+type);
 return {id,type,props:{...defaults(registry.widgets[type].fields),...select(props,registry.widgets[type].fields)},style:convertStyle(style),responsive:Object.fromEntries(Object.entries(responsive??{}).filter(([k])=>['tablet','mobile'].includes(k)).map(([k,v])=>[k,convertStyle(v)])),visibility:Object.fromEntries(Object.entries(visibility??{}).filter(([k,v])=>['desktop','tablet','mobile'].includes(k)&&typeof v==='boolean')),children};
}
function mapPage(n){
 const type=n.type==='container'?'section':n.type;
 const props={...n.props};
 if(type==='text')props.text=props.text??props.content??'';
 return node(n.id,type,props,n.style,n.responsive,n.visibility,n.children.map(mapPage));
}
function mapElement(e){
 const props={...e.props};
 if(e.type==='text')props.text=props.text??props.content??'';
 return node(e.id,e.type,props,e.style,e.responsive,e.visibility);
}
function envelope(kind,settings,conditions,nodes){return validateDocument({product:'mind2-document',schemaVersion:1,kind,settings:{...defaults(registry.settings),...select(settings,registry.settings)},conditions,nodes});}
export function importWoact(input){
 validateWoactDocument(input);
 if(input.product==='woact-page')return [{title:input.title??'صفحه واردشده',document:envelope('page',input.document.settings,[],input.document.nodes.map(mapPage))}];
 return input.templates.map(t=>{
  const conditions=(t.conditions??[]).map(c=>{
    if(!['entire_site','page'].includes(c.scope))throw Error('Unsupported display condition: '+c.scope);
    return {scope:c.scope,value:c.scope==='entire_site'?'':c.value,exclude:c.exclude===true};
  });
  const nodes=t.document.rows.map(r=>node(r.id,'row',{},r.style,{},r.visibility,r.columns.map(c=>node(c.id,'column',{width:c.width},{align:c.align}, {},{},c.elements.map(mapElement)))));
  return {title:t.title??t.type,document:envelope(t.type,{...t.document.settings,priority:t.priority},conditions,nodes)};
 });
}
