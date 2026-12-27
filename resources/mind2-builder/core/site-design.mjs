import {isSlug,safeUrl} from './schema.mjs';
export const defaultOptions=()=>({theme:{primary:'#125f5b',background:'#f4f8f7',text:'#183637',font:'Tahoma',fontSize:16,mobile:768,tablet:1024},menus:[],primaryMenu:null,site:{name:'',description:'',logoMediaId:null,fontName:'Tahoma',fontData:null,fontMime:null,customCss:'',customJs:'',libraries:[]}});
export const widthsFor=theme=>({desktop:Math.max(1200,(theme?.tablet??1024)+40),tablet:Math.floor(((theme?.mobile??768)+(theme?.tablet??1024))/2),mobile:390});
export function menuTree(items){
 if(!Array.isArray(items)||items.length>100)throw Error('Invalid menu');
 const map=new Map();for(const x of items){if(!isSlug(x.id)||map.has(x.id)||!x.label||!safeUrl(x.url))throw Error('Invalid menu item');map.set(x.id,{...x,children:[]});}
 const roots=[];for(const x of map.values()){let p=x.parent,seen=new Set([x.id]);while(p!==null){if(!map.has(p)||seen.has(p)||seen.size>5)throw Error('Invalid menu hierarchy');seen.add(p);p=map.get(p).parent;}
  if(x.parent===null)roots.push(x);else map.get(x.parent).children.push(x);
 }return roots;
}
export function themeStyle(theme){return theme?{'--primary':theme.primary,backgroundColor:theme.background,color:theme.text,fontFamily:'var(--m2-site-font, '+theme.font+', sans-serif)',fontSize:theme.fontSize}:{};}
export const bindings=Object.freeze({'site.title':ctx=>ctx.site?.title??'','site.description':ctx=>ctx.site?.description??''});
export function resolveBinding(key,ctx,fallback=''){return Object.hasOwn(bindings,key)?bindings[key](ctx):fallback;}
