import assert from 'node:assert/strict';
import {createServer} from 'node:http';
import {readFileSync} from 'node:fs';
import {join} from 'node:path';
import {chromium} from 'playwright';
import serverChromium from '@sparticuz/chromium';
const root=join(process.cwd(),'public/mind2-build'),manifest=JSON.parse(readFileSync(join(root,'manifest.json'))),entry=manifest['resources/mind2-builder/frontend/main.jsx'];
const assets=Object.values(manifest).flatMap(x=>[x.file,...(x.css??[])]),styles=[...entry.css,...entry.imports.flatMap(i=>manifest[i].css??[])];
const user={id:3,name:'مشاور نمونه',title:'متخصص',specialty:'خانواده',bio:'معرفی',topics:[{id:2,name:'خدمت خانواده'}],modes:['phone']},slot={id:5,start:'2027-01-01T10:00:00+03:30',end:'2027-01-01T10:45:00+03:30',amount:500000,currency:'IRR'},receipt={id:'booking',status:'paid',appointmentStatus:'confirmed',mode:'phone',start:slot.start,end:slot.end,number:'TEST',branch:'شعبه',phone:'07112345678',counselor:user.name,amount:500000,currency:'IRR',reference:'123'};
const requests=[];const base='/sites/sample';const server=createServer(async(req,res)=>{
 const p=new URL(req.url,'http://localhost').pathname,json=d=>{res.setHeader('Content-Type','application/json');res.end(JSON.stringify(d));};
 if(p.startsWith('/mind2-build/assets/')){const f=p.slice(13);if(!assets.includes(f)){res.statusCode=404;return res.end();}res.setHeader('Content-Type',f.endsWith('.js')?'text/javascript':'text/css');return res.end(readFileSync(join(root,f)));}
 if(p==='/catalog')return json({site:{title:'مرکز نمونه'},categories:[{id:1,name:'دسته خانواده',topics:[{id:2,name:'خدمت خانواده',minutes:45,basePrice:500000,modes:['phone']}]}],branches:[{id:1,name:'شعبه'}],counselors:[user],assessments:[{id:'a',title:'آزمون نمونه',price:10000,currency:'IRR'}]});
 if(p==='/session')return json({authenticated:true,name:'کاربر'});
 if(p===base+'/data/counselors')return json({data:[user],page:1,lastPage:2});
 if(p===base+'/data/counselors/3')return json(user);
 if(p===base+'/booking/slots')return json({data:[slot]});
 if(p===base+'/booking/hold'){let body='';for await(const chunk of req)body+=chunk;requests.push(JSON.parse(body));return json({...receipt,status:'pending',appointmentStatus:'pending',reference:null});}
 if(p===base+'/booking/booking/receipt')return json(receipt);
 if(p.startsWith(base)){res.setHeader('Content-Type','text/html; charset=utf-8');return res.end(`<!doctype html><html lang="fa" dir="rtl"><head><meta name="viewport" content="width=device-width,initial-scale=1">${styles.map(c=>'<link rel="stylesheet" href="/mind2-build/'+c+'">').join('')}</head><body><div id="mind2-site" data-title="مرکز نمونه" data-base="${base}" data-catalog="/catalog" data-session="/session" data-login="/login"></div><script type="module" src="/mind2-build/${entry.file}"></script></body></html>`);}
 res.statusCode=404;res.end();
});
await new Promise(r=>server.listen(0,'127.0.0.1',r));let browser;
try{
 browser=await chromium.launch({headless:true,executablePath:await serverChromium.executablePath(),args:serverChromium.args});
 const address='http://127.0.0.1:'+server.address().port,page=await browser.newPage({viewport:{width:390,height:844}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto(address+base);await page.getByRole('heading',{name:'آزمون نمونه'}).waitFor();
 await page.getByRole('link',{name:'خدمات',exact:true}).click();await page.getByRole('link',{name:'خدمت خانواده'}).click();await page.getByRole('heading',{name:'خدمت خانواده'}).waitFor();
 await page.getByRole('link',{name:'مشاوران',exact:true}).click();await page.getByRole('heading',{name:'مشاور نمونه'}).waitFor();await page.getByRole('button',{name:'بعدی'}).click();await page.getByText('صفحه 2 از 2').waitFor();await page.getByRole('link',{name:'پروفایل مشاور'}).click();
 await page.getByRole('link',{name:'خدمت خانواده — رزرو'}).click();await page.getByLabel('شعبه').selectOption('1');await page.getByLabel('نوع مشاوره').selectOption('phone');await page.locator('.m2-public-filters select').nth(3).selectOption('3');await page.getByLabel('تاریخ شروع').fill('2027-01-01');
 await page.getByRole('button',{name:'جست‌وجوی ساعات آزاد'}).click();await page.getByRole('button',{name:'نگهداری این نوبت'}).click();await page.getByRole('button',{name:'پرداخت امن زرین‌پال'}).waitFor();assert.deepEqual(requests[0],{branch_id:1,topic_id:2,counselor_id:3,mode:'phone',slot_id:5});
 await page.goto(address+base+'/book?ensha_phone_receipt=booking');await page.getByRole('heading',{name:'نوبت تأیید شده'}).waitFor();assert.ok(await page.getByRole('link',{name:'07112345678'}).isVisible());assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 assert.deepEqual(errors,[]);console.log('Public browser PASS: live-data mock pages, counselor filter/pagination/profile, hold, same-user receipt and phone waiting screen; no bank action.');
}finally{await browser?.close();server.close();}
