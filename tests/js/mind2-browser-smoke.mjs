import assert from 'node:assert/strict';
import {createServer} from 'node:http';
import {readFileSync} from 'node:fs';
import {join} from 'node:path';
import {createRequire} from 'node:module';
const require=createRequire(import.meta.url);
const {chromium}=require('playwright');
const serverChromium=(await import('@sparticuz/chromium')).default;
const base=join(process.cwd(),'public/mind2-build');
const manifest=JSON.parse(readFileSync(join(base,'manifest.json'),'utf8'));
const entry=manifest['resources/mind2-builder/frontend/main.jsx'];
const files=Object.values(manifest).flatMap(x=>[x.file,...(x.css??[])]);
const styles=[...new Set([...entry.css,...(entry.imports??[]).flatMap(k=>manifest[k].css??[])])];
let failOnce=true;
const server=createServer((req,res)=>{
 const url=new URL(req.url,'http://localhost');
 if(url.pathname==='/catalog'){
   res.setHeader('Content-Type','application/json');
   if(failOnce){failOnce=false;res.statusCode=503;return res.end('{}');}
   return res.end(JSON.stringify({site:{title:'مرکز نمونه',description:'معرفی مرکز',primaryColor:'#125f5b'},categories:[{id:1,name:'مشاوره خانواده',topics:[{id:2,name:'آموزش خانواده'}]}]}));
 }
 if(url.pathname==='/session'){res.setHeader('Content-Type','application/json');return res.end(JSON.stringify({authenticated:false}));}
 if(url.pathname.startsWith('/mind2-build/assets/')){
   const file=url.pathname.slice('/mind2-build/'.length);
   if(!files.includes(file)){res.statusCode=404;return res.end();}
   res.setHeader('Content-Type',file.endsWith('.js')?'text/javascript':'text/css');return res.end(readFileSync(join(base,file)));
 }
 if(['/sites/sample','/sites/sample/about'].includes(url.pathname)){
   res.setHeader('Content-Type','text/html; charset=utf-8');
   return res.end(`<!doctype html><html lang="fa" dir="rtl"><head><meta name="viewport" content="width=device-width,initial-scale=1">${styles.map(c=>'<link rel="stylesheet" href="/mind2-build/'+c+'">').join('')}</head><body><div id="mind2-site" data-title="مرکز نمونه" data-base="/sites/sample" data-catalog="/catalog" data-session="/session" data-login="/login"></div><script type="module" src="/mind2-build/${entry.file}"></script></body></html>`);
 }
 res.statusCode=404;res.end();
});
await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));let browser;
try{
 browser=await chromium.launch({headless:true,executablePath:process.env.CHROMIUM_PATH||await serverChromium.executablePath(),args:serverChromium.args});
 const page=await browser.newPage({viewport:{width:390,height:844}});
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 const address='http://127.0.0.1:'+server.address().port;
 await page.goto(address+'/sites/sample');
 await page.getByRole('alert').waitFor();
 await page.getByRole('button',{name:'تلاش مجدد'}).click();
 await page.getByRole('heading',{name:'مشاوره خانواده'}).waitFor();
 assert.equal(await page.locator('html').getAttribute('dir'),'rtl');
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),true);
 await page.getByRole('link',{name:'درباره مرکز'}).click();
 await page.getByRole('heading',{name:'درباره مرکز نمونه'}).waitFor();
 assert.ok(page.url().endsWith('/sites/sample/about'));
 await page.reload();await page.getByRole('heading',{name:'درباره مرکز نمونه'}).waitFor();
 await page.setViewportSize({width:1440,height:900});
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),true);
 assert.deepEqual(errors,[]);
 console.log('Browser smoke PASS: mobile/desktop RTL, catalogue, 503/retry, about navigation/reload, no page errors');
}finally{await browser?.close();server.close();}
