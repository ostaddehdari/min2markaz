(() => {
  const root = document.querySelector('#stage06-scheduler');
  if (!root) return;
  const $ = (selector, scope = root) => scope?.querySelector(selector);
  const drawer = document.querySelector('[data-drawer]');
  const form = $('[data-booking]', drawer);
  const editDrawer = document.querySelector('[data-edit-drawer]');
  const editForm = $('[data-edit-booking]', editDrawer);
  const error = $('[data-error]');
  const loading = $('[data-loading]');
  const readonly = root.dataset.readonly === '1';
  const availabilityEngine=window.EnshaCalendarAvailability;
  function startupError(code, message, details) {
    if (error) {error.textContent=message;error.dataset.calendarFailure=code;}
    if (loading) loading.hidden=true;
    root.dataset.calendarState='failed';
    console.error('[Ensha Calendar] '+code, details);
  }
  const DayPilot=window.DayPilot;
  if (!DayPilot?.Calendar || !DayPilot?.Month) {
    startupError('library-missing','دریافت فایل تقویم انجام نشد. صفحه را تازه کنید؛ در صورت تکرار به مسئول مرکز اطلاع دهید.',{calendar:typeof DayPilot?.Calendar,month:typeof DayPilot?.Month});
    return;
  }
  if (!readonly && (!drawer || !form || !editDrawer || !editForm)) {
    startupError('booking-markup-missing','فرم تقویم ناقص بارگذاری شده است. صفحه را تازه کنید؛ در صورت تکرار به مسئول مرکز اطلاع دهید.',{drawer:!!drawer,form:!!form,editDrawer:!!editDrawer,editForm:!!editForm});
    return;
  }
  try {
  const state = {date: new Date(), month: new Date(), view: 'day', availability:[], availabilityReady:readonly, requestId:0, resources: [], events: new Map(), start: null, counselor: null, filters:{branch_id:'',counselor_id:'',topic_id:'',status:'',mode:''}};
  const preferenceKey='ensha.calendar.filters.'+root.dataset.preferenceKey;
  const persistFilters=()=>{try{localStorage.setItem(preferenceKey,JSON.stringify({filters:state.filters,view:state.view}));}catch{}};
  try{const saved=JSON.parse(localStorage.getItem(preferenceKey)||'{}');root.querySelectorAll('[data-calendar-filter]').forEach(select=>{const value=String(saved.filters?.[select.name]||'');if([...select.options].some(o=>o.value===value)){select.value=value;state.filters[select.name]=value;}});if((readonly?['day']:['day','week','month']).includes(saved.view)){state.view=saved.view;root.querySelector('[data-view]').value=saved.view;}}catch{}
  if(!readonly && !state.filters.branch_id && root.dataset.defaultBranch){state.filters.branch_id=String(root.dataset.defaultBranch);const branch=root.querySelector('[name=branch_id][data-calendar-filter]');if(branch)branch.value=state.filters.branch_id;}
  const safeText=value=>String(value ?? '').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  if (readonly) state.filters.counselor_id = '';
  const pad = value => String(value).padStart(2, '0');
  const ymd = date => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
  const local = iso => {const date = new Date(iso); return `${ymd(date)}T${pad(date.getHours())}:${pad(date.getMinutes())}:00`;};
  const longDate = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {weekday:'long', year:'numeric', month:'long', day:'numeric'});
  const persian = new Intl.DateTimeFormat('en-US-u-ca-persian-nu-latn', {year:'numeric', month:'numeric', day:'numeric'});
  const monthLabel = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {year:'numeric', month:'long'});
  const columnColors = ['#fffbea','#fff1f2','#eff6ff','#ecfdf5','#faf5ff','#fff7ed','#f0fdfa','#fdf2f8'];
  const colorIndex = value => [...String(value ?? '')].reduce((sum,char)=>sum+char.charCodeAt(0),0)%columnColors.length;
  const query = (url, params) => `${url}?${new URLSearchParams(params)}`;
  const parts = date => Object.fromEntries(persian.formatToParts(date).filter(p => ['year','month','day'].includes(p.type)).map(p => [p.type, Number(p.value)]));
  const jalaliLabel = value => longDate.format(new Date(`${value}T12:00:00`));
  const selectedTimezone = () => {
    const branch = $('[data-calendar-filter][name="branch_id"]');
    return branch?.selectedOptions[0]?.dataset.timezone || root.dataset.timezone || 'Asia/Tehran';
  };
  const refreshTimezone = () => { $('[data-timezone-label]').textContent = `منطقه زمانی: ${selectedTimezone()}`; };
  async function json(url, options = {}) {
    const response = await fetch(url, {
      ...options,
      headers: { ...options.headers, Accept: 'application/json' },
      credentials: 'same-origin',
      redirect: 'manual'
    });
    if (response.type === 'opaqueredirect' || response.status === 302 || response.status === 303) {
      throw new Error('درخواست به صفحهٔ دیگری هدایت شد. صفحه را تازه کنید و دوباره وارد حساب شوید.');
    }
    const contentType = response.headers.get('content-type') || '';
    if (!contentType.includes('application/json')) {
      throw new Error(`پاسخ سرور JSON نیست (HTTP ${response.status}). صفحه را تازه کنید؛ اگر تکرار شد، گزارش خطای سرور را بررسی کنید.`);
    }
    const value = await response.json();
    if (!response.ok) throw new Error(Object.values(value.errors || {}).flat().join(' ') || value.message || 'خطا در درخواست');
    return value;
  }
  function mini() {
    const grid = $('[data-month-grid]');
    grid.replaceChildren();
    $('[data-month-title]').textContent = monthLabel.format(state.month);
    ['ش','ی','د','س','چ','پ','ج'].forEach(day => {const head=document.createElement('span'); head.textContent=day; head.className='stage06-mini-weekday'; grid.append(head);});
    const target = parts(state.month);
    const first = new Date(state.month.getFullYear(), state.month.getMonth(), state.month.getDate());
    while (parts(first).day !== 1) first.setDate(first.getDate() - 1);
    const offset = (first.getDay() + 1) % 7;
    for (let i=0;i<offset;i++) grid.append(document.createElement('span'));
    for (let day = new Date(first), n=0; n<32 && parts(day).month===target.month && parts(day).year===target.year; n++, day.setDate(day.getDate()+1)) {
      const date = new Date(day); const button = document.createElement('button'); button.type='button';
      button.textContent = new Intl.NumberFormat('fa-IR').format(parts(date).day);
      button.setAttribute('aria-label',longDate.format(date));
      if (ymd(date)===ymd(state.date)) button.classList.add('selected');
      if (ymd(date)===ymd(new Date())) button.classList.add('today');
      button.onclick=()=>{state.date=date;state.month=new Date(date);load();}; grid.append(button);
    }
  }
  function shiftMonth(delta) {
    const previous = parts(state.month); const date = new Date(state.month);
    do {date.setDate(date.getDate() + delta);} while (parts(date).month === previous.month && parts(date).year === previous.year);
    state.month = date; mini();
  }
  $('[data-month-prev]').onclick=()=>shiftMonth(-1);
  $('[data-month-next]').onclick=()=>shiftMonth(1);
  async function persistMove(id,start,end,counselor,branch) {
    return json(`${root.dataset.move}/${id}`,{method:'PATCH',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':root.dataset.csrf},body:JSON.stringify({start,end,counselor_id:counselor,branch_id:branch})});
  }
  async function move(args,resize=false) {
    args.preventDefault(); if(root.dataset.manage!=='1') return;
    const counselor=args.newResource||args.e.data.resource;
    const branch=state.filters.branch_id||args.e.data.branchId;
    try {await persistMove(args.e.data.id,args.newStart.toString(),args.newEnd.toString(),counselor,branch);await load();}
    catch(e){await load();error.textContent=e.message;}
  }
  const selectedCounselor=resource=>(resource??state.filters.counselor_id)||(state.resources.length===1?state.resources[0].id:null);
  function allowedRange(start,end,resource){return readonly || (state.availabilityReady && !!availabilityEngine?.windowFor(state.availability,selectedCounselor(resource),start,end));}
  function rejectRange(){error.textContent='این بازه قابل رزرو نیست؛ ساعت کاری، مرخصی، تعطیلی و ظرفیت مشاور را بررسی کنید.';dp.clearSelection?.();}
  function selectTime(args){
    if(root.dataset.manage!=='1')return;
    const id=selectedCounselor(args.resource),start=args.start.toString(),end=args.end.toString();
    if(!allowedRange(start,end,id)){rejectRange();return;}
    open(start,id,end);
  }
  const dp = new DayPilot.Calendar('stage06-daypilot', {
    viewType:'Resources', startDate:ymd(state.date), locale:'fa-ir',
    // Calendar Lite accepts Full, BusinessHours, and BusinessHoursNoScroll.
    // BusinessHours keeps a fixed viewport with an internal time-grid scroll,
    // so counselor headers stay visible while browsing afternoon hours.
    heightSpec:'BusinessHours',
    dayBeginsHour:8, dayEndsHour:21, businessBeginsHour:8, businessEndsHour:16, cellDuration:15,
    onTimeRangeSelecting:args=>{args.allowed=allowedRange(args.start.toString(),args.end.toString(),args.resource);},
    onTimeRangeSelected:selectTime,
    onEventClick:args=>{if(root.dataset.manage==='1') openEdit(args.e.data.id);else if(args.e.data.url) location.href=args.e.data.url;},
    eventMoveHandling:root.dataset.manage==='1'?'Update':'Disabled',
    eventResizeHandling:root.dataset.manage==='1'?'Update':'Disabled',
    onEventMove:args=>move(args),
    onEventResize:args=>move(args,true),
    onBeforeCellRender:args=>{const key=state.view==='day'?(args.cell.resource??state.resources[args.cell.x]?.id):selectedCounselor(null);const color=columnColors[colorIndex(key)];if(readonly){if(args.cell.properties)args.cell.properties.backColor=color;else args.cell.backColor=color;}else availabilityEngine?.paint(args.cell,allowedRange(args.cell.start.toString(),args.cell.end.toString(),key),color);},
    onBeforeEventRender:args=>{args.data.backColor=args.data.topicColor; args.data.barColor=args.data.statusColor; args.data.fontColor='#111827';}
  });
  dp.init();
  const month = new DayPilot.Month('stage06-month', {
    locale:'fa-ir', weekStarts:6, eventMoveHandling:root.dataset.manage==='1'?'Update':'Disabled',
    onTimeRangeSelected:args=>{if(root.dataset.manage!=='1')return;const first=state.availabilityReady&&availabilityEngine?.first(state.availability,args.start.toString('yyyy-MM-dd'),state.filters.counselor_id||null);if(!first){rejectRange();return;}open(first.start,first.counselor_id);},
    onBeforeCellRender:args=>{if(!readonly)availabilityEngine?.paint(args.cell,state.availabilityReady&&!!availabilityEngine.first(state.availability,args.cell.start.toString('yyyy-MM-dd'),state.filters.counselor_id||null),'#ffffff');},
    onEventClick:args=>{if(root.dataset.manage==='1') openEdit(args.e.data.id);else if(args.e.data.url) location.href=args.e.data.url;},
    eventMoveHandling:root.dataset.manage==='1'?'Update':'Disabled',
    eventResizeHandling:root.dataset.manage==='1'?'Update':'Disabled',
    onEventMove:args=>move(args),
    onBeforeEventRender:args=>{args.data.backColor=args.data.topicColor;args.data.barColor=args.data.statusColor;args.data.fontColor='#111827';}
  });
  month.init();
  root.dataset.calendarState='ready';
  function range() {
    let start = new Date(state.date), end;
    if (state.view==='week') start.setDate(start.getDate()-((start.getDay()+1)%7));
    if (state.view==='month') start=new Date(state.date.getFullYear(),state.date.getMonth(),1);
    end = new Date(start); if(state.view==='month') end.setMonth(end.getMonth()+1); else end.setDate(end.getDate()+(state.view==='week'?7:1));
    return {start:ymd(start),end:ymd(end)};
  }
  async function load() {
    const requestId=++state.requestId;state.availabilityReady=readonly;state.availability=[];if(!readonly)dp.update();
    mini(); $('[data-title]').textContent=longDate.format(state.date); refreshTimezone(); error.textContent=''; loading.hidden=false;
    try {
      const r=range();
      if(!readonly && (!availabilityEngine || !root.dataset.availability))throw new Error('فایل‌های تقویم به‌روز نیستند؛ صفحه را با Ctrl+F5 تازه کنید.');
      const [resources, events, availability] = await Promise.all([
        json(query(root.dataset.resources,{date:ymd(state.date),branch_id:state.filters.branch_id})),
        json(query(root.dataset.events,{...r,...state.filters})),
        readonly?Promise.resolve(null):(state.filters.branch_id?json(query(root.dataset.availability,{...r,branch_id:state.filters.branch_id,counselor_id:state.filters.counselor_id,topic_id:state.filters.topic_id,mode:state.filters.mode})):Promise.resolve({resources:[]}))
      ]);
      if(requestId!==state.requestId)return;
      if(!readonly && !Array.isArray(availability?.resources))throw new Error('برنامه مجاز تقویم دریافت نشد.');
      state.availability=availability?.resources||[];state.availabilityReady=true;
      state.resources=resources;
      state.events=new Map(events.map(event=>[String(event.id),event]));
      const mapped=events.map(e=>({id:e.id,start:local(e.start),end:local(e.end),resource:String(e.resourceId),text:safeText(e.title),topicColor:e.color,statusColor:e.statusColor,url:e.url,branchId:e.branchId,toolTip:`${e.jalaliDate} · ${e.branch||'بدون شعبه'} · ${e.timezone}`}));
      const calendar=$('#stage06-daypilot'), monthElement=$('#stage06-month');
      if(state.view==='month') {calendar.hidden=true;monthElement.hidden=false;month.update({startDate:ymd(state.date),events:mapped});}
      else {monthElement.hidden=true;calendar.hidden=false;if (state.view==='day') dp.update({viewType:'Resources',startDate:ymd(state.date),columns:resources.filter(x=>!state.filters.counselor_id||String(x.id)===state.filters.counselor_id).map(x=>({id:String(x.id),name:safeText(`${x.name} · ${x.hours||'بدون شیفت'}`)})),events:mapped});else dp.update({viewType:'Week',startDate:ymd(state.date),events:mapped});}
      if(!readonly && state.view==='week'&&!selectedCounselor(null))error.textContent='برای نمایش ساعت‌های مجاز در نمای هفته، یک مشاور انتخاب کنید.';
      if(!readonly&&!state.filters.branch_id)error.textContent='برای مشاهده ساعت‌های مجاز، شعبه را انتخاب کنید.';
      if (!resources.length) error.textContent='مشاور فعالی برای این مرکز ثبت نشده است.';
    } catch(e) {if(requestId!==state.requestId)return;state.availabilityReady=readonly;state.availability=[];error.textContent=e.message;if(!readonly)dp.update();console.error('Ensha calendar:',e);}
    finally {if(requestId===state.requestId)loading.hidden=true;}
  }
  $('[data-view]').onchange=e=>{state.view=e.target.value;persistFilters();load();};
  root.querySelectorAll('[data-calendar-filter]').forEach(select=>select.onchange=()=>{state.filters[select.name]=select.value;persistFilters();load();});
  $('[data-clear-filters]').onclick=()=>{root.querySelectorAll('[data-calendar-filter]').forEach(s=>s.value='');state.filters={branch_id:readonly?'':String(root.dataset.defaultBranch||''),counselor_id:'',topic_id:'',status:'',mode:''};const branch=root.querySelector('[name=branch_id][data-calendar-filter]');if(branch)branch.value=state.filters.branch_id;persistFilters();load();};
  $('[data-prev]').onclick=()=>{if(state.view==='month')state.date.setMonth(state.date.getMonth()-1);else state.date.setDate(state.date.getDate()-(state.view==='week'?7:1));state.month=new Date(state.date);load();};
  $('[data-next]').onclick=()=>{if(state.view==='month')state.date.setMonth(state.date.getMonth()+1);else state.date.setDate(state.date.getDate()+(state.view==='week'?7:1));state.month=new Date(state.date);load();};
  $('[data-today]').onclick=()=>{state.date=new Date();state.month=new Date();load();};
  if (readonly) {load();return;}
  const desk=window.EnshaAppointmentDesk?.({root,drawer,form,editForm,refresh:load});
  let draftGeneration=0,draftTimer;
  function queueValidation(){draftGeneration++;clearTimeout(draftTimer);form.querySelector('[type=submit]').disabled=true;draftTimer=setTimeout(()=>validateDraft(),180);}
  async function validateDraft(){
    const generation=++draftGeneration,submit=form.querySelector('[type=submit]');submit.disabled=true;
    const fields=['branch_id','counselor_id','topic_id','appointment_date','start_time','duration_minutes','mode','client_id'];
    const body=Object.fromEntries(fields.map(k=>[k,form.elements[k].value]).filter(([k,v])=>v!==''));
    $('[data-drawer-error]',drawer).textContent='در حال بررسی امکان رزرو…';
    try{
      if(!root.dataset.check)throw new Error('صفحه تقویم را تازه کنید.');
      const result=await json(root.dataset.check,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':root.dataset.csrf},body:JSON.stringify(body)});
      if(generation!==draftGeneration)return false;
      const valid=result.bookable===true;submit.disabled=!valid;$('[data-drawer-error]',drawer).textContent=valid?'':'این بازه قابل رزرو نیست.';return valid;
    }catch(e){if(generation===draftGeneration)$('[data-drawer-error]',drawer).textContent=e.message;return false;}
  }
  function open(start,counselor=null,selectedEnd=null) {
    const selected = /^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})/.exec(start || "");
    if (!selected) {error.textContent="زمان انتخاب‌شده از تقویم معتبر نیست؛ دوباره کلیک کنید.";return;}
    const window=state.availabilityReady&&availabilityEngine?.windowFor(state.availability,counselor,start,selectedEnd||start.slice(0,16)+':01');
    if(!window){rejectRange();return;}
    state.start=start; state.counselor=counselor;
    searchGeneration++;clearTimeout(debounce);form.reset();form.elements.client_id.value='';drawer.hidden=false;
    $('[data-results]',drawer).replaceChildren();$('[data-client-label]',drawer).textContent='';$('[data-drawer-error]',drawer).textContent='';
    const branch=state.filters.branch_id;
    if(branch) $('[data-branch]',drawer).value=String(branch);
    if(counselor) $('[data-counselor]',drawer).value=String(counselor);
    form.elements.appointment_date.value = selected[1];
    form.elements.start_time.value = selected[2];
    if(state.filters.topic_id)form.elements.topic_id.value=state.filters.topic_id;
    if(state.filters.mode)form.elements.mode.value=state.filters.mode;
    const minutes=iso=>(Number(iso.slice(11,13))*60+Number(iso.slice(14,16)));
    const remaining=minutes(window.end)-minutes(start),chosen=selectedEnd?minutes(selectedEnd)-minutes(start):15;
    form.elements.duration_minutes.value=String(Math.min(chosen>15?chosen:45,Math.floor(remaining/15)*15,240));
    $('[data-create-date]',drawer).textContent=`${jalaliLabel(selected[1])}، ساعت ${selected[2]} · ${selectedTimezone()}`;
    queueValidation();desk?.newBooking();
  }
  drawer.querySelectorAll('[data-close]').forEach(button=>button.onclick=()=>{drawer.hidden=true;});
  editDrawer.querySelectorAll('[data-edit-close]').forEach(button=>button.onclick=()=>{editDrawer.hidden=true;});

  function openEdit(id,fallback=null) {
    const event=state.events.get(String(id))||fallback;
    if(!event) return;
    editForm.dataset.id=String(event.id);
    editForm.elements.branch_id.value=String(event.branchId||root.dataset.defaultBranch||'');
    editForm.elements.counselor_id.value=String(event.counselorId);
    editForm.elements.appointment_date.value=event.start.slice(0,10);
    editForm.elements.start_time.value=event.start.slice(11,16);
    editForm.elements.duration_minutes.value=event.durationMinutes;
    $('[data-edit-summary]',editDrawer).textContent=`${event.client||'مراجع'} · ${event.topic||'خدمت'} · ${event.branch||'بدون شعبه'}`;
    $('[data-edit-jalali]',editDrawer).textContent=`تاریخ شمسی: ${event.jalaliDate} · ${event.timezone}`;
    if($('[data-edit-details]',editDrawer))$('[data-edit-details]',editDrawer).href=event.url;
    $('[data-edit-error]',editDrawer).textContent='';
    editDrawer.hidden=false;desk?.appointment(event);
  }
  editForm.elements.appointment_date.onchange=e=>{$('[data-edit-jalali]',editDrawer).textContent=`تاریخ شمسی: ${jalaliLabel(e.target.value)}`;};
  editForm.onsubmit=async e=>{
    e.preventDefault();
    const date=editForm.elements.appointment_date.value;const time=editForm.elements.start_time.value;
    const duration=Number(editForm.elements.duration_minutes.value);const start=`${date}T${time}:00`;
    const endDate=new Date(`${start}`);endDate.setMinutes(endDate.getMinutes()+duration);
    if(ymd(endDate)!==date){$('[data-edit-error]',editDrawer).textContent='زمان پایان باید در همان روز باشد.';return;}
    const end=`${ymd(endDate)}T${pad(endDate.getHours())}:${pad(endDate.getMinutes())}:00`;
    const submit=editForm.querySelector('[type=submit]');submit.disabled=true;$('[data-edit-error]',editDrawer).textContent='';
    try{await persistMove(editForm.dataset.id,start,end,editForm.elements.counselor_id.value,editForm.elements.branch_id.value);if(!desk)editDrawer.hidden=true;await load();desk?.moved();}
    catch(err){$('[data-edit-error]',editDrawer).textContent=err.message;}
    finally{submit.disabled=false;}
  };

  ['branch_id','counselor_id','topic_id','duration_minutes','mode','client_id'].forEach(key=>form.elements[key].addEventListener('change',queueValidation));
  form.elements.duration_minutes.addEventListener('input',queueValidation);
  let debounce,searchGeneration=0;
  $('[data-search]',drawer).oninput=e=>{const searchId=++searchGeneration;clearTimeout(debounce);form.elements.client_id.value='';desk?.clearClient();$('[data-client-label]',drawer).textContent='';const q=e.target.value.trim();if(q.length<2){$('[data-results]',drawer).replaceChildren();return;}debounce=setTimeout(async()=>{
    try {const rows=await json(query(root.dataset.clients,{q}));if(searchId!==searchGeneration||drawer.hidden)return;const out=$('[data-results]',drawer);out.replaceChildren();out.className='stage06-suggestions';
      rows.forEach(row=>{const button=document.createElement('button');button.type='button';button.textContent=row.text+(row.profile_state==='minimal'?' · پرونده ناقص':'');
        button.onclick=()=>{form.elements.client_id.value=row.id;$('[data-search]',drawer).value=row.text;$('[data-client-label]',drawer).textContent=`مراجع انتخاب‌شده: ${row.text}`;out.replaceChildren();$('[data-drawer-error]',drawer).textContent='';queueValidation();desk?.client(row.id);};out.append(button);});
      if(!rows.length)out.textContent='مراجعی یافت نشد؛ مشخصات مراجع جدید را در همین فرم وارد کنید.';
    }catch(e){$('[data-drawer-error]',drawer).textContent=e.message;}},250);};
  ['first_name','last_name','phone','national_id'].forEach(key => {
    form.elements[key].addEventListener('input', () => {
      searchGeneration++;clearTimeout(debounce);form.elements.client_id.value='';desk?.clearClient();
      $('[data-client-label]',drawer).textContent='';
      $('[data-search]',drawer).value='';
      $('[data-results]',drawer).replaceChildren();
    });
  });
  form.onsubmit=async e=>{e.preventDefault();try {if (!form.elements.appointment_date.value || !form.elements.start_time.value) throw new Error('زمان نوبت را از تقویم انتخاب کنید.');if (!form.elements.client_id.value && (!form.elements.first_name.value.trim() || !form.elements.last_name.value.trim())) throw new Error('مراجع موجود را از نتایج انتخاب کنید، یا نام و نام خانوادگی مراجع جدید را وارد کنید.');clearTimeout(draftTimer);if(!await validateDraft())return;const body=new FormData(form);
      $('[data-drawer-error]',drawer).textContent='';
      const submit=form.querySelector('[type=submit]');submit.disabled=true;
      try { const saved=await json(root.dataset.save,{method:'POST',headers:{'X-CSRF-TOKEN':root.dataset.csrf},body});if(!desk)drawer.hidden=true;await load();if(desk){openEdit(saved.id,saved);desk.afterBooking();} }
      finally { submit.disabled=false; }
    }catch(err){$('[data-drawer-error]',drawer).textContent=err.message;}};
  load();
  } catch (initializationError) {
    startupError('initialization-failed','راه‌اندازی تقویم انجام نشد. صفحه را تازه کنید؛ در صورت تکرار به مسئول مرکز اطلاع دهید.',initializationError);
  }
})();
