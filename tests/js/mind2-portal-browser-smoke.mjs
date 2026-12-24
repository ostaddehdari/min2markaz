import assert from 'node:assert/strict';
import {createServer} from 'node:http';
import {readFileSync} from 'node:fs';
import {join} from 'node:path';
import {chromium} from 'playwright';
import serverChromium from '@sparticuz/chromium';
const root=join(process.cwd(),'public/mind2-build'),manifest=JSON.parse(readFileSync(join(root,'manifest.json'))),entry=manifest['resources/mind2-builder/frontend/main.jsx'],styles=[...entry.css,...entry.imports.flatMap(i=>manifest[i].css??[])],assets=Object.values(manifest).flatMap(x=>[x.file,...(x.css??[])]);
const base='/sites/sample',id='11111111-1111-4111-8111-111111111111',quiz={id,title:'آزمون نمونه',kind:'test',category_path:'نمونه',description:'توضیحات',price:0,currency:'IRR'},question={id:'q1',type:'single_choice',prompt:'سؤال نمایشی',required:true,settings:{},options:[{value:'yes',label:'بله'},{value:'no',label:'خیر'}]},sent=[];
let answers={};
const server=createServer(async(req,res)=>{
 const p=new URL(req.url,'http://localhost').pathname,json=d=>{res.setHeader('Content-Type','application/json');res.end(JSON.stringify(d))};
 if(p.startsWith('/mind2-build/assets/')){const f=p.slice(13);if(!assets.includes(f)){res.statusCode=404;return res.end()}res.setHeader('Content-Type',f.endsWith('.js')?'text/javascript':'text/css');return res.end(readFileSync(join(root,f)))}
 if(req.method==='POST'){let body='';for await(const c of req)body+=c;sent.push({p,body:JSON.parse(body),csrf:req.headers['x-csrf-token']});}
 if(p==='/catalog')return json({site:{title:'مرکز نمونه'},categories:[],branches:[],assessments:[]});
 if(p==='/session')return json({authenticated:true,name:'مراجع'});
 if(p===base+'/account/data')return json({profile:{name:'مراجع',phone:'09120000000'},appointments:[],tests:[{id,title:quiz.title,status:'not_started'}],payments:[],reports:[],credits:[],notices:[],messages:[]});
 if(p===base+'/data/shop')return json({data:[quiz],categories:['نمونه'],demo:false});
 if(p===base+'/data/shop/'+id)return json(quiz);
 if(p===base+'/shop/checkout')return json({id,status:'paid',amount:0,currency:'IRR',items:[quiz]});
 if(p===base+'/account/tests/'+id+'/data')return json({assessment:quiz,can_take:true,status:'not_started',sections:[{title:'بخش',questions:[{...question,answer:answers.q1??[]}]}]});
 if(p===base+'/account/tests/'+id+'/save'){Object.assign(answers,sent.at(-1).body.answers);return json({status:'in_progress'})}
 if(p===base+'/account/tests/'+id+'/submit')return json({status:'submitted'});
 if(p.startsWith(base)){res.setHeader('Content-Type','text/html; charset=utf-8');return res.end(`<!doctype html><html lang="fa" dir="rtl"><head><meta name="csrf-token" content="test-csrf"><meta name="viewport" content="width=device-width,initial-scale=1">${styles.map(c=>'<link rel="stylesheet" href="/mind2-build/'+c+'">').join('')}</head><body><div id="mind2-site" data-title="مرکز نمونه" data-base="${base}" data-catalog="/catalog" data-session="/session" data-login="/login"></div><script type="module" src="/mind2-build/${entry.file}"></script></body></html>`)}
 res.statusCode=404;res.end();
});
await new Promise(r=>server.listen(0,'127.0.0.1',r));let browser;
try{
 browser=await chromium.launch({headless:true,executablePath:await serverChromium.executablePath(),args:serverChromium.args});
 const address='http://127.0.0.1:'+server.address().port,page=await browser.newPage({viewport:{width:390,height:844}}),errors=[];page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.accept());
 await page.goto(address+base+'/shop');await page.getByRole('heading',{name:'فروشگاه آزمون‌ها'}).waitFor();await page.getByLabel('افزودن به سبد').check();await page.getByRole('button',{name:'تسویه‌حساب'}).click();await page.getByRole('heading',{name:'پرداخت شده'}).waitFor();assert.deepEqual(sent[0].body.items,[id]);assert.equal(sent[0].csrf,'test-csrf');
 await page.goto(address+base+'/account');await page.getByRole('heading',{name:'سلام، مراجع'}).waitFor();await page.getByRole('link',{name:'مشاهده آزمون'}).click();await page.getByLabel('بله',{exact:true}).check();await page.getByRole('button',{name:'ذخیره موقت'}).click();await page.getByText('ثبت شد.',{exact:true}).waitFor();assert.deepEqual(answers.q1,['yes']);
 await page.reload();await page.getByLabel('بله',{exact:true}).waitFor();assert.equal(await page.getByLabel('بله',{exact:true}).isChecked(),true);await page.getByRole('button',{name:'ثبت نهایی آزمون'}).click();await page.getByText('آزمون ثبت نهایی شده است.').waitFor();
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);assert.deepEqual(errors,[]);console.log('Native portal browser PASS: cart, checkout, CSRF, dashboard, answer draft/reload, final submission, RTL mobile.');
}finally{await browser?.close();server.close()}
