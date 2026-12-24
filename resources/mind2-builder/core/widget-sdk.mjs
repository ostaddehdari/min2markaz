import {registry,makeNode,validateDocument} from './schema.mjs';
export const widgetManifest=Object.freeze({version:1,widgets:[{id:'text',kind:'general',bindings:['site.title','site.description']},{id:'site_intro',kind:'centre',bindings:['site.title','site.description']}]});
export function validateManifest(manifest){
 if(manifest.version!==1||!Array.isArray(manifest.widgets))throw Error('Invalid widget manifest');
 const seen=new Set();
 for(const w of manifest.widgets){if(seen.has(w.id)||!Object.hasOwn(registry.widgets,w.id)||!['general','centre'].includes(w.kind)||!Array.isArray(w.bindings)||w.bindings.some(b=>!['site.title','site.description'].includes(b)))throw Error('Invalid widget definition');seen.add(w.id);}
 return manifest;
}
export function instantiateWidget(id,props={}){validateManifest(widgetManifest);if(!widgetManifest.widgets.some(w=>w.id===id))throw Error('Widget not registered');const node=makeNode(id,props);validateDocument({product:'mind2-document',schemaVersion:1,kind:'page',settings:{},conditions:[],nodes:[node]});return node;}
