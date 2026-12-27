import {useEffect} from 'react';
import catalog from '../core/libraries.json' with {type:'json'};
export function useLocalLibraries(options,page,config){
 useEffect(()=>{
  if(config.preview||!config.libraryBase)return;
  let elements=[];let disposed=false;
  const selected=(options?.site?.libraries??[]).filter(x=>x.scope==='all'||x.scope===page);
  // JS is loaded only for the public runtime, never for the editor or private preview.
  async function load(){for(const item of selected){if(disposed)break;const lib=catalog.find(x=>x.id===item.id);if(!lib)continue;const url=config.libraryBase+'/'+lib.id+(config.libraryStatic==='1'?'.'+lib.kind:'');const el=document.createElement(lib.kind==='css'?'link':'script');el.dataset.mind2Library=lib.id;if(lib.kind==='css'){el.rel='stylesheet';el.href=url;}else{el.src=url;el.async=false;}elements.push(el);await new Promise(resolve=>{el.onload=el.onerror=resolve;document.head.append(el);setTimeout(resolve,12000)});}}load();return()=>{disposed=true;elements.forEach(el=>el.remove())};
 },[JSON.stringify(options?.site?.libraries??[]),page,config.libraryBase,config.preview]);
}
