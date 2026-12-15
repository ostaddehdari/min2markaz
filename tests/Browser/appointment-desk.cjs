// Local UI interaction checks with the real rendered Blade and DayPilot assets.
// First run tests/smoke/appointment-desk.php with ENSHA_SMOKE_OUTPUT pointing to a temporary directory.
const fs=require('fs'),path=require('path'),http=require('http'),assert=require('assert');
const {chromium}=require('playwright');
const base=path.resolve(__dirname,'../..'),out=process.env.ENSHA_SMOKE_OUTPUT||'/tmp/ensha-desk-smoke';
const fixture=JSON.parse(fs.readFileSync(path.join(out,'desk-fixture.json'))),pageHtml=fs.readFileSync(path.join(out,'calendar.html'),'utf8');
let context=structuredClone(fixture.desk),posts=[],paymentAttempts=new Map(),simulateLostPayment=false,hideSavedEvent=false;
context.finance.register=null;context.finance.payments=[];context.finance.paid=0;context.finance.balance=context.finance.final;context.tests.assignments=[];
const read=req=>new Promise(resolve=>{let s='';req.on('data',c=>s+=c);req.on('end',()=>{try{resolve(JSON.parse(s||'{}'));}catch{resolve({});}});});
const json=(res,d,status=200)=>{res.writeHead(status,{'Content-Type':'application/json'});res.end(JSON.stringify(d));};
const server=http.createServer(async(req,res)=>{
 const url=new URL(req.url,'http://localhost'),p=url.pathname;
 if(req.method!=='GET')posts.push({path:p,body:await read(req)});
 const body=posts.at(-1)?.body||{};
 if(p==='/appointments/calendar'){res.setHeader('Content-Type','text/html');return res.end(pageHtml.replaceAll('http://localhost',`http://127.0.0.1:${server.address().port}`));}
 if(p.endsWith('/api/resources'))return json(res,[{id:fixture.base.counselor_id,name:'مشاور نمونه',hours:'۹ تا ۱۲'}]);
 if(p.endsWith('/api/events')&&req.method==='GET'){if(hideSavedEvent)return json(res,[]);const date=url.searchParams.get('start').slice(0,10);return json(res,[{...fixture.event,start:`${date}T09:00:00`,end:`${date}T09:45:00`}]);}
 if(p.endsWith('/api/availability')){const d=url.searchParams.get('start').slice(0,10);return json(res,{resources:[{counselor_id:fixture.base.counselor_id,windows:[{start:`${d}T09:00:00`,end:`${d}T12:00:00`}]}]});}
 if(p.endsWith('/availability/check'))return json(res,{bookable:true});
 if(p.endsWith('/draft-quote'))return json(res,{quote:{final_price:675000},currency:'IRR'});
 if(p.match(/\/api\/desk\/\d+$/))return json(res,context);
 if(p.match(/\/api\/clients\/\d+$/))return json(res,context);
 if(p.endsWith('/clients/search'))return json(res,[{id:fixture.client,text:'نگار نمونه · CL-DESK',profile_state:'minimal'}]);
 if(p.endsWith('/api/events')&&req.method==='POST'){hideSavedEvent=true;return json(res,fixture.event,201);}
 if(p.endsWith('/cash-register/open')){context.finance.register={id:'register-1',number:'CS-001'};return json(res,{message:'صندوق باز شد.'});}
 if(p.endsWith('/payments')&&req.method==='POST'){
   if(paymentAttempts.has(body.idempotency_key))return json(res,paymentAttempts.get(body.idempotency_key));
   context.finance.paid+=body.amount;context.finance.balance-=body.amount;
   const receipt={number:'RC-001',snapshot:{client:'نگار نمونه',amount:body.amount,balance_after:context.finance.balance,method:body.method,reference_number:body.reference_number,currency:context.finance.currency}};
   const result={message:'دریافت ثبت شد.',payment:{id:'PAY-1',receipt},balance:context.finance.balance};paymentAttempts.set(body.idempotency_key,result);context.finance.payments.unshift({id:'PAY-1',number:'TRX-1',kind:'payment',signed_amount:body.amount,method:body.method,receipt,occurred_at:new Date().toISOString()});
   if(simulateLostPayment){simulateLostPayment=false;res.destroy();return;}return json(res,result);
 }
 if(p.endsWith('/profile')&&req.method==='PUT'){context.client={...context.client,...body,name:body.first_name+' '+body.last_name,revision:'b'.repeat(64)};return json(res,{client:context.client,message:'پروفایل ذخیره شد.'});}
 if(p.endsWith('/tests')&&req.method==='POST'){context.tests.assignments.push({id:'ASS-1',assessment_id:body.assessment_id,title:'آزمون نمونه',active:true,status:'not_started',version:1});return json(res,{message:'آزمون فعال شد.'});}
 const file=path.join(base,'public',p);if(!file.startsWith(path.join(base,'public')+'/')){res.writeHead(403);return res.end();}
 if(fs.existsSync(file)&&fs.statSync(file).isFile()){
  res.setHeader('Content-Type',({'.js':'text/javascript','.css':'text/css','.woff2':'font/woff2','.svg':'image/svg+xml','.png':'image/png'})[path.extname(file)]||'application/octet-stream');
  let data=fs.readFileSync(file);if(p==='/js/stage06-scheduler.js')data=Buffer.from(`const OriginalCalendar=DayPilot.Calendar;DayPilot.Calendar=function(...args){const c=new OriginalCalendar(...args);window.__calendar=c;return c;};\n`+data);return res.end(data);
 }
 res.writeHead(404);res.end('Not found');
});
(async()=>{
 await new Promise(r=>server.listen(0,'127.0.0.1',r));
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM_EXECUTABLE||'/tmp/chromium',headless:true,args:['--no-sandbox','--disable-dev-shm-usage','--disable-gpu','--no-zygote','--single-process']});
 const page=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 const target=`http://127.0.0.1:${server.address().port}/appointments/calendar`;await page.goto(target);await page.waitForFunction(()=>window.__calendar&&document.querySelector('[data-loading]').hidden);
 assert.equal(await page.locator('[data-error]').textContent(),'');
 await page.locator('.calendar_default_event').first().click();await page.locator('[data-desk-title]').filter({hasText:'نگار'}).waitFor();
 const desk=page.locator('[data-appointment-desk]');assert.equal(await desk.locator('[role=tab]').count(),4);
 await desk.locator('[data-desk-tab=profile]').click();await desk.locator('[data-profile-form] input[name=first_name]').fill('پیش‌نویس');
 await desk.locator('[data-desk-tab=tests]').click();await desk.locator('[data-desk-tab=profile]').click();assert.equal(await desk.locator('[data-profile-form] input[name=first_name]').inputValue(),'پیش‌نویس');
 await desk.locator('[data-profile-form] button[value=draft]').click();await desk.locator('[data-desk-feedback]').filter({hasText:'پروفایل ذخیره'}).waitFor();assert.equal(page.url(),target);
 await desk.locator('[data-desk-tab=tests]').click();await desk.locator('[data-test-form] select').selectOption('test:'+String(context.tests.available[0].id));await desk.locator('[data-test-form] button[type=submit]').click();await desk.locator('.desk-history .desk-badge').filter({hasText:'شروع نشده'}).waitFor();assert.equal(page.url(),target);
 await desk.locator('[data-desk-tab=payment]').click();await desk.locator('[data-register-form] button').click();await desk.locator('[data-payment-form]').waitFor();await desk.locator('[data-payment-form] input[name=amount]').fill('100000');
 let drop=true;await page.route('**/finance/appointments/*/payments',async route=>{if(drop){drop=false;await route.fetch();await route.abort('failed');}else await route.continue();});await desk.locator('[data-payment-form] button[type=submit]').click();await desk.locator('[data-payment-form] button[type=submit]').filter({hasText:'بررسی'}).waitFor();assert(await desk.locator('[data-payment-form] input[name=amount]').isDisabled());
 await desk.locator('[data-payment-form] button[type=submit]').click();await desk.locator('[data-last-receipt]').waitFor();assert.equal(paymentAttempts.size,1);assert.equal(posts.filter(x=>x.path.endsWith('/payments')).length,2);assert.equal(page.url(),target);await desk.locator('[data-last-receipt]').click();assert((await desk.locator('[data-receipt-preview]').textContent()).includes('نگار نمونه'));
 await page.screenshot({path:path.join(out,'desk-desktop.png')});
 await page.setViewportSize({width:390,height:844});await page.screenshot({path:path.join(out,'desk-mobile.png')});
 assert(await page.evaluate(()=>document.querySelector('.desk-panel').scrollWidth<=window.innerWidth));
 for(const name of ['profile','tests','appointment','payment']){await desk.locator(`[data-desk-tab=${name}]`).click();assert(await page.evaluate(()=>document.querySelector('.desk-content').scrollWidth<=document.querySelector('.desk-content').clientWidth+1),`mobile overflow ${name}`);}
 console.log('PASS payment/profile/test/receipt/mobile paths');await page.keyboard.press('Escape');await desk.waitFor({state:'hidden'});assert.equal(page.url(),target);
 // New appointment stays in the same workspace and lands on payment after booking.
 await page.setViewportSize({width:1440,height:1000});
 await page.waitForFunction(()=>document.querySelector('[data-loading]').hidden);await page.evaluate(()=>{const d=window.__calendar.startDate.toString().slice(0,10);window.__calendar.onTimeRangeSelected({start:new DayPilot.Date(`${d}T10:00:00`),end:new DayPilot.Date(`${d}T10:45:00`),resource:window.__calendar.columns.list[0].id});});
 await desk.waitFor({state:'visible'});await desk.locator('[data-booking] [name=topic_id]').selectOption(String(fixture.base.topic_id));await desk.locator('[data-booking] [name=first_name]').fill('سارا');await desk.locator('[data-booking] [name=last_name]').fill('نمونه');await desk.locator('[data-booking] button[type=submit]:not([disabled])').waitFor();await desk.locator('[data-booking] button[type=submit]').click();await desk.locator('[data-desk-tab=payment][aria-selected=true]').waitFor();assert.equal(page.url(),target);
 assert.deepEqual(errors,[]);console.log('PASS four tabs, profile draft/save, test activation, register/payment, lost response retry, receipt, mobile 390px, booking continuation, no navigation; real DayPilot and Blade');
 await browser.close();server.close();
})().catch(e=>{console.error(e);server.close();process.exit(1);});
