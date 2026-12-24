import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {newDocument,makeNode,validateDocument,bpFor,styleAt,chooseLayout,nodeMedia} from '../../resources/mind2-builder/core/schema.mjs';
import {importWoact} from '../../resources/mind2-builder/core/import.mjs';
import {insert,move,remove,patchNode,history,change,undo,redo} from '../../resources/mind2-builder/core/tree.mjs';
test('real Woact sample pages and layouts import as valid native documents',()=>{
 for(const name of ['page','header-footer']){
  const original=JSON.parse(readFileSync(new URL('../fixtures/mind2/woact-ai-'+name+'-example.json',import.meta.url)));
  const docs=importWoact(original);assert.deepEqual(docs.map(d=>d.document.kind),name==='page'?['page']:['header','footer']);
  for(const {document} of docs){assert.ok(document.nodes.length);validateDocument(document);}
 }
});
test('schema rejects unsafe values, unknown widgets, duplicates and bad hierarchy',()=>{
 const d=newDocument(),heading=d.nodes[0].children[0];
 for(const mutate of [
  x=>x.nodes[0].children.push({...heading}),
  x=>x.nodes[0].children[0].type='script',
  x=>x.nodes.push(makeNode('button',{url:'javascript:alert(1)'})),
  x=>x.nodes.push(makeNode('button',{url:'//other.example'})),
  x=>x.nodes.push(makeNode('column')),
  x=>x.nodes[0].style.rawCss='position:fixed',
  x=>x.nodes[0].responsive.desktop={},
  x=>delete x.settings,
 ]){let x=structuredClone(d);mutate(x);assert.throws(()=>validateDocument(x));}
 assert.throws(()=>insert(newDocument('header'),makeNode('text')));
 const image=makeNode('image',{mediaId:'af19a155-1234-4567-abcd-000000000000'});
 assert.deepEqual(nodeMedia(insert(d,image)),[image.props.mediaId]);
});
test('immutable insert, move, delete and inspector patch with undo/redo',()=>{
 const a=newDocument(),section=a.nodes[0],h=section.children[0],text=makeNode('text',{text:'نمونه'});
 const b=insert(a,text,section.id);assert.equal(a.nodes[0].children.length,1);
 const c=move(b,text.id,section.id,0);assert.equal(c.nodes[0].children[0].id,text.id);
 assert.throws(()=>move(c,section.id,section.id));assert.throws(()=>move(c,section.id,h.id));
 const d=patchNode(c,h.id,{style:{fontSize:32},responsive:{mobile:{fontSize:18}},visibility:{tablet:false}});
 assert.equal(styleAt(d.nodes[0].children[1],'mobile').fontSize,18);
 assert.equal(styleAt(d.nodes[0].children[1],'desktop').fontSize,32);
 let state=change(change(history(a),b),d);state=undo(state);assert.equal(state.present,b);state=redo(state);assert.equal(state.present,d);
 assert.equal(remove(d,text.id).nodes[0].children.length,1);
 assert.deepEqual([390,900,1200].map(bpFor),['mobile','tablet','desktop']);
});
test('layout inclusion, exclusion, priority and deterministic tie break',()=>{
 const item=(slug,kind,priority,conditions=[])=>({slug,kind,document:{...newDocument(kind),settings:{priority},conditions}});
 const a=item('a','header',10),b=item('b','header',30,[{scope:'page',value:'home',exclude:false}]),c=item('c','header',90,[{scope:'entire_site',value:'',exclude:false},{scope:'page',value:'home',exclude:true}]),f=item('f','footer',100);
 assert.equal(chooseLayout([a,b,c,f],'header','home'),b.document);
 assert.equal(chooseLayout([a,b,c,f],'header','about'),c.document);
 assert.equal(chooseLayout([a,f],'footer','home'),f.document);
 assert.equal(chooseLayout([item('z','header',10),a],'header','home'),a.document);
});
