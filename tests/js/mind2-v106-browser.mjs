import assert from 'node:assert/strict';
import {createServer} from 'node:http';
import {readFileSync,existsSync} from 'node:fs';
import {join} from 'node:path';
import {chromium} from 'playwright';
import serverChromium from '@sparticuz/chromium';
import {demoPack,preset,presetNames} from '../../resources/mind2-builder/core/presets.mjs';
import {decodeDesign} from '../../resources/mind2-builder/core/ai-contract.mjs';
const qa=process.env.MIND2_QA_FIXTURES||'../../hotfix-qa',read=name=>readFileSync(join(qa,'fixture-'+name),'utf8'),catalog=JSON.parse(read('catalog')),docs=JSON.parse(read('documents')),options=JSON.parse(read('options')),base='/sites/tarannom-behesht',ed='/centres/2/sites/1/builder';
const assets=join(process.cwd(),'public/assets/mind2-build');
const records=Object.fromEntries(docs.documents.map(x=>[x.id,JSON.parse(read('document-'+x.id))]));let saved=0,published=0;const server=createServer(async(req,res)=>{
 const {pathname:p}=new URL(req.url,'http://localhost');const json=x=>{res.setHeader('Content-Type','application/json');res.end(JSON.stringify(x))};
 if(p.startsWith('/assets/mind2-build/')){const f=join(assets,p.slice('/assets/mind2-build/'.length));if(existsSync(f)){res.setHeader('Content-Type',f.endsWith('.js')?'text/javascript':'text/css');return res.end(readFileSync(f))}}
 if(p===ed+'/documents')return json(docs);if(p===ed+'/options')return json(options);if(p===ed+'/libraries')return json({installed:[],canUpload:false});
 const match=p.match(/\/builder\/documents\/(\d+)(\/publish)?$/);if(match){let item=records[match[1]];if(req.method==='PUT'){let body='';for await(const c of req)body+=c;const v=JSON.parse(body);item.draft=v.document;item.version++;saved++}if(match[2]){published++;item.published_document=item.draft;}return json(item)}
 if(p.includes('/catalog'))return json(catalog);if(p.endsWith('/session'))return json({authenticated:false});if(p.endsWith('/data/counselors'))return json({data:catalog.counselors,page:1,lastPage:1});
 if(p===ed||p.startsWith(base)){res.setHeader('Content-Type','text/html; charset=utf-8');return res.end(read(p===ed?'editor':'site').replaceAll('https://markaz.example.test','http://127.0.0.1:'+server.address().port))}
 res.statusCode=404;res.end()
});await new Promise(r=>server.listen(0,'127.0.0.1',r));
let browser;
try{
 assert.equal(decodeDesign(demoPack()).length,12);for(const [k,items] of Object.entries(presetNames))for(const [id] of items)assert.equal(preset(k,id).kind,k);
 browser=await chromium.launch({headless:true,executablePath:await serverChromium.executablePath(),args:serverChromium.args});
 const page=await browser.newPage({viewport:{width:1360,height:850}}),address='http://127.0.0.1:'+server.address().port,errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto(address+base);await page.locator('.m2-page [data-widget]').first().waitFor({timeout:12000});assert.equal(await page.getByText('در حال بارگذاری سایت…').count(),0);assert.equal(await page.locator('body').innerText().then(t=>t.includes('ترنم بهشت')),true);console.log('PUBLIC renders actual Laravel fixture');
 const menu=page.locator('.m2-layout').first().locator('.m2-pro-menu');assert.ok(await menu.count());assert.equal(await menu.first().evaluate(e=>getComputedStyle(e.querySelector('ul')).flexDirection),'row');
 await page.setViewportSize({width:390,height:844});await page.getByRole('button',{name:'باز کردن منو'}).first().waitFor();await page.getByRole('button',{name:'باز کردن منو'}).first().click();await page.getByRole('dialog',{name:'منوی سایت'}).waitFor();await page.keyboard.press('Escape');console.log('HEADER desktop/mobile drawer PASS');
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 await page.setViewportSize({width:1360,height:850});await page.goto(address+ed+'?document=1');await page.locator('.m2-preview [data-widget=heading]').first().waitFor({timeout:12000});const heading=page.locator('.m2-preview [data-widget=heading]').first();await heading.click();await page.locator('.studio-inspector-title').waitFor();assert.ok(await page.locator('.studio-sidebar-tabs button[aria-pressed=true]').innerText().then(t=>t.includes('تنظیمات')));await page.locator('.studio-side-content textarea').first().fill('عنوان آزمایشی ویرایش');await page.locator('.m2-preview').getByText('عنوان آزمایشی ویرایش',{exact:true}).waitFor();
 await page.getByRole('button',{name:'ظاهر',exact:true}).click();assert.ok(await page.getByText('تایپوگرافی',{exact:true}).isVisible());await page.getByRole('button',{name:'پیشرفته',exact:true}).click();assert.ok(await page.getByText('حرکت و موشن',{exact:true}).isVisible());await page.getByTitle('نمایش لایه‌ها').click();await page.locator('.studio-navigator .m2-layer').first().waitFor();await page.getByRole('button',{name:'انتشار',exact:true}).click();await page.waitForFunction(()=>document.querySelector('.studio-status')?.textContent.includes('انجام شد'));assert.equal(saved,1);assert.equal(published,1);console.log('EDITOR directly selects, edits, typography/motions, layer panel, save/publish PASS');
 await page.getByTitle('نمایش لایه‌ها').click();
 await page.locator('.studio-sidebar-tabs button').first().click();
 await page.getByRole('button',{name:'اسلایدر تصویر و متن',exact:true}).click();
 await page.locator('.studio-repeater').waitFor();
 const addItem=page.getByRole('button',{name:'افزودن آیتم',exact:true});
 for(let i=0;i<4;i++)await addItem.click();
 let items=page.locator('.studio-repeat-item');assert.ok(await items.count()>=4);
 await page.locator('.studio-repeat-body').getByLabel('عنوان',{exact:true}).fill('اسلاید مستقل آزمایشی');
 await page.locator('.m2-preview').getByText('اسلاید مستقل آزمایشی',{exact:true}).waitFor();
 const count=await items.count();
 await page.getByRole('button',{name:'تکثیر آیتم '+count,exact:true}).click();
 assert.equal(await items.count(),count+1);
 await page.getByRole('button',{name:'↑ بالاتر',exact:true}).click();
 await page.getByRole('button',{name:'حذف آیتم '+(count+1),exact:true}).click();
 assert.equal(await items.count(),count);
 await page.screenshot({path:qa+'/studio106.png'});
 await page.locator('.studio-sidebar-tabs button').first().click();
 await page.getByRole('button',{name:'شبکه‌های اجتماعی',exact:true}).click();
 await addItem.click();
 await page.locator('.studio-repeat-body').getByLabel('عنوان',{exact:true}).fill('شبکه مستقل');
 await page.locator('.studio-repeat-body').locator('select').first().selectOption('telegram');
 await page.locator('.studio-repeat-body').getByLabel('پیوند',{exact:true}).fill('https://t.me/example');
 await page.locator('.studio-repeat-body').getByLabel('پیوند',{exact:true}).press('Tab');
 await page.getByRole('button',{name:'افزودن ساختار',exact:true}).click();
 await page.getByRole('button',{name:'grid 3-6-3',exact:true}).click();
 await page.getByRole('button',{name:'انتشار',exact:true}).click();
 await page.waitForFunction(()=>document.querySelector('.studio-status')?.textContent.includes('انجام شد'));
 const all=[];const walk=nodes=>nodes.forEach(n=>{all.push(n);walk(n.children)});walk(records[1].draft.nodes);
 assert.ok(all.some(n=>n.type==='slider'&&n.props.itemsData?.some(i=>i.title==='اسلاید مستقل آزمایشی')));
 assert.ok(all.some(n=>n.type==='social'&&n.props.itemsData?.some(i=>i.title==='شبکه مستقل'&&i.url==='https://t.me/example')));
 assert.ok(all.some(n=>n.type==='row'&&n.style.display==='grid'&&n.children.length===3));
 console.log('REPEATERS add/edit/duplicate/reorder/delete, live preview, social link, layout & publish PASS');
 await page.getByRole('button',{name:'⚙ سایت'}).click();await page.getByText('کتابخانه‌های محلی (30)').waitFor();console.log('LIBRARY settings PASS');
 assert.deepEqual(errors,[]);console.log('BROWSER PASS');
}finally{await browser?.close();server.close()}
