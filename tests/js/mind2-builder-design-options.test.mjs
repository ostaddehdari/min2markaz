import test from 'node:test';
import assert from 'node:assert/strict';
import {menuTree,defaultOptions,widthsFor,resolveBinding,themeStyle} from '../../resources/mind2-builder/core/site-design.mjs';
import {validateManifest,widgetManifest,instantiateWidget} from '../../resources/mind2-builder/core/widget-sdk.mjs';
import {bpFor,newHomeDocument} from '../../resources/mind2-builder/core/schema.mjs';
test('menus preserve item order, nest and reject cycles or unsafe urls',()=>{
 const items=[{id:'a',parent:null,label:'A',url:'/'},{id:'b',parent:'a',label:'B',url:'/services'},{id:'c',parent:null,label:'C',url:'https://example.com'}];
 assert.deepEqual(menuTree(items).map(n=>n.id),['a','c']);assert.equal(menuTree(items)[0].children[0].id,'b');
 assert.throws(()=>menuTree([{...items[0],parent:'b'},items[1]]));assert.throws(()=>menuTree([{...items[0],url:'javascript:alert(1)'}]));assert.throws(()=>menuTree([{...items[0],parent:'gone'}]));
});
test('theme preview widths and runtime honor custom breakpoints',()=>{
 const t={...defaultOptions().theme,mobile:640,tablet:960};assert.equal(bpFor(650,t),'tablet');assert.equal(bpFor(960,t),'desktop');assert.equal(bpFor(widthsFor(t).mobile,t),'mobile');assert.equal(bpFor(widthsFor(t).tablet,t),'tablet');assert.equal(themeStyle(t).color,t.text);
});
test('manifest and data-binding SDK only permits trusted registry and keys',()=>{
 assert.equal(validateManifest(widgetManifest),widgetManifest);assert.throws(()=>validateManifest({version:1,widgets:[{id:'script',kind:'general',bindings:[]}]}));assert.throws(()=>validateManifest({version:1,widgets:[{id:'text',kind:'general',bindings:['user.phone']}]}));
 assert.equal(resolveBinding('site.title',{site:{title:'مرکز'}}),'مرکز');assert.equal(resolveBinding('user.phone',{user:{phone:'secret'}},'safe'),'safe');
 assert.equal(instantiateWidget('site_intro').type,'site_intro');assert.throws(()=>instantiateWidget('text',{binding:'user.phone'}));
});

test('home template includes native service, counselor, assessment and booking widgets',()=>{assert.deepEqual(newHomeDocument().nodes[0].children.map(n=>n.type),['hero','services','counselors','assessments','booking']);});
