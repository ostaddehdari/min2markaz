import {validateDocument,registry} from './schema.mjs';
const clone=x=>structuredClone(x);
export function findNode(nodes,id){for(const n of nodes){if(n.id===id)return n;const found=findNode(n.children,id);if(found)return found;}return null;}
function locate(nodes,id){for(let i=0;i<nodes.length;i++){const n=nodes[i];if(n.id===id)return {list:nodes,index:i,node:n};const found=locate(n.children,id);if(found)return found;}return null;}
function listAt(doc,parent){if(parent==null)return doc.nodes;const n=findNode(doc.nodes,parent);if(!n||!registry.widgets[n.type]?.container)throw Error('مقصد باید یک ظرف باشد');return n.children;}
export function insert(doc,node,parent=null,index=null){const next=clone(doc);const list=listAt(next,parent);if(index!==null&&(!Number.isInteger(index)||index<0||index>list.length))throw Error('Invalid position');list.splice(index??list.length,0,clone(node));return validateDocument(next);}
export function remove(doc,id){const next=clone(doc);const found=locate(next.nodes,id);if(!found)throw Error('Missing element');found.list.splice(found.index,1);return validateDocument(next);}
export function move(doc,id,parent=null,index=null){const next=clone(doc);const from=locate(next.nodes,id);if(!from)throw Error('Missing element');if(parent===id||findNode(from.node.children,parent))throw Error('Cannot move node into itself');
 const list=listAt(next,parent);let at=index??list.length;if(!Number.isInteger(at)||at<0||at>list.length)throw Error('Invalid position');if(from.list===list&&from.index<at)at--;
 from.list.splice(from.index,1);list.splice(at,0,from.node);return validateDocument(next);
}
export function patchNode(doc,id,patch){const next=clone(doc);const n=findNode(next.nodes,id);if(!n)throw Error('Missing element');for(const k of ['props','style','responsive','visibility'])if(k in patch)n[k]=patch[k];return validateDocument(next);}
export function history(initial){return {past:[],present:initial,future:[]};}
export function change(h,next){return {past:[...h.past.slice(-49),h.present],present:next,future:[]};}
export function undo(h){return h.past.length?{past:h.past.slice(0,-1),present:h.past.at(-1),future:[h.present,...h.future]}:h;}
export function redo(h){return h.future.length?{past:[...h.past,h.present],present:h.future[0],future:h.future.slice(1)}:h;}
