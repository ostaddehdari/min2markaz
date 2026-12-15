const fs=require('fs'),path=require('path'),vm=require('vm'),assert=require('assert');
const base=path.resolve(__dirname,'../..'),engine=require(path.join(base,'public/js/calendar-availability.js'));
const fixture=[{counselor_id:17,windows:[{start:'2026-10-15T09:00:00',end:'2026-10-15T12:00:00'},{start:'2026-10-15T14:00:00',end:'2026-10-15T17:00:00'}]},{counselor_id:18,windows:[]}];
assert(engine.windowFor(fixture,17,'2026-10-15T09:00:00','2026-10-15T12:00:00'));
assert(!engine.windowFor(fixture,17,'2026-10-15T08:45:00','2026-10-15T09:15:00'));
assert(!engine.windowFor(fixture,17,'2026-10-15T11:45:00','2026-10-15T12:30:00'));
assert(!engine.windowFor(fixture,17,'2026-10-15T11:45:00','2026-10-15T14:30:00'));
assert(!engine.windowFor(fixture,18,'2026-10-15T09:00:00','2026-10-15T09:15:00'));
assert(!engine.first(fixture,'2026-10-16',17));
console.log('PASS complete ranges, exact closing boundary, split shifts and counselors without hours');
class E{
 constructor(value=''){this.value=value;this.dataset={};this.textContent='';this.hidden=true;this.children=[];this.handlers={};this.options=[{value:''}];this.selectedOptions=[{dataset:{timezone:'Europe/London'}}];this.classList={add(){}};}
 append(e){this.children.push(e)}replaceChildren(){this.children=[]}setAttribute(){}addEventListener(k,f){(this.handlers[k]??=[]).push(f)}fire(k){(this.handlers[k]||[]).forEach(f=>f({target:this}));}querySelector(s){return this.map?.[s]||null;}querySelectorAll(){return []}
}
const tick=()=>new Promise(r=>setTimeout(r,30));
(async()=>{
const map={};for(const key of ['[data-error]','[data-loading]','[data-view]','[data-title]','[data-timezone-label]','[data-month-grid]','[data-month-title]','[data-month-prev]','[data-month-next]','[data-clear-filters]','[data-prev]','[data-next]','[data-today]','#stage06-daypilot','#stage06-month'])map[key]=new E();
const filters=['branch_id','counselor_id','topic_id','status','mode'].map(name=>Object.assign(new E(),{name}));filters[0].options=[{value:''},{value:'1'}];filters[1].options=[{value:''},{value:'17'},{value:'18'}];
for(const f of filters){map[`[name=${f.name}][data-calendar-filter]`]=f;map[`[data-calendar-filter][name="${f.name}"]`]=f;}
const root=new E();root.dataset={manage:'1',preferenceKey:'secretary.1',defaultBranch:'1',resources:'/resources',events:'/events',availability:'/availability',check:'/check',save:'/save',timezone:'Europe/London'};root.querySelector=s=>map[s]||null;root.querySelectorAll=s=>s==='[data-calendar-filter]'?filters:[];
const form=new E(),editForm=new E(),drawer=new E(),editDrawer=new E();
const initial={branch_id:'1',counselor_id:'17',topic_id:'2',mode:'phone',duration_minutes:'45',client_id:'123',appointment_date:'',start_time:'',first_name:'علی',last_name:'محمدی',phone:'',national_id:'',notes:''};
form.elements=Object.fromEntries(Object.entries(initial).map(([k,v])=>[k,new E(v)]));form.reset=()=>{for(const [k,v]of Object.entries(initial))form.elements[k].value=v;};form.map={'[type=submit]':new E()};editForm.elements=Object.fromEntries(['branch_id','counselor_id','appointment_date','start_time','duration_minutes'].map(k=>[k,new E()]));editForm.map={'[type=submit]':new E()};
drawer.map={'[data-booking]':form,'[data-branch]':form.elements.branch_id,'[data-counselor]':form.elements.counselor_id};for(const k of ['data-results','data-client-label','data-drawer-error','data-create-date','data-search'])drawer.map[`[${k}]`]=new E();editDrawer.map={'[data-edit-booking]':editForm};
let calendar,month,requests=[],availabilityFailure=false,lastDate='';
class Calendar{constructor(id,opts){this.options=opts;calendar=this;}init(){}update(v={}){this.last=v;}clearSelection(){this.cleared=true;}}
class Month{constructor(id,opts){this.options=opts;month=this;}init(){}update(v={}){this.last=v;}}
function response(body,ok=true){return{ok,status:ok?200:422,headers:{get:()=> 'application/json'},json:async()=>body};}
const ctx={document:{querySelector:s=>s==='#stage06-scheduler'?root:s==='[data-drawer]'?drawer:s==='[data-edit-drawer]'?editDrawer:null,createElement:()=>new E()},window:{DayPilot:{Calendar,Month},EnshaCalendarAvailability:engine},DayPilot:{Calendar,Month},Date,Intl,Map,URLSearchParams,console:{error(){}},localStorage:{getItem:()=>null,setItem(){}},location:{href:''},setTimeout:(f,t)=>setTimeout(f,Math.min(t,5)),clearTimeout,
 fetch:async(url,options={})=>{requests.push({url,options});if(url==='/check'){const b=JSON.parse(options.body),end=Number(b.start_time.slice(0,2))*60+Number(b.start_time.slice(3))+Number(b.duration_minutes),ok=end<=720;return response(ok?{bookable:true}:{errors:{slot_id:['بازه خارج از ساعت کاری است']}},ok);}if(url==='/save')return response({id:1});if(url.startsWith('/resources'))return response([{id:17,name:'مشاور یک',hours:'9–12'},{id:18,name:'بدون شیفت',hours:''}]);if(url.startsWith('/events'))return response([]);if(url.startsWith('/availability')){if(availabilityFailure)return response({message:'availability failed'},false);const u=new URL(url,'https://test.invalid'),date=u.searchParams.get('start');lastDate=date;return response({resources:fixture.map(r=>({...r,windows:r.windows.map(w=>({start:date+w.start.slice(10),end:date+w.end.slice(10)}))}))});}throw Error('Unexpected request: '+url);},FormData:class{constructor(form){this.data=Object.fromEntries(Object.entries(form.elements).map(([k,e])=>[k,e.value]));}}};
vm.runInNewContext(fs.readFileSync(path.join(base,'public/js/stage06-scheduler.js'),'utf8'),ctx);await tick();
assert.equal(map['[data-error]'].textContent,'');assert(requests.some(r=>r.url.includes('/availability')&&r.url.includes('branch_id=1')));
const time=(h,m=0)=>({toString:()=>`${lastDate}T${String(h).padStart(2,'0')}:${String(m).padStart(2,'0')}:00`});
const paint=(h,m,endH,endM,resource=17)=>{const cell={resource,start:time(h,m),end:time(endH,endM),properties:{}};calendar.options.onBeforeCellRender({cell});return cell.properties;};
assert.equal(paint(8,0,8,15).backColor,'#475569');assert.equal(paint(8,0,8,15).disabled,true);assert.equal(paint(9,0,9,15).disabled,false);assert.equal(paint(9,0,9,15,18).disabled,true);
calendar.options.onTimeRangeSelected({resource:17,start:time(8),end:time(8,15)});assert(drawer.hidden);assert(calendar.cleared);assert(!requests.some(r=>r.url==='/check'));
console.log('PASS unavailable cells are dark, disabled and cannot open booking');
calendar.options.onTimeRangeSelected({resource:17,start:time(11,45),end:time(12)});await tick();assert(!drawer.hidden);assert.equal(form.elements.duration_minutes.value,'15');assert.equal(form.map['[type=submit]'].disabled,false);
form.elements.duration_minutes.value='30';form.elements.duration_minutes.fire('change');assert(form.map['[type=submit]'].disabled);await tick();assert(form.map['[type=submit]'].disabled);assert(drawer.map['[data-drawer-error]'].textContent.includes('خارج'));
await form.onsubmit({preventDefault(){}});assert(!requests.some(r=>r.url==='/save'));
console.log('PASS final partial slot is shortened; crossing closing time disables submit and cannot post a booking');
form.elements.duration_minutes.value='15';form.elements.duration_minutes.fire('change');await tick();form.elements.client_id.value='123';await form.onsubmit({preventDefault(){}});assert(requests.some(r=>r.url==='/save'));drawer.hidden=true;
availabilityFailure=true;filters[4].value='phone';filters[4].onchange();await tick();assert.equal(paint(9,0,9,15).disabled,true);calendar.options.onTimeRangeSelected({resource:17,start:time(9),end:time(9,15)});assert(drawer.hidden);
console.log('PASS allowed booking still works and failed availability refresh blocks all new selections');
})().catch(e=>{console.error(e);process.exitCode=1;});
