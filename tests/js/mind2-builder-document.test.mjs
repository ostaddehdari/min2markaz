import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { validateWoactDocument as validate } from '../../resources/mind2-builder/document.mjs';
const page=()=>({product:'woact-page',schemaVersion:1,document:{schemaVersion:1,settings:{},nodes:[{id:'root',type:'section',props:{},style:{},children:[{id:'heading',type:'heading',props:{text:'مرکز'},style:{},children:[]}]}]}});
const header=()=>({product:'woact-layout-bundle',schemaVersion:2,templates:[{type:'header',document:{type:'header',schemaVersion:2,rows:[{id:'row',columns:[{id:'column',width:12,elements:[{id:'logo',type:'logo',props:{},style:{}}]}]}]}}]});
test('page document',()=>assert.deepEqual(validate(page()),{kind:'page',schemaVersion:1,requiresNativeMapping:true}));
test('header layout',()=>assert.equal(validate(header()).kind,'layout-bundle'));
test('unknown widget denied',()=>{const p=page();p.document.nodes[0].type='script';assert.throws(()=>validate(p),/Unknown page widget/)});
test('duplicate identifiers denied',()=>{const p=page();p.document.nodes[0].children[0].id='root';assert.throws(()=>validate(p),/Duplicate id/)});
test('invalid version denied',()=>{const p=page();p.schemaVersion=999;assert.throws(()=>validate(p),/Unsupported/)});
test('unsafe keys denied',()=>{const p=page(); p.document.nodes[0].props.onClick='evil';assert.throws(()=>validate(p),/Unsafe/)});
test('prototype pollution keys denied',()=>{const p=page();p.document.nodes[0].props=JSON.parse('{"__proto__":{}}');assert.throws(()=>validate(p),/Unsafe/)});
test('layout rejects invalid width',()=>{const p=header();p.templates[0].document.rows[0].columns[0].width=13;assert.throws(()=>validate(p),/column width/)});
test('reject cyclic input',()=>{const p=page();p.document.nodes[0].props.self=p;assert.throws(()=>validate(p),/cyclic/)});
if (process.env.WOACT_EXAMPLES) {
  for (const filename of ['woact-ai-page-example.json','woact-ai-header-footer-example.json']) {
    test('provided reference '+filename,()=>assert.ok(validate(JSON.parse(readFileSync(process.env.WOACT_EXAMPLES+'/'+filename,'utf8'))).requiresNativeMapping));
  }
}
