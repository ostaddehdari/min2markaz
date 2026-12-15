(()=>{
'use strict';
const esc=window.EnshaAssessment?.esc||((v)=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])));
for(const root of document.querySelectorAll('[data-ensha-public-test]')){
  if(root.dataset.mounted)return;
  root.dataset.mounted='1';
  const config=JSON.parse(root.dataset.config||'{}');
  const status=root.querySelector('.ep-status');
  const intro=root.querySelector('.ep-content');
  const identity=root.querySelector('.ep-identity');
  const form=root.querySelector('.ep-form');
  const box=root.querySelector('.ep-questions');
  const remaining=root.querySelector('.ep-remaining');
  const submitBtn=root.querySelector('.ep-submit');
  const saveBtn=root.querySelector('.ep-save');
  const feedback=root.querySelector('.ep-feedback');
  const success=root.querySelector('.ep-success');
  const params=new URL(location.href).searchParams;
  const tokenFromUrl=params.get('ensha_test');
  const valid=t=>/^[a-f0-9]{64}$/.test(t||'');
  const stateToken=history.state?.enshaPublicTestToken;
  const token=valid(tokenFromUrl)?tokenFromUrl:(valid(stateToken)?stateToken:null);
  if(valid(tokenFromUrl)){
    const clean=new URL(location.href);
    clean.searchParams.delete('ensha_test');
    history.replaceState({...((history.state&&typeof history.state==='object')?history.state:{}),enshaPublicTestToken:token},'',clean.pathname+clean.search+clean.hash);
  }
  if(!valid(token)){
    status.textContent='لینک اختصاصی آزمون وارد نشده یا معتبر نیست.';
    return;
  }
  let runtime=null,busy=false,dirty=false,uploads=0,timer=null,completed=false;
  function notice(message,error=false){
    feedback.textContent=message||'';
    feedback.hidden=!message;
    feedback.classList.toggle('is-error',!!error);
    status.textContent=message||'';
  }
  function linkItems(items){
    const rest=(Array.isArray(items)?items:[]).filter(i=>!i.current&&i.status!=='submitted');
    const safeUrl=(value)=>{
      try{
        const u=new URL(String(value||''),location.origin);
        return u.protocol==='https:'&&u.hostname.replace(/^www\./,'')===location.hostname.replace(/^www\./,'')?u.href:'';
      }catch{return '';}
    };
    remaining.hidden=rest.length===0;
    remaining.replaceChildren();
    if(!rest.length)return 0;
    const h=document.createElement('h2');h.textContent=`آزمون‌های باقی‌مانده این بسته (${rest.length.toLocaleString('fa-IR')})`;
    const p=document.createElement('p');p.textContent='برای تکمیل بسته، آزمون‌های باقی‌مانده را نیز انجام دهید.';
    remaining.append(h,p);
    for(const item of rest){
      const article=document.createElement('article');article.className='ep-item';
      const label=document.createElement('span');label.textContent=item.title||'آزمون';
      const state=document.createElement('b');state.textContent=item.locked?'پس از تکمیل آزمون قبلی':'انجام‌نشده';
      article.append(label,state);
      const href=safeUrl(item.url);
      if(href&&!item.locked){
        const a=document.createElement('a');a.href=href;a.rel='noreferrer nofollow';a.textContent='شروع آزمون';article.append(a);
      }
      remaining.append(article);
    }
    return rest.length;
  }
  function showCompleted(message,items){
    completed=true;dirty=false;clearInterval(timer);
    form.hidden=true;
    feedback.hidden=true;
    const number=linkItems(items);
    success.hidden=false;
    success.replaceChildren();
    const h=document.createElement('h2');h.tabIndex=-1;h.textContent='آزمون شما با موفقیت ثبت نهایی شد';
    const p=document.createElement('p');p.textContent=message||'پاسخ‌های این آزمون در پرونده شما ثبت شد.';
    const note=document.createElement('p');note.textContent=number
      ?`برای ادامه بسته، ${number.toLocaleString('fa-IR')} آزمون دیگر در فهرست زیر دارید.`
      :'ثبت پاسخ‌ها به پایان رسید. اکنون می‌توانید این صفحه را ببندید.';
    success.append(h,p,note);
    status.textContent='ثبت نهایی انجام شد.';
    success.scrollIntoView({block:'start',behavior:'smooth'});
    h.focus({preventScroll:true});
  }
  async function call(mode,fields={}){
    const body=new URLSearchParams({action:'ensha_public_test_gateway',mode,nonce:config.nonce,token,...fields});
    let response;
    try{
      response=await fetch(config.ajax,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body,cache:'no-store'});
    }catch(e){throw Error('ارتباط با سرور قطع شد. اتصال اینترنت را بررسی کنید؛ پاسخ‌های صفحه هنوز پاک نشده‌اند.');}
    const j=await response.json().catch(()=>({success:false,data:{message:'پاسخ معتبر از سرور دریافت نشد.'}}));
    if(!response.ok||!j.success){
      const details=j.data?.errors&&typeof j.data.errors==='object'?
        Object.values(j.data.errors).flat().filter(x=>typeof x==='string').slice(0,5):[];
      const err=new Error(details.join(' — ')||j.data?.message||'درخواست انجام نشد.');
      err.httpStatus=response.status;
      throw err;
    }
    return j.data;
  }
  async function recoverSubmitted(){
    try{
      const r=await call('resolve');
      if(r.data?.status==='submitted'){
        showCompleted(r.message||'ثبت نهایی شما قبلاً انجام شده است.',r.remaining);
        return true;
      }
    }catch(e){/* A temporary connection error does not justify clearing answers. */}
    return false;
  }
  async function load(){
    try{
      status.textContent='در حال بارگذاری آزمون…';
      const response=await call('resolve');
      const d=response.data;
      if(!d?.assessment?.title)throw Error('ساختار اطلاعات آزمون در پاسخ سرور معتبر نیست.');
      const appearance={...d.form_settings,...d.appearance};
      window.EnshaAssessment?.applyAppearance?.(root,appearance);
      intro.hidden=false;intro.replaceChildren();
      const h=document.createElement('h2');h.textContent=d.assessment.title;intro.append(h);
      if(d.instructions){const p=document.createElement('p');p.textContent=d.instructions;intro.append(p);}
      identity.hidden=false;
      const name=String(d.examinee?.name||'').trim();
      identity.querySelector('.ep-examinee-name').textContent=name||'نام در پرونده ثبت نشده است';
      const caseBox=identity.querySelector('.ep-examinee-case');
      caseBox.textContent=d.examinee?.case_code?`شماره پرونده: ${d.examinee.case_code}`:'';
      caseBox.hidden=!caseBox.textContent;
      const begin=identity.querySelector('.ep-begin');
      begin.hidden=true;
      if(d.status==='submitted'){
        showCompleted(response.message||'این آزمون قبلاً ثبت نهایی شده است.',response.remaining);
        return;
      }
      if(!d.can_take){
        status.textContent=d.locked?'ابتدا آزمون قبلی بسته را تکمیل کنید.':'امکان پاسخ‌گویی این آزمون وجود ندارد.';
        linkItems(response.remaining);
        return;
      }
      if(!window.EnshaAssessment?.mount)throw Error('موتور نمایش سؤال‌های آزمون بارگذاری نشده است.');
      if(!name||name==='نام در پرونده ثبت نشده است'){
        status.textContent='نام مراجع در پرونده ثبت نشده است. پیش از پاسخ‌گویی، از مرکز بخواهید پرونده را تکمیل کند.';
        return;
      }
      begin.hidden=false;
      begin.onclick=()=>{
        begin.disabled=true;
        try{
          runtime=window.EnshaAssessment.mount(box,d.sections,{
            formSettings:appearance,
            onPage:({last})=>{submitBtn.hidden=!last;notice('');},
            onChange:()=>{dirty=true;feedback.hidden=true;},
            upload:async(q,file)=>{
              uploads++;
              try{
                const data=new FormData();
                for(const [k,v] of Object.entries({action:'ensha_public_test_gateway',mode:'upload',nonce:config.nonce,token,question_id:q.id}))data.append(k,v);
                data.append('file',file);
                const r=await fetch(config.ajax,{method:'POST',body:data,credentials:'same-origin',cache:'no-store'});
                const j=await r.json();
                if(!r.ok||!j.success)throw Error(j.data?.message||'بارگذاری فایل انجام نشد.');
                dirty=true;return j.data.id;
              }finally{uploads--;}
            }
          });
          form.hidden=false;
          status.textContent='به سؤالات پاسخ دهید. در پایان، دکمه «ثبت نهایی آزمون» را بزنید.';
          clearInterval(timer);
          timer=setInterval(()=>{if(dirty&&!busy&&!uploads)save(false,true);},45000);
          form.scrollIntoView({block:'start',behavior:'smooth'});
        }catch(error){begin.disabled=false;status.textContent=error.message;}
      };
      status.textContent='نام صاحب آزمون را بررسی و تأیید کنید.';
      linkItems(response.remaining);
    }catch(e){status.textContent=e.message;form.hidden=true;}
  }
  async function save(final,automatic=false){
    if(completed||!runtime)return;
    if(busy){if(final)notice('لطفاً پس از پایان ذخیره جاری، دوباره «ثبت نهایی» را بزنید.',true);return;}
    if(uploads){notice('ابتدا بارگذاری فایل‌ها را کامل کنید.',true);return;}
    if(final&&typeof runtime.validatePage==='function'&&!runtime.validatePage()){
      notice('برخی سؤال‌های الزامی در این صفحه پاسخ ندارند. موارد مشخص‌شده را کامل کنید.',true);
      return;
    }
    if(final&&!confirm('آزمون ثبت نهایی شود؟ پس از ثبت امکان ویرایش وجود ندارد.'))return;
    busy=true;
    submitBtn.disabled=true;
    saveBtn.disabled=true;
    if(!automatic)notice(final?'در حال ثبت نهایی آزمون…':'در حال ذخیره پاسخ‌ها…');
    try{
      const result=await call(final?'submit':'save',{answers:JSON.stringify(runtime.answers())});
      dirty=false;
      if(final){
        // Always show a dedicated success panel, even for a single-test assignment
        // where there are no remaining bundle items.
        showCompleted(result.message,result.remaining);
      }else if(!automatic){
        notice(result.message||'پاسخ‌ها به‌صورت موقت ذخیره شدند.');
      }
    }catch(e){
      if(final&&(await recoverSubmitted()))return;
      if(!automatic){
        notice(`${final?'ثبت نهایی انجام نشد':'ذخیره انجام نشد'}: ${e.message}`,true);
        feedback.scrollIntoView({block:'nearest',behavior:'smooth'});
      }else{
        dirty=true;
        status.textContent='ذخیره خودکار انجام نشد؛ پاسخ‌ها روی همین صفحه باقی مانده‌اند.';
      }
    }finally{
      busy=false;
      submitBtn.disabled=false;
      saveBtn.disabled=false;
    }
  }
  saveBtn.addEventListener('click',()=>save(false));
  form.addEventListener('submit',e=>{e.preventDefault();save(true);});
  window.addEventListener('beforeunload',e=>{if(!completed&&(dirty||uploads)){e.preventDefault();e.returnValue='';}});
  load();
}
})();
