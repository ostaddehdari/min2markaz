import assert from 'node:assert/strict';
import {createServer} from 'node:http';
import {readFileSync} from 'node:fs';
import {join} from 'node:path';
import {chromium} from 'playwright';
import serverChromium from '@sparticuz/chromium';
import {defaultOptions} from '../../resources/mind2-builder/core/site-design.mjs';
import {newDocument,makeNode} from '../../resources/mind2-builder/core/schema.mjs';
const root=join(process.cwd(),'public/mind2-build'),manifest=JSON.parse(readFileSync(join(root,'manifest.json')));
const assets=Object.values(manifest).flatMap(x=>[x.file,...(x.css??[])]);
const markup=(key,body)=>{const e=manifest['resources/mind2-builder/frontend/'+key+'.jsx'],styles=[...(e.css??[]),...(e.imports??[]).flatMap(x=>manifest[x].css??[])];return '<!doctype html><html lang="fa" dir="rtl"><head><meta name="viewport" content="width=device-width,initial-scale=1">'+styles.map(c=>'<link rel="stylesheet" href="/mind2-build/'+c+'">').join('')+'</head><body>'+body+'<script type="module" src="/mind2-build/'+e.file+'"></script></body></html>';};
const doc=newDocument(),heading=doc.nodes[0].children[0];heading.props.text='عنوان اولیه';heading.style.fontSize=30;heading.responsive={tablet:{fontSize:24},mobile:{fontSize:18}};
const header=newDocument('header');header.settings.sticky=true;header.settings.stickyMobile=false;header.nodes[0].children[0].children.push(makeNode('menu',{menuId:'main'}),makeNode('account'));
header.nodes.push(makeNode('row',{},[makeNode('column',{},[makeNode('text',{text:'ردیف دوم هدر'})])]));
const footer=newDocument('footer');footer.nodes[0].children.push(makeNode('column',{width:6},[makeNode('contact',{text:'تماس با مرکز'}),makeNode('menu')]));
footer.nodes[0].children[0].props.width=6;
const record={id:1,kind:'page',slug:'home',title:'صفحه اصلی',version:1,draft:doc,published_revision_id:null,revisions:[{id:1,version:1,title:'صفحه اصلی'}]};
let published=structuredClone(doc),calls=[];
let options={version:1,options:defaultOptions()};options.options.menus=[{id:'main',title:'راهنما',items:[{id:'root',parent:null,label:'خدمات مرکز',url:'/services'},{id:'child',parent:'root',label:'مشاوره خانواده',url:'/services/2'}]}];
const server=createServer(async(req,res)=>{
 const url=new URL(req.url,'http://localhost'),p=url.pathname;const json=x=>{res.setHeader('Content-Type','application/json');res.end(JSON.stringify(x));};
 if(p.startsWith('/mind2-build/assets/')){const f=p.slice(13);if(!assets.includes(f)){res.statusCode=404;return res.end();}res.setHeader('Content-Type',f.endsWith('.js')?'text/javascript':'text/css');return res.end(readFileSync(join(root,f)));}
 if(p==='/editor'){res.setHeader('Content-Type','text/html; charset=utf-8');return res.end(markup('editor','<div id="mind2-editor" data-api="/editor" data-title="آزمایش" data-public="/sites/sample" data-dashboard="/" data-login="/login"></div>'));}
 if(p==='/editor/options'){if(req.method==='PUT'){let b='';for await(const chunk of req)b+=chunk;const body=JSON.parse(b);options={version:options.version+1,options:body.options};}return json(options);}
 if(p==='/editor/documents')return json({documents:[record],media:[]});
 if(p==='/editor/documents/1'){
  if(req.method==='PUT'){let b='';for await(const chunk of req)b+=chunk;const body=JSON.parse(b);assert.equal(body.version,record.version);record.version++;record.draft=body.document;record.title=body.title;record.revisions.unshift({id:record.version,version:record.version,title:record.title});calls.push('save');}
  return json(record);
 }
 if(p==='/editor/documents/1/publish'){published=structuredClone(record.draft);record.published_revision_id=record.version;calls.push('publish');return json(record);}
 if(p==='/catalog')return json({site:{title:'آزمایش'},options:options.options,categories:[],design:{schemaVersion:1,media:[],documents:[{kind:'page',slug:'home',document:published},{kind:'header',slug:'main',document:header},{kind:'footer',slug:'main',document:footer}]}});
 if(p==='/session')return json({authenticated:false});
 if(p==='/sites/sample'||p==='/external'){res.setHeader('Content-Type','text/html; charset=utf-8');return res.end(markup('main','<div id="mind2-site" data-title="آزمایش" data-base="'+p+'" data-catalog="/catalog" data-session="/session" data-login="/login"></div>'));}
 res.statusCode=404;res.end();
});
await new Promise(r=>server.listen(0,'127.0.0.1',r));
let browser;
try{
 browser=await chromium.launch({headless:true,executablePath:process.env.CHROMIUM_PATH||await serverChromium.executablePath(),args:serverChromium.args});
 const address='http://127.0.0.1:'+server.address().port;
 const page=await browser.newPage({viewport:{width:1440,height:920}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto(address+'/editor');
 await page.getByRole('button',{name:'منو و طراحی سراسری'}).click();
 await page.getByLabel('رنگ اصلی').waitFor();await page.getByLabel('شناسه منوی جدید').fill('footer-new');
 await page.getByRole('button',{name:'افزودن منو',exact:true}).click();await page.getByLabel('عنوان منو').fill('منوی جدید');
 await page.getByRole('button',{name:'افزودن آیتم',exact:true}).click();await Promise.all([page.waitForResponse(r=>r.url().endsWith('/editor/options')&&r.request().method()==='PUT'),page.getByRole('button',{name:'ذخیره تنظیمات و منوها',exact:true}).click()]);
 await page.waitForFunction(()=>document.querySelector('.m2-design-options')?.textContent.includes('منوی جدید'));
 assert.equal(options.options.menus.length,2);
 await page.getByRole('button',{name:'منو و طراحی سراسری'}).click();
 await page.getByRole('button',{name:/برگه · صفحه اصلی/}).click();
 await page.locator('.m2-preview h2').getByText('عنوان اولیه').waitFor();
 await page.locator('.m2-preview [data-widget=heading]').click();
 await page.locator('.m2-inspector textarea').first().fill('عنوان ویرایش‌شده');
 await page.locator('.m2-preview').getByText('عنوان ویرایش‌شده').waitFor();
 await page.getByRole('button',{name:'واگرد',exact:true}).click();await page.locator('.m2-preview').getByText('عنوان اولیه').waitFor();
 await page.getByRole('button',{name:'انجام مجدد',exact:true}).click();await page.locator('.m2-preview').getByText('عنوان ویرایش‌شده').waitFor();
 // Real DnD from palette to a section layer; each selector is scoped.
 const transfer=await page.evaluateHandle(()=>new DataTransfer());
 await page.locator('.m2-palette').getByRole('button',{name:'متن',exact:true}).dispatchEvent('dragstart',{dataTransfer:transfer});
 const target=page.locator('.m2-layer').filter({hasText:'بخش'}).first();
 await target.dispatchEvent('dragover',{dataTransfer:transfer});await target.dispatchEvent('drop',{dataTransfer:transfer});
 await page.locator('.m2-preview [data-widget=text]').waitFor();
 const expected=[];
 for(const [label,bp] of [['دسکتاپ','desktop'],['تبلت','tablet'],['موبایل','mobile']]){
  await page.getByRole('button',{name:label,exact:true}).click();
  await page.locator('.m2-preview [data-breakpoint='+bp+']').waitFor();
  expected.push(await page.locator('.m2-preview [data-widget=heading]').evaluate(el=>getComputedStyle(el).fontSize));
 }
 await page.getByRole('button',{name:'انتشار',exact:true}).click();
 await page.waitForFunction(()=>document.querySelector('.m2-status')?.textContent==='انجام شد');assert.deepEqual(calls,['save','publish']);
 for(const prefix of ['/sites/sample','/external']){
  await page.goto(address+prefix);
  await page.getByRole('heading',{name:'عنوان ویرایش‌شده'}).waitFor();
  for(const [i,[width,bp]] of [[1200,'desktop'],[900,'tablet'],[390,'mobile']].entries()){
   await page.setViewportSize({width,height:900});
   await page.locator('.m2-page [data-breakpoint='+bp+']').waitFor();
   assert.equal(await page.locator('.m2-page [data-widget=heading]').evaluate(el=>getComputedStyle(el).fontSize),expected[i]);
   assert.equal(await page.locator('.m2-layout').first().getAttribute('data-sticky'),bp==='mobile'?'no':'yes');
   assert.equal(await page.locator('.m2-layout').first().evaluate(el=>getComputedStyle(el).position),bp==='mobile'?'static':'sticky');
   assert.ok(await page.getByText('ردیف دوم هدر').isVisible());
   if(bp==='mobile'){const drawer=page.locator('.m2-layout').first().locator('details.m2-menu > summary');await drawer.focus();await page.keyboard.press('Enter');const nested=page.locator('.m2-layout').first().locator('.m2-menu-tree summary');await nested.focus();await page.keyboard.press('Enter');assert.ok(await page.getByRole('link',{name:'مشاوره خانواده',exact:true}).isVisible());}assert.ok(await page.getByText('تماس با مرکز').isVisible());
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),true);
  }
 }
 options.options.primaryMenu='footer-new';options.options.menus.find(m=>m.id==='footer-new').items[0].label='منوی اصلی جایگزین';
 await page.setViewportSize({width:1200,height:900});await page.goto(address+'/sites/sample');await page.locator('.m2-layout').first().getByRole('link',{name:'منوی اصلی جایگزین',exact:true}).waitFor();
 assert.deepEqual(errors,[]);console.log('Builder browser PASS: inspector, undo/redo, DOM drag/drop, save/publish, 3 breakpoints, sticky/mobile, persisted menu editor, keyboard nested menu, shared runtime central/external paths.');
}finally{await browser?.close();server.close();}
