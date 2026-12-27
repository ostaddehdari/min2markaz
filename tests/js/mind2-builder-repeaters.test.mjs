import test from 'node:test';
import assert from 'node:assert/strict';
import {makeNode,newDocument,validateDocument,nodeMedia,registry} from '../../resources/mind2-builder/core/schema.mjs';
import {newItem,readItems,moveItem} from '../../resources/mind2-builder/core/repeaters.mjs';
const doc=node=>{const d=newDocument();d.nodes[0].children.push(node);return d};
const types=Object.keys(registry.widgets).filter(t=>registry.widgets[t].fields.itemsData);
test('all twelve repeaters support independent typed items and reorder',()=>{
 assert.equal(types.length,12);
 for(const t of types){let items=[newItem(t),newItem(t),newItem(t)];assert.equal(new Set(items.map(x=>x.id)).size,3);let d=doc(makeNode(t,{itemsData:items}));validateDocument(d);assert.deepEqual(moveItem(items,0,2),[items[1],items[2],items[0]]);assert.equal(readItems(t,{itemsData:[]}).length,0)}
});
test('legacy content is read without modification; slider and social migrate to independent items',()=>{
 const p={items:'اول|متن اول\nدوم|متن دوم',title:'قدیمی'};const snapshot=structuredClone(p);const items=readItems('slider',p);assert.equal(items.length,2);assert.equal(items[1].title,'دوم');assert.deepEqual(p,snapshot);
 assert.equal(readItems('social',{items:'تلگرام|https://t.me/example'})[0].network,'telegram');
});
test('repeater validation rejects duplicate ids, unsafe links and unknown nested fields; media extracted',()=>{
 const item={...newItem('slider'),mediaId:'af19a155-1234-4567-abcd-000000000000'};
 assert.deepEqual(nodeMedia(doc(makeNode('slider',{itemsData:[item]}))),[item.mediaId]);
 for(const itemsData of [[item,item],[{...item,buttonUrl:'javascript:alert(1)'}],[{...item,alien:'bad'}]])assert.throws(()=>validateDocument(doc(makeNode('slider',{itemsData}))));
});
