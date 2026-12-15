/* Ensha appointment workspace. All mutations use existing authenticated, centre-scoped APIs. */
(() => {
'use strict';
window.EnshaAppointmentDesk = ({root,drawer,form,editForm,refresh}) => {
  if (!drawer?.matches('[data-appointment-desk]')) return null;
  const $=s=>drawer.querySelector(s), $$=s=>Array.from(drawer.querySelectorAll(s));
  const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const number=n=>Number(n||0).toLocaleString('fa-IR');
  const digits=s=>String(s??'').replace(/[۰-۹٠-٩]/g,c=>String('۰۱۲۳۴۵۶۷۸۹'.includes(c)?'۰۱۲۳۴۵۶۷۸۹'.indexOf(c):'٠١٢٣٤٥٦٧٨٩'.indexOf(c))).replace(/[,٬\s]/g,'');
  const uuid=()=>crypto.randomUUID();
  const labels={cash:'نقدی',card:'کارت‌خوان',bank_transfer:'واریز بانکی',online:'درگاه آنلاین',other:'سایر',not_started:'شروع نشده',in_progress:'در حال پاسخ‌گویی',submitted:'تکمیل شده',expired:'منقضی شده',payment:'دریافت',refund:'برگشت وجه',void:'ابطال'};
  const date=s=>s?new Date(s).toLocaleDateString('fa-IR'):'بدون محدودیت';
  let state={appointmentId:null,clientId:null,context:null,profileDraft:null,profileDirty:false,tab:'appointment',loading:false,quote:null};
  let generation=0,busy=false,quoteTimer,quoteGeneration=0,returnFocus=null,bookingDirty=false;
  const payments=new Map();
  const unit=()=>state.context?.finance?.currency==='IRT'?'تومان':'ریال';
  const feedback=(message='',error=false)=>{const n=$('[data-desk-feedback]');n.hidden=!message;n.textContent=message;n.classList.toggle('is-error',error);};
  async function request(url,method='GET',body) {
    const res=await fetch(url,{method,credentials:'same-origin',redirect:'manual',headers:{Accept:'application/json',...(body?{'Content-Type':'application/json'}:{}),'X-CSRF-TOKEN':root.dataset.csrf},...(body?{body:JSON.stringify(body)}:{})});
    let d;try{d=await res.json();}catch{d={};}
    if(!res.ok){const e=new Error(res.status===401||res.status===419||res.type==='opaqueredirect'?'نشست شما پایان یافته؛ صفحه را تازه کنید.':Object.values(d.errors||{}).flat().join('؛ ')||d.message||'دریافت اطلاعات انجام نشد. دوباره تلاش کنید.');e.status=res.status;e.errors=d.errors;throw e;}
    return d;
  }
  function tab(name,focus=false){
    state.tab=name;$$('[data-desk-tab]').forEach(b=>{const active=b.dataset.deskTab===name;b.setAttribute('aria-selected',String(active));b.tabIndex=active?0:-1;if(active&&focus)b.focus();});
    $$('[data-desk-pane]').forEach(p=>p.hidden=p.dataset.deskPane!==name);
  }
  function profileDraft(c){return {revision:c.revision,first_name:c.first_name||'',last_name:c.last_name||'',phone:c.phone||'',national_id:c.national_id||'',profile:Object.fromEntries((c.fields||[]).filter(f=>f.editable&&!['heading','paragraph','divider'].includes(f.type)).map(f=>[f.id,f.type==='boolean'?String(f.value??'0')==='1':f.value??(f.type==='multi_select'||f.type==='checkbox_group'?[]:'')]))};}
  function clearContext(){generation++;state.context=null;state.profileDraft=null;state.profileDirty=false;state.loading=false;feedback();}
  function show(){returnFocus=document.activeElement;drawer.hidden=false;document.body.classList.add('desk-is-open');form.hidden=!!state.appointmentId;editForm.hidden=!state.appointmentId;queueMicrotask(()=>$('[data-desk-tab][aria-selected=true]')?.focus({preventScroll:true}));}
  function close(){if(busy)return feedback('ثبت در حال انجام است؛ چند لحظه صبر کنید.');if((state.profileDirty||bookingDirty)&&!window.confirm('تغییرات ذخیره‌نشده کنار گذاشته شوند؟'))return;drawer.hidden=true;generation++;document.body.classList.remove('desk-is-open');returnFocus?.focus?.();}
  function empty(message,action=''){return `<div class="desk-empty"><span aria-hidden="true">◇</span><h4>${esc(message)}</h4>${action}</div>`;}
  async function loadContext(keepDraft=true){
    const token=++generation,appointmentId=state.appointmentId,clientId=state.clientId;
    if(!appointmentId&&!clientId){render();return;}
    state.loading=true;render();
    try{
      const data=await request(appointmentId?`${root.dataset.desk}/${appointmentId}`:`${root.dataset.deskClients}/${clientId}?topic_id=${encodeURIComponent(form.elements.topic_id.value||'')}`);
      if(token!==generation||drawer.hidden)return;
      state.context=data;state.clientId=data.client.id;
      if(!keepDraft||!state.profileDirty)state.profileDraft=profileDraft(data.client);
      $('[data-desk-title]').textContent=data.client.name||'مراجع';
      $('[data-desk-subtitle]').textContent=data.appointment?`${data.appointment.number} · ${data.appointment.topic||''} · ${data.appointment.mode==='in_person'?'حضوری':'غیرحضوری'}`:`پرونده ${data.client.code||''} · نوبت هنوز ثبت نشده است`;
    }catch(e){if(token===generation)feedback(e.message,true);}finally{if(token===generation){state.loading=false;render();}}
  }
  function paymentState(){const id=state.appointmentId;if(!payments.has(id))payments.set(id,{amount:'',method:'card',reference_number:'',note:'',attempt:null,receipt:null});return payments.get(id);}
  function renderPayment(){
    const el=$('[data-desk-payment]'),c=state.context;
    if(!state.appointmentId){el.innerHTML=empty('ابتدا نوبت را ثبت کنید',`<p>پس از ثبت، پرداخت در همین پنجره انجام می‌شود.</p><p>${state.quote?`${number(state.quote.quote.final_price)} ${state.quote.currency==='IRT'?'تومان':'ریال'} · برآورد فعلی`:''}</p><button type="button" class="ensha-primary-btn" data-book-continue>ثبت نوبت و ادامه</button>`);el.querySelector('[data-book-continue]').onclick=()=>{tab('appointment');form.requestSubmit();};return;}
    if(!c){el.innerHTML=empty(state.loading?'در حال دریافت اطلاعات مالی…':'اطلاعات مالی دریافت نشده است');return;}
    if(!c.permissions.payments||!c.finance){el.innerHTML=empty('دسترسی به اطلاعات مالی ندارید');return;}
    const f=c.finance,p=paymentState(),pending=!!p.attempt;
    const money=(title,value)=>`<div class="desk-money-card"><span>${title}</span><strong>${number(value)}</strong><small>${unit()}</small></div>`;
    el.innerHTML=`<div class="desk-money-grid">${money('مبلغ نهایی',f.final)}${money('پرداخت شده',f.paid)}${money('مانده قابل دریافت',f.balance)}</div>
      ${!f.can_receive?'<div class="desk-note">این نوبت لغو شده و دریافت جدید برای آن مجاز نیست.</div>':Number(f.balance)===0?'<div class="desk-success">حساب این نوبت تسویه است.</div>':!c.permissions.payment_create?'<div class="desk-note">مجوز ثبت دریافت ندارید.</div>':!f.register?`<form data-register-form class="desk-surface"><div class="desk-section-title"><b>آغاز کار صندوق روزانه</b><span>فقط بار اول هر روز</span></div><p>برای صدور رسید، صندوق خود را در همین قسمت باز کنید.</p>${c.permissions.register_open?'<label>موجودی نقدی ابتدای صندوق<input name="opening_cash_amount" inputmode="numeric" type="number" min="0" value="0" required></label><button type="submit" class="ensha-primary-btn">بازکردن صندوق و ادامه</button>':'<p>برای بازکردن صندوق به مسئول مرکز مراجعه کنید.</p>'}</form>`:`<form data-payment-form class="desk-surface"><div class="desk-section-title"><b>دریافت هزینه</b><span>صندوق ${esc(f.register.number)}</span></div>
      ${pending?'<div class="desk-note">نتیجه دریافت قبلی نامشخص است. برای جلوگیری از دریافت تکراری، همان درخواست را دوباره بررسی کنید.</div>':''}
      <fieldset ${pending?'disabled':''}><div class="desk-form-grid"><label>مبلغ (${unit()})<input name="amount" inputmode="numeric" type="number" min="1" max="${Number(f.balance)}" value="${esc(p.amount)}" required></label><label>روش دریافت<select name="method">${['card','cash','bank_transfer','other'].map(k=>`<option value="${k}" ${p.method===k?'selected':''}>${labels[k]}</option>`).join('')}</select></label><label>شماره پیگیری<input name="reference_number" value="${esc(p.reference_number)}" maxlength="100"></label><label>یادداشت<input name="note" value="${esc(p.note)}" maxlength="1000"></label></div></fieldset>
      <div class="desk-form-actions"><button type="button" data-fill-balance ${pending?'disabled':''}>کل مانده: ${number(f.balance)} ${unit()}</button><button type="submit" class="ensha-primary-btn">${pending?'بررسی و تکرار امن دریافت':'ثبت دریافت و صدور رسید'}</button></div></form>`}
      ${p.receipt?`<div class="desk-success">رسید ${esc(p.receipt.number)} صادر شد. <button type="button" data-last-receipt>مشاهده و چاپ رسید</button></div>`:''}
      <div class="desk-section-title"><b>گردش دریافت‌های این نوبت</b><span>${number(f.payments.length)} تراکنش</span></div><div class="desk-history">${f.payments.length?f.payments.map((t,i)=>`<article><div><b>${esc(labels[t.kind]||t.kind)} · ${number(t.signed_amount)} ${unit()}</b><small>${esc(labels[t.method]||t.method)} · ${date(t.occurred_at)} · ${esc(t.number)}</small><small>${esc(t.reference||'')}</small></div>${t.receipt?`<button type="button" data-receipt="${i}">رسید</button>`:''}</article>`).join(''):'<p class="desk-muted">دریافتی ثبت نشده است.</p>'}</div><div data-receipt-preview></div>`;
    const register=el.querySelector('[data-register-form]');if(register)register.onsubmit=e=>{e.preventDefault();mutate(register,async()=>{await request(root.dataset.registerOpen,'POST',{opening_cash_amount:Number(digits(register.elements.opening_cash_amount.value))});await loadContext();feedback('صندوق باز شد؛ اکنون دریافت را ثبت کنید.');});};
    const pay=el.querySelector('[data-payment-form]');
    if(pay){pay.oninput=()=>{if(!p.attempt)['amount','method','reference_number','note'].forEach(k=>p[k]=pay.elements[k].value);};el.querySelector('[data-fill-balance]').onclick=()=>{p.amount=String(f.balance);pay.elements.amount.value=p.amount;};
      pay.onsubmit=e=>{e.preventDefault();if(!p.attempt&&!pay.reportValidity())return;mutate(pay,async()=>{
        if(!p.attempt)p.attempt={amount:Number(digits(pay.elements.amount.value)),method:pay.elements.method.value,reference_number:pay.elements.reference_number.value||null,note:pay.elements.note.value||null,idempotency_key:uuid()};
        try {const result=await request(`${root.dataset.payments}/${state.appointmentId}/payments`,'POST',p.attempt);p.receipt=result.payment.receipt;p.attempt=null;p.amount='';p.reference_number='';p.note='';await loadContext();await refresh();feedback(result.message);}
        catch(error){if(error.status>=400&&error.status<500)p.attempt=null;renderPayment();throw error;}
      });};}
    el.querySelectorAll('[data-receipt]').forEach(b=>b.onclick=()=>receipt(f.payments[Number(b.dataset.receipt)].receipt));
    el.querySelector('[data-last-receipt]')?.addEventListener('click',()=>receipt(p.receipt));
  }
  function receipt(r){
    const s=r.snapshot||{},currency=s.currency==='IRT'?'تومان':unit();
    const rows=[['شماره رسید',r.number],['شماره تراکنش',s.transaction_number],['مراجع',s.client||s.client_name],['شماره نوبت',s.appointment_number],['خدمت',s.topic],['مبلغ',`${number(s.amount)} ${currency}`],['روش',labels[s.method]||s.method],['شماره پیگیری',s.reference_number||s.reference],['مانده پس از دریافت',`${number(s.balance_after)} ${currency}`]];
    const html=`<article class="desk-receipt"><h3>رسید دریافت</h3>${rows.filter(x=>x[1]!=null).map(x=>`<div><span>${esc(x[0])}</span><b>${esc(x[1])}</b></div>`).join('')}</article>`;
    const box=$('[data-receipt-preview]');box.innerHTML=html+'<button type="button" data-print-receipt>چاپ رسید</button>';box.scrollIntoView({block:'nearest',behavior:'smooth'});
    box.querySelector('button').onclick=()=>{const frame=document.createElement('iframe');frame.className='desk-print-frame';frame.title='چاپ رسید';frame.srcdoc=`<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>رسید ${esc(r.number)}</title><style>body{font:14px Tahoma;padding:24px}article div{display:flex;justify-content:space-between;border-bottom:1px solid #ddd;padding:12px}</style>${html}</html>`;frame.onload=()=>{frame.contentWindow.focus();frame.contentWindow.print();};document.body.append(frame);setTimeout(()=>frame.remove(),60000);};
  }
  async function mutate(container,operation){
    if(busy)return;busy=true;drawer.setAttribute('aria-busy','true');const buttons=Array.from(container.querySelectorAll('button'));buttons.forEach(b=>b.disabled=true);feedback('در حال ثبت…');
    try{await operation();}catch(e){feedback(e.message,true);}finally{busy=false;drawer.removeAttribute('aria-busy');buttons.filter(b=>b.isConnected).forEach(b=>b.disabled=false);}
  }
  async function copyTestText(text) {
    if(!text)throw new Error('لینک آزمون در تنظیمات مرکز آماده نیست.');
    try {
      if(!navigator.clipboard?.writeText)throw new Error('clipboard unavailable');
      await navigator.clipboard.writeText(text);
      feedback('لینک در کلیپ‌بورد کپی شد؛ اکنون می‌توانید آن را ارسال کنید.');
    } catch(error) {
      // Only reveal a link as an exceptional fallback when browser clipboard permission is denied.
      window.prompt('مجوز کپی خودکار در مرورگر فعال نیست؛ لینک را کپی کنید:',text);
    }
  }
  function shareAssessmentText(method,text) {
    // Sharing providers only open a compose window; the staff member confirms the recipient and SEND.
    if(!text)throw new Error('لینک اختصاصی در دسترس نیست.');
    const url=method==='whatsapp'
      ?'https://api.whatsapp.com/send?text='+encodeURIComponent(text)
      :'https://t.me/share/url?url='+encodeURIComponent('https://enshaa.ir/')+'&text='+encodeURIComponent(text);
    window.open(url,'_blank','noopener,noreferrer');
    // Browsers with noopener may return null even when the sharing window opens.
    feedback('پنجره اشتراک‌گذاری باز شد؛ ارسال نهایی باید توسط شما انجام شود.');
  }
  function renderTests(){
    const el=$('[data-desk-tests]'),c=state.context;
    if(!state.clientId){el.innerHTML=empty('ابتدا مراجع را انتخاب یا ثبت کنید','<p>از مشخصات نوبت یک مراجع را انتخاب کنید؛ یا در تب پروفایل شخص، مراجع جدید بسازید.</p>');return;}
    if(!c){el.innerHTML=empty(state.loading?'در حال دریافت آزمون‌ها…':'اطلاعات آزمون دریافت نشده است');return;}
    if(!c.permissions.tests){el.innerHTML=empty('مجوز مشاهده و فعال‌کردن آزمون‌ها ندارید');return;}
    const tests=c.tests||{assignments:[],enrollments:[],available:[],bundles:[]};
    const assignments=tests.assignments||[],enrollments=tests.enrollments||[],active=new Set(assignments.filter(a=>a.active).map(a=>Number(a.assessment_id)));
    const providers=Object.entries(tests.sms_providers||{}).map(([key,label])=>`<option value="${esc(key)}">${esc(label)}</option>`).join('');
    const methodOptions=(kind)=>`${providers?'<option value="sms">ارسال پیامک</option>':''}${(kind==='bundle'?tests.eitaa_bundle:tests.eitaa_single)?'<option value="eitaa">ارسال از طریق ایتا</option>':''}<option value="whatsapp">واتساپ (اشتراک‌گذاری دستی)</option><option value="telegram">تلگرام (اشتراک‌گذاری دستی)</option><option value="copy">کپی برای ارسال دستی</option>`;
    const counts={all:assignments.length,done:assignments.filter(t=>t.status==='submitted').length,working:assignments.filter(t=>t.status==='in_progress').length};
    const bundlesHtml=enrollments.map(e=>{
      const links=(e.links||[]);
      return `<section class="desk-test-bundle"><div class="desk-test-bundle-head"><div><small>بسته آزمون</small><h4>${esc(e.title||'بسته')}</h4></div><span class="desk-test-progress">${number(e.completed)} از ${number(e.total)} تکمیل</span></div>
        <div class="desk-test-mini-list">${links.map(l=>`<div><span>${esc(l.title)}</span><span class="desk-badge ${l.status==='submitted'?'is-done':''}">${esc(labels[l.status]||l.status)}</span>${l.url?`<button type="button" data-copy-url="${esc(l.url)}" aria-label="کپی لینک ${esc(l.title)}">کپی</button>`:''}</div>`).join('')}</div>
        <div class="desk-test-actions"><label>روش ارسال بسته<select data-bundle-method="${esc(e.id)}">${methodOptions('bundle')}</select></label><label>محتوای پیام<select data-bundle-mode="${esc(e.id)}"><option value="all">همه لینک‌ها</option><option value="first">اولین آزمون باقی‌مانده</option></select></label>${providers?`<label>سامانه پیامکی<select data-bundle-provider="${esc(e.id)}">${providers}</select></label>`:''}<button type="button" class="desk-test-send" data-send-bundle="${esc(e.send_url||'')}" data-enrollment="${esc(e.id)}" ${!(e.send_url||links.some(l=>l.url))?'disabled':''}>ارسال / کپی بسته</button></div>
      </section>`;
    }).join('');
    const cards=assignments.map(t=>{
      const done=t.status==='submitted',expired=!t.active&&!done,shown=done?'انجام‌شده':expired?'مهلت پایان یافته':labels[t.status]||t.status;
      return `<article class="desk-test-card ${done?'is-done':''}"><header><div><h4>${esc(t.title||'آزمون')}</h4><small>نسخه ${number(t.version)} · ${done?'تاریخ ثبت: '+date(t.submitted_at):'مهلت: '+date(t.expires_at)}</small></div><span class="desk-badge ${done?'is-done':t.active?'is-active':''}">${done?'✓ ':''}${esc(shown)}</span></header>
        ${done?`<div class="desk-test-score"><span>امتیاز: <b>${t.score==null?'در انتظار بررسی':esc(t.score)}</b></span><span>نتیجه: <b>${esc(t.result_label||'تحلیل نهایی هنوز آماده نیست')}</b></span></div>`:''}
        <div class="desk-test-actions">${t.test_url?`<button type="button" data-copy-url="${esc(t.test_url)}">کپی لینک</button>`:'<small>نشانی صفحه آزمون در تنظیمات مرکز ثبت نشده است.</small>'}
          ${t.test_url?`<label>روش ارسال<select data-link-method="${esc(t.id)}">${methodOptions()}</select></label>${providers?`<label>سامانه<select data-link-provider="${esc(t.id)}">${providers}</select></label>`:''}<button type="button" class="desk-test-send" data-send-link="${esc(t.send_url||'')}" data-assignment="${esc(t.id)}">ارسال / کپی</button>`:''}
          ${t.analysis_url?`<a class="desk-test-analysis" href="${esc(t.analysis_url)}" target="_blank" rel="noopener noreferrer">مشاهده تحلیل</a>`:''}
          ${t.review_url?`<a href="${esc(t.review_url)}" target="_blank" rel="noopener noreferrer">بررسی پاسخ‌ها</a>`:''}
        </div></article>`;
    }).join('')||'<p class="desk-muted">هنوز آزمونی برای این مراجعه‌کننده فعال نشده است.</p>';
    el.innerHTML=`<div class="desk-test-overview"><div><span>کل آزمون‌ها</span><strong>${number(counts.all)}</strong></div><div><span>تکمیل‌شده</span><strong>${number(counts.done)}</strong></div><div><span>در حال انجام</span><strong>${number(counts.working)}</strong></div></div>
      <details class="desk-test-assign" ${assignments.length?'':'open'}><summary>＋ فعال‌کردن آزمون یا بسته جدید</summary><form data-test-form class="desk-surface"><label>جست‌وجوی آزمون یا بسته<input data-test-search type="search" placeholder="نام آزمون تکی یا بسته"></label><div class="desk-form-grid"><label>آزمون تکی یا بسته<select name="assessment_id" required><option value="">انتخاب آزمون تکی یا بسته</option>${(tests.available||[]).map(t=>`<option value="test:${t.id}" ${active.has(Number(t.id))?'disabled':''}>${esc(t.title)}${t.suggested?' — مرتبط با موضوع':''}${active.has(Number(t.id))?' — فعال برای این مراجع':''}</option>`).join('')}${(tests.bundles||[]).map(b=>`<option value="bundle:${b.id}">بسته: ${esc(b.title)}${b.sequential?' (مرحله‌ای)':''}</option>`).join('')}</select></label><label>مهلت پاسخ‌گویی (روز)<input name="expires_days" type="number" min="1" max="365" placeholder="بدون محدودیت"></label></div><div class="desk-form-actions"><small>آزمون‌های تکیِ منتشرشدهٔ این مرکز، مستقل از بسته، قابل فعال‌سازی هستند.</small><button type="submit" class="ensha-primary-btn" ${!(tests.available||[]).length&&!(tests.bundles||[]).length?'disabled':''}>فعال‌کردن مورد انتخاب‌شده</button></div></form></details>
      ${bundlesHtml?`<div class="desk-section-title"><b>بسته‌های آزمون</b><span>${number(enrollments.length)} بسته</span></div>${bundlesHtml}`:''}
      <div class="desk-section-title"><b>وضعیت و نتیجه آزمون‌ها</b><span>${number(assignments.length)} مورد</span></div><div class="desk-test-grid">${cards}</div>`;
    const f=el.querySelector('[data-test-form]');
    el.querySelector('[data-test-search]').oninput=e=>{const q=e.target.value.trim();Array.from(f.elements.assessment_id.options).forEach(o=>{o.hidden=!!o.value&&!o.text.includes(q);});};
    el.querySelectorAll('[data-copy-url]').forEach(b=>b.onclick=()=>copyTestText(b.dataset.copyUrl));
    el.querySelectorAll('[data-link-method]').forEach(sel=>{const toggle=()=>{const p=el.querySelector(`[data-link-provider="${sel.dataset.linkMethod}"]`);if(p)p.closest('label').hidden=sel.value!=='sms';};sel.onchange=toggle;toggle();});
    el.querySelectorAll('[data-bundle-method]').forEach(sel=>{const toggle=()=>{const p=el.querySelector(`[data-bundle-provider="${sel.dataset.bundleMethod}"]`);if(p)p.closest('label').hidden=sel.value!=='sms';};sel.onchange=toggle;toggle();});
    el.querySelectorAll('[data-send-link]').forEach(b=>b.onclick=()=>mutate(el,async()=>{
      const id=b.dataset.assignment,t=assignments.find(a=>String(a.id)===String(id)),method=el.querySelector(`[data-link-method="${id}"]`)?.value||'copy';
      if(method==='copy'){await copyTestText(t?.test_url);return;}
      if(method==='whatsapp'||method==='telegram'){shareAssessmentText(method,`لینک آزمون «${t?.title||''}»: ${t?.test_url||''}`);return;}
      const driver=method==='eitaa'?'eitaa':el.querySelector(`[data-link-provider="${id}"]`)?.value||'';
      const r=await request(b.dataset.sendLink,'POST',{delivery_driver:driver});feedback(r.message);await loadContext();
    }));
    el.querySelectorAll('[data-send-bundle]').forEach(b=>b.onclick=()=>mutate(el,async()=>{
      const id=b.dataset.enrollment,e=enrollments.find(x=>String(x.id)===String(id)),method=el.querySelector(`[data-bundle-method="${id}"]`)?.value||'copy';
      const mode=el.querySelector(`[data-bundle-mode="${id}"]`)?.value||'all';
      if(method==='copy'||method==='whatsapp'||method==='telegram'){
        const remaining=(e?.links||[]).filter(l=>l.status!=='submitted'&&l.status!=='expired'&&l.url);
        const chosen=mode==='first'?remaining.slice(0,1):(e?.links||[]).filter(l=>l.url);
        if(!chosen.length)throw new Error('لینک معتبری برای ارسال این بسته یافت نشد.');
        const body=`بسته آزمون ${e?.title||''}:\n`+chosen.map(l=>`${l.title}: ${l.url}`).join('\n');
        if(method==='copy')await copyTestText(body);else shareAssessmentText(method,body);return;
      }
      const driver=method==='eitaa'?'eitaa':el.querySelector(`[data-bundle-provider="${id}"]`)?.value||'';
      const r=await request(b.dataset.sendBundle,'POST',{delivery_driver:driver,delivery_mode:mode});feedback(r.message);await loadContext();
    }));
    f.onsubmit=e=>{e.preventDefault();if(!f.reportValidity())return;mutate(f,async()=>{const [kind,id]=f.elements.assessment_id.value.split(':');const body={[kind==='bundle'?'bundle_id':'assessment_id']:Number(id),idempotency_key:uuid()};if(state.appointmentId)body.appointment_id=state.appointmentId;else if(form.elements.topic_id.value)body.topic_id=Number(form.elements.topic_id.value);if(f.elements.expires_days.value)body.expires_days=Number(f.elements.expires_days.value);const result=await request(`${root.dataset.deskClients}/${state.clientId}/tests`,'POST',body);await loadContext();feedback(result.message);});};
  }
  function fieldMarkup(f,value){
    const id=`desk-profile-${f.id}`,disabled=!f.editable?'disabled':'',name=`profile_${f.id}`,label=`${esc(f.label)}${f.required?' <small class="desk-required">ضروری برای تکمیل</small>':''}`,options=f.options||[];
    if(f.type==='divider')return '<hr class="desk-profile-divider">';
    if(f.type==='heading')return `<h4 class="desk-profile-heading">${esc(f.label)}</h4>`;
    if(f.type==='paragraph')return `<p class="desk-profile-heading">${esc(f.label)}</p>`;
    let input='';
    if(f.type==='textarea')input=`<textarea id="${id}" name="${name}" ${disabled}>${esc(value)}</textarea>`;
    else if(['select','multi_select'].includes(f.type))input=`<select id="${id}" name="${name}" ${disabled} ${f.type==='multi_select'?'multiple size="4"':''}>${f.type==='select'?'<option value="">انتخاب کنید</option>':''}${options.map(o=>`<option value="${esc(o.value)}" ${(Array.isArray(value)?value.map(String).includes(String(o.value)):String(value??'')===String(o.value))?'selected':''}>${esc(o.label)}</option>`).join('')}</select>`;
    else if(['radio','checkbox_group'].includes(f.type))input=`<fieldset class="desk-choices" id="${id}" ${disabled}>${options.map(o=>`<label><input name="${name}" type="${f.type==='radio'?'radio':'checkbox'}" value="${esc(o.value)}" ${(Array.isArray(value)?value.map(String).includes(String(o.value)):String(value??'')===String(o.value))?'checked':''}>${esc(o.label)}</label>`).join('')}</fieldset>`;
    else if(f.type==='boolean')input=`<select id="${id}" name="${name}" ${disabled}><option value="0" ${!value||value==='0'?'selected':''}>خیر</option><option value="1" ${value&&value!=='0'?'selected':''}>بله</option></select>`;
    else input=`<input id="${id}" name="${name}" type="${({datetime:'datetime-local',number:'number',date:'date',time:'time',email:'email',tel:'tel',url:'url'})[f.type]||'text'}" ${f.type==='number'?'step="any"':''} value="${esc(value)}" ${disabled}>`;
    return `<div class="desk-profile-field"><label for="${id}">${label}</label>${input}${f.help?`<small>${esc(f.help)}</small>`:''}${!f.editable?'<small>فقط خواندنی</small>':''}</div>`;
  }
  function renderProfile(){
    const el=$('[data-desk-profile]'),c=state.context;
    if(!state.clientId){const d=state.profileDraft||{};el.innerHTML=`<div class="desk-section-title"><b>ثبت مراجع جدید</b><span>سپس تکمیل تمام فیلدهای پرونده</span></div><form data-new-person class="desk-surface"><div class="desk-form-grid">${[['first_name','نام'],['last_name','نام خانوادگی'],['phone','تلفن همراه'],['national_id','کد ملی']].map(([k,l])=>`<label>${l}<input name="${k}" value="${esc(d[k]??form.elements[k].value)}" ${['first_name','last_name'].includes(k)?'required':''} ${['phone','national_id'].includes(k)?'inputmode="numeric"':''}></label>`).join('')}</div><p>تلفن و کد ملی را می‌توانید هنگام تکمیل پرونده وارد کنید.</p><button type="submit" class="ensha-primary-btn">ثبت مراجع و تکمیل پروفایل</button></form>`;
      const f=el.querySelector('form');f.oninput=()=>{state.profileDraft=Object.fromEntries(new FormData(f));state.profileDirty=true;};f.onsubmit=e=>{e.preventDefault();if(!f.reportValidity())return;mutate(f,async()=>{const body=Object.fromEntries(new FormData(f));['phone','national_id'].forEach(k=>{body[k]=digits(body[k]);if(!body[k])delete body[k];});const d=await request(root.dataset.createClient,'POST',body);const person=d.client||d;const id=person.id||d.client_id;if(!id)throw new Error('شناسه مراجع دریافت نشد.');form.elements.client_id.value=id;form.elements.client_id.dispatchEvent(new Event('change'));$('[data-client-label]').textContent=`مراجع انتخاب‌شده: ${person.text||person.name||body.first_name+' '+body.last_name}`;state.clientId=id;state.profileDirty=false;state.profileDraft=null;await loadContext(false);feedback('مراجع ثبت شد؛ اکنون اطلاعات پرونده را کامل کنید.');});};return;}
    if(!c){el.innerHTML=empty(state.loading?'در حال دریافت پروفایل…':'پروفایل دریافت نشده است');return;}
    if(!c.permissions.profile){el.innerHTML=empty('مجوز مشاهده پروفایل ندارید');return;}
    const p=c.client,d=state.profileDraft||profileDraft(p),disabled=p.editable?'':'disabled';
    el.innerHTML=`<div class="desk-section-title"><b>پروفایل ${esc(p.name)}</b><span class="desk-badge ${p.profile_state==='complete'?'is-active':''}">${p.profile_state==='complete'?'پرونده کامل':'نیازمند تکمیل'}</span></div><form data-profile-form class="desk-surface"><div class="desk-form-grid">${[['first_name','نام'],['last_name','نام خانوادگی'],['phone','تلفن همراه'],['national_id','کد ملی']].map(([k,l])=>`<label>${l}<input name="${k}" value="${esc(d[k])}" ${disabled} ${['phone','national_id'].includes(k)?'inputmode="numeric"':''}></label>`).join('')}${(p.fields||[]).map(f=>fieldMarkup(f,d.profile?.[f.id]??f.value)).join('')}</div>${p.editable?'<div class="desk-form-actions"><span>ذخیره موقت، مشخصات ناقص را هم نگه می‌دارد.</span><div><button type="submit" name="save" value="draft">ذخیره موقت</button> <button type="submit" name="save" value="complete" class="ensha-primary-btn">ذخیره و تکمیل پرونده</button></div></div>':'<p class="desk-muted">پروفایل برای نقش شما فقط خواندنی است.</p>'}</form>`;
    const f=el.querySelector('form');f.oninput=()=>{const result={...d,profile:{...d.profile}};['first_name','last_name','phone','national_id'].forEach(k=>result[k]=f.elements[k].value);(p.fields||[]).filter(x=>x.editable).forEach(x=>{const nodes=Array.from(f.querySelectorAll(`[name="profile_${x.id}"]`));if(!nodes.length)return;result.profile[x.id]=x.type==='checkbox_group'?nodes.filter(n=>n.checked).map(n=>n.value):x.type==='multi_select'?Array.from(nodes[0].selectedOptions).map(o=>o.value):x.type==='radio'?nodes.find(n=>n.checked)?.value||'':x.type==='boolean'?nodes[0].value==='1':nodes[0].value;});state.profileDraft=result;state.profileDirty=true;};
    f.onsubmit=e=>{e.preventDefault();if(!p.editable)return;f.oninput();mutate(f,async()=>{const result=await request(`${root.dataset.deskClients}/${state.clientId}/profile`,'PUT',{...state.profileDraft,phone:digits(state.profileDraft.phone),national_id:digits(state.profileDraft.national_id),complete:e.submitter?.value==='complete'});state.profileDirty=false;state.profileDraft=profileDraft(result.client);state.context.client=result.client;renderProfile();await refresh();feedback(result.message);});};
  }
  function render(){const a=state.context?.appointment,info=$('[data-desk-appointment-info]');if(info){info.innerHTML=a?`<div class="desk-surface"><div class="desk-section-title"><b>${esc(a.topic)}</b><span class="desk-badge">${esc(a.status_label||a.status)}</span></div><p>${esc(a.counselor)} · ${a.mode==='in_person'?'حضوری':a.mode==='video'?'ویدیویی':'تلفنی'}</p>${a.notes?`<p>${esc(a.notes)}</p>`:''}${['cancelled','completed','no_show'].includes(a.status)?'<p>زمان این نوبت نهایی‌شده قابل ویرایش نیست.</p>':''}</div>`:'';editForm.querySelectorAll('input,select,button[type=submit]').forEach(n=>n.disabled=!!a&&['cancelled','completed','no_show'].includes(a.status));}renderPayment();renderTests();renderProfile();$('[data-desk-state]').textContent=state.appointmentId?'اطلاعات در همین پنجره ذخیره می‌شوند.':'زمان انتخاب‌شده تا ثبت نهایی رزرو نمی‌شود.';}
  $$('[data-desk-tab]').forEach((b,i,all)=>{b.onclick=()=>tab(b.dataset.deskTab);b.onkeydown=e=>{let n;if(['ArrowLeft','ArrowRight'].includes(e.key))n=(i+(e.key==='ArrowLeft'?1:-1)+all.length)%all.length;if(e.key==='Home')n=0;if(e.key==='End')n=all.length-1;if(n!==undefined){e.preventDefault();tab(all[n].dataset.deskTab,true);}};});
  $$('[data-desk-close]').forEach(b=>b.onclick=close);
  $('[data-desk-refresh]').onclick=()=>{if(busy)return;if(state.profileDirty&&!window.confirm('اطلاعات تازه دریافت شود و تغییرات ذخیره‌نشده پروفایل کنار گذاشته شوند؟'))return;state.profileDirty=false;loadContext(false);};
  document.addEventListener('keydown',e=>{if(drawer.hidden)return;if(e.key==='Escape'){e.stopImmediatePropagation();e.preventDefault();close();}if(e.key==='Tab'){const items=Array.from(drawer.querySelectorAll('button,input,select,textarea,[tabindex="0"]')).filter(x=>!x.disabled&&x.tabIndex>=0&&x.getClientRects().length);const first=items[0],last=items.at(-1);if(!drawer.contains(document.activeElement)){e.preventDefault();(e.shiftKey?last:first)?.focus();}else if(e.shiftKey&&document.activeElement===first){e.preventDefault();last?.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first?.focus();}}},true);
  form.addEventListener('input',()=>bookingDirty=true);editForm.addEventListener('input',()=>bookingDirty=true);
  async function quote(){const token=++quoteGeneration;state.quote=null;const keys=['branch_id','counselor_id','topic_id','appointment_date','start_time','duration_minutes','mode','discount_id'],body=Object.fromEntries(keys.map(k=>[k,form.elements[k].value]));if(keys.filter(k=>k!=='discount_id').some(k=>!body[k])||state.appointmentId)return;try{const data=await request(root.dataset.draftQuote,'POST',body);if(token!==quoteGeneration||state.appointmentId)return;state.quote=data;$('[data-pricing]').textContent=`برآورد مبلغ: ${number(data.quote.final_price)} ${data.currency==='IRT'?'تومان':'ریال'} · مبلغ قطعی هنگام ثبت محاسبه می‌شود.`;if(state.tab==='payment')renderPayment();}catch(e){if(token===quoteGeneration)$('[data-pricing]').textContent=e.message;}}
  form.elements.topic_id.addEventListener('change',()=>{if(state.clientId&&!state.appointmentId)loadContext();});form.addEventListener('change',()=>{clearTimeout(quoteTimer);quoteTimer=setTimeout(quote,250);});
  window.addEventListener('beforeunload',e=>{if(busy||state.profileDirty||Array.from(payments.values()).some(p=>p.attempt)){e.preventDefault();e.returnValue='';}});
  return {
    newBooking(){clearContext();state.appointmentId=null;state.clientId=null;state.quote=null;bookingDirty=false;show();tab('appointment');$('[data-desk-title]').textContent='ثبت نوبت جدید';$('[data-desk-subtitle]').textContent='نوبت، پرداخت، آزمون و پروفایل؛ در یک پنجره';render();quote();},
    appointment(event){clearContext();state.appointmentId=event.id;state.clientId=event.clientId;bookingDirty=false;show();tab('appointment');$('[data-desk-title]').textContent=event.client||'مراجع';render();loadContext(false);},
    afterBooking(){bookingDirty=false;tab('payment');feedback('نوبت ثبت شد. دریافت هزینه را در همین قسمت انجام دهید.');},
    moved(){bookingDirty=false;feedback('زمان نوبت ذخیره شد.');loadContext();},
    client(id){clearContext();state.clientId=id;render();loadContext(false);},
    clearClient(){clearContext();state.clientId=null;render();}
  };
};
})();
