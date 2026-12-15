(() => {
  const cfg = window.EnshaPhoneStage01 || {};
  const num = new Intl.NumberFormat('fa-IR');
  const idempotency = () => crypto.randomUUID().replaceAll('-','');
  const localDay = (date,zone) => new Intl.DateTimeFormat('en-CA',{timeZone:zone,year:'numeric',month:'2-digit',day:'2-digit'}).format(date);
  const jalali = zone => new Intl.DateTimeFormat('fa-IR-u-ca-persian',{timeZone:zone,year:'numeric',month:'long',day:'numeric',weekday:'long'});
  const clock = zone => new Intl.DateTimeFormat('fa-IR',{timeZone:zone,hour:'2-digit',minute:'2-digit'});
  async function api(path,params={},method='GET') {
    const url=new URL(cfg.rest+path);
    if(method==='GET')for(const [name,value] of Object.entries(params))url.searchParams.set(name,value);
    const response=await fetch(url,{method,credentials:'same-origin',headers:{Accept:'application/json','X-WP-Nonce':cfg.nonce,...(method==='POST'?{'Content-Type':'application/json'}:{})},...(method==='POST'?{body:JSON.stringify(params)}:{})});
    let payload;try{payload=await response.json();}catch{throw new Error('پاسخ سامانه قابل خواندن نیست.');}
    if(!response.ok)throw new Error(payload.message||'درخواست انجام نشد.');return payload;
  }
  function init(root) {
    const tiles=root.querySelector('[data-tiles]'),crumbs=root.querySelector('[data-crumbs]');
    const people=root.querySelector('[data-counselors]');
    const calendar=root.querySelector('[data-calendar]'),slots=root.querySelector('[data-slots]');
    const form=root.querySelector('[data-booking-form]'),summary=root.querySelector('[data-summary]');
    const receipt=root.querySelector('[data-receipt]'),status=root.querySelector('[data-status]');
    let branches=[],categories=[],branchId='',categoryId='',topicId='',path=[],person=null,slot=null,holdKey=null,paymentKey=null,seq=0,rangePage=0;
    const fixedCentre=Number(root.dataset.branchId||0);
    const zone=()=>branches.find(b=>String(b.id)===branchId)?.timezone||'Asia/Tehran';
    const clear=()=>{++seq;slot=null;holdKey=null;paymentKey=null;form.hidden=true;calendar.replaceChildren();slots.replaceChildren();};
    async function loadReceipt(id) {
      status.textContent='در حال بررسی وضعیت پرداخت…';
      try {const result=await api('receipt',{booking_id:id});const data=result.data;
        root.querySelector('.ensha-phone-controls').hidden=true;people.replaceChildren();calendar.replaceChildren();slots.replaceChildren();form.hidden=true;receipt.hidden=false;receipt.replaceChildren();
        const heading=document.createElement('h3');heading.textContent='وضعیت نوبت تلفنی';receipt.append(heading);
        const labels={paid:'پرداخت تأیید شد؛ نوبت قطعی است.',paid_review:'وجه تأیید شد؛ وضعیت نوبت نیازمند بررسی مرکز است.',verified:'وجه تأیید شد؛ ثبت نوبت در صف تطبیق است.',verification_review:'تأیید بانکی در حال بررسی است.',manual_review:'تأیید بانکی به بررسی دستی مرکز نیاز دارد.',request_unknown:'درخواست بانکی نامشخص است؛ پرداخت را تکرار نکنید و با مرکز تماس بگیرید.',pending:'پرداخت هنوز تأیید نشده است.',expired:'مهلت نگهداری نوبت تمام شده است؛ اگر وجه کسر شده با مرکز تماس بگیرید.'};
        const text=document.createElement('p');text.textContent=labels[data.status]||'برای بررسی وضعیت با مرکز تماس بگیرید.';receipt.append(text);
        const receiptZone=data.timezone||'Asia/Tehran';
        const lines=[['کد نوبت',data.number],['مرکز',data.centre],['مشاور',data.counselor],['زمان',data.start?jalali(receiptZone).format(new Date(data.start))+'، '+clock(receiptZone).format(new Date(data.start)):''],['مبلغ',num.format(data.amount)+' ریال'],['شماره پیگیری',data.payment_reference]];
        for(const [label,value] of lines)if(value){const p=document.createElement('p');p.textContent=label+': '+value;receipt.append(p);}
        if(['pending','verified','verification_review'].includes(data.status)){const b=document.createElement('button');b.type='button';b.textContent='بررسی دوباره';b.addEventListener('click',()=>loadReceipt(id));receipt.append(b);}status.textContent='';
      }catch(e){status.textContent=e.message;}
    }
    const receiptId=new URLSearchParams(location.search).get('ensha_phone_receipt');
    if(receiptId){if(cfg.logged)loadReceipt(receiptId);else status.textContent='برای دیدن رسید وارد حساب شوید.';return;}
    async function loadAvailability(chosen,page) {
      clear();rangePage=page;const token=seq;status.textContent='در حال دریافت زمان‌ها…';
      calendar.replaceChildren();const loading=document.createElement('p');loading.textContent='در حال دریافت تقویم '+chosen.name+'…';calendar.append(loading);
      calendar.scrollIntoView({behavior:'smooth',block:'start'});
      const now=new Date(),start=new Date(now.getTime()+page*30*86400000),end=new Date(start.getTime()+29*86400000);
      const from=localDay(start,zone()),to=localDay(end,zone());
      try{const result=await api('catalog/availability',{branch_id:branchId,category_id:categoryId,topic_id:topicId,counselor_id:chosen.id,from,to});
        if(token===seq){renderDays(Array.isArray(result.data)?result.data:[],chosen,from,to,result.meta?.notice);calendar.scrollIntoView({behavior:'smooth',block:'start'});}
      }catch(e){if(token===seq){calendar.replaceChildren();const failure=document.createElement('p');failure.textContent='تقویم دریافت نشد: '+e.message;calendar.append(failure);status.textContent=e.message;calendar.scrollIntoView({behavior:'smooth',block:'start'});}}
    }
    function renderDays(data,chosen,from,to,notice) {
      calendar.replaceChildren();slots.replaceChildren();form.hidden=true;
      status.textContent=data.length?'روز مناسب را در تقویم انتخاب کنید.':(notice||'برای این مشاور در این بازه زمانی ساعت آزاد یافت نشد. بازهٔ بعدی را بررسی کنید.');
      const byDay=new Map();for(const row of data){const d=localDay(new Date(row.start),zone());if(!byDay.has(d))byDay.set(d,[]);byDay.get(d).push(row);}
      const title=document.createElement('h3');title.textContent='تقویم نوبت‌های آزاد';calendar.append(title);
      if(!data.length){const empty=document.createElement('p');empty.className='ensha-phone-empty';empty.textContent=status.textContent;calendar.append(empty);}
      const pager=document.createElement('div');pager.className='ensha-phone-pager';
      const previous=document.createElement('button');previous.type='button';previous.textContent='۳۰ روز پیش';previous.disabled=rangePage===0;previous.addEventListener('click',()=>loadAvailability(chosen,rangePage-1));
      const next=document.createElement('button');next.type='button';next.textContent='۳۰ روز بعد';next.disabled=rangePage>=Math.max(1,cfg.maxPages||4)-1;next.addEventListener('click',()=>loadAvailability(chosen,rangePage+1));
      pager.append(previous,next);calendar.append(pager);
      const grid=document.createElement('div');grid.className='ensha-phone-days';calendar.append(grid);
      for(let d=new Date(from+'T12:00:00Z'),end=new Date(to+'T12:00:00Z');d<=end;d=new Date(d.getTime()+86400000)){
        const items=byDay.get(localDay(d,zone()))||[];const b=document.createElement('button');b.type='button';b.className='ensha-phone-day';b.textContent=jalali(zone()).format(d);b.disabled=!items.length;
        b.setAttribute('aria-label',b.textContent+(items.length?'، '+num.format(items.length)+' زمان آزاد':'، بدون زمان آزاد'));
        b.addEventListener('click',()=>{grid.querySelectorAll('[aria-pressed]').forEach(e=>e.setAttribute('aria-pressed','false'));b.setAttribute('aria-pressed','true');slots.replaceChildren();form.hidden=true;
          for(const item of items){const s=document.createElement('button');s.type='button';s.className='ensha-phone-time';s.textContent=clock(zone()).format(new Date(item.start))+' · '+num.format(item.amount)+' ریال';
            s.addEventListener('click',()=>{slot=item;person=chosen;holdKey=idempotency();paymentKey=idempotency();form.hidden=false;
              summary.textContent=chosen.name+' | '+jalali(zone()).format(new Date(item.start))+' '+clock(zone()).format(new Date(item.start))+' | '+num.format(item.amount)+' ریال';form.scrollIntoView({behavior:'smooth',block:'nearest'});});slots.append(s);}
        });grid.append(b);
      }
      grid.querySelector('button:not(:disabled)')?.click();
    }
    const tile=(name,action,kind='')=>{
      const button=document.createElement('button');button.type='button';button.className='ensha-phone-tile';
      const label=document.createElement('strong');label.textContent=name;button.append(label);
      if(kind){const caption=document.createElement('small');caption.textContent=kind;button.append(caption);}
      button.addEventListener('click',action);tiles.append(button);
    };
    function breadcrumbs(items){crumbs.replaceChildren();items.forEach(([label,action],index)=>{
      if(index){const divider=document.createElement('span');divider.textContent='‹';divider.setAttribute('aria-hidden','true');crumbs.append(divider);}
      if(action){const button=document.createElement('button');button.type='button';button.textContent=label;button.addEventListener('click',action);crumbs.append(button);}
      else{const current=document.createElement('span');current.textContent=label;current.setAttribute('aria-current','step');crumbs.append(current);}
    });}
    const centreName=()=>branches.find(b=>String(b.id)===branchId)?.name||'مرکز';
    function showCentres(){clear();people.replaceChildren();tiles.replaceChildren();branchId='';categoryId='';topicId='';path=[];
      breadcrumbs([['مراکز']]);branches.filter(b=>!fixedCentre||Number(b.id)===fixedCentre).forEach(b=>tile(b.name,()=>selectCentre(b.id),'مرکز مشاوره'));
      status.textContent=branches.length?'مرکز مورد نظر را انتخاب کنید.':'مرکز متصلِ دارای نوبت‌دهی تلفنی یافت نشد.';
    }
    async function selectCentre(id){clear();people.replaceChildren();tiles.replaceChildren();branchId=String(id);categoryId='';topicId='';path=[];
      breadcrumbs([['مراکز',showCentres],[centreName()]]);const token=seq;status.textContent='در حال دریافت دسته‌ها…';
      try{const result=await api('catalog/categories',{branch_id:branchId});if(token!==seq)return;
        categories=Array.isArray(result.data)?result.data:[];showCategory(null);
      }catch(error){if(token===seq)status.textContent=error.message;}
    }
    function showCategory(parent){clear();people.replaceChildren();tiles.replaceChildren();categoryId='';topicId='';
      if(parent===null)path=[];else {const index=path.findIndex(x=>String(x.id)===String(parent.id));path=index>=0?path.slice(0,index+1):[...path,parent];}
      breadcrumbs([['مراکز',showCentres],[centreName(),()=>selectCentre(branchId)],...path.map((item,i)=>[item.name,i===path.length-1?null:()=>showCategory(item)])]);
      const known=new Set(categories.map(x=>String(x.id)));
      let children=categories.filter(x=>parent?String(x.parent_id)===String(parent.id)&&!path.some(item=>String(item.id)===String(x.id)):!x.parent_id||!known.has(String(x.parent_id))||String(x.parent_id)===String(x.id));
      if(parent===null&&!children.length)children=categories;
      children.forEach(c=>tile(c.name,()=>showCategory(c),(categories.some(x=>String(x.parent_id)===String(c.id))?'دسته‌ها و مشاوره‌ها':'مشاوره‌ها')));
      if(parent){(parent.topics||[]).forEach(t=>tile(t.name,()=>selectTopic(parent,t),t.telephone?'نوبت تلفنی':'معرفی مشاوران'));}
      status.textContent=children.length||parent?.topics?.length?'دسته یا عنوان مشاوره را انتخاب کنید.':'برای این دسته هنوز زیر‌دسته یا مشاوره‌ای ثبت نشده است.';
    }
    async function selectTopic(category,topic){clear();tiles.replaceChildren();people.replaceChildren();categoryId=String(category.id);topicId=String(topic.id);
      breadcrumbs([['مراکز',showCentres],[centreName(),()=>selectCentre(branchId)],...path.map(c=>[c.name,()=>showCategory(c)]),[topic.name]]);
      const back=document.createElement('button');back.type='button';back.className='ensha-phone-back';back.textContent='بازگشت به مشاوره‌ها';back.addEventListener('click',()=>showCategory(category));tiles.append(back);
      if(!topic.telephone){showPeople(topic.counselors||[],false,topic.counselors?.length?'این موضوع در تنظیمات مرکز برای نوبت تلفنی فعال نشده است.':'این مشاوره هنوز مشاور فعالی ندارد.');return;}
      const token=seq;status.textContent='در حال دریافت مشاوران قابل رزرو…';
      try{const result=await api('catalog/counselors',{branch_id:branchId,category_id:categoryId,topic_id:topicId});
        if(token!==seq)return;const available=result.data||[],directory=topic.counselors||[];
        const ids=new Set(available.map(x=>String(x.id))),merged=new Map(directory.map(p=>[String(p.id),p]));
        available.forEach(p=>merged.set(String(p.id),{...(merged.get(String(p.id))||{}),...p}));
        showPeople([...merged.values()],ids,merged.size?(available.length?'مشاور را انتخاب کنید.':'مشاوران این عنوان ثبت شده‌اند، اما مسیر رزرو تلفنی این مرکز برایشان فعال نیست.'):'این مشاوره ثبت شده است، اما هنوز مشاور فعالی به آن اختصاص داده نشده است.');
      }catch(error){if(token===seq)showPeople(topic.counselors||[],false,error.message);}
    }
    function showPeople(rows,bookable,message){people.replaceChildren();clear();status.textContent=message;
      for(const p of rows){const card=document.createElement('article');card.className='ensha-phone-card';
        if(p.avatar_url){const img=document.createElement('img');img.src=p.avatar_url;img.alt='تصویر '+p.name;img.loading='lazy';card.append(img);}
        else{const avatar=document.createElement('span');avatar.className='ensha-phone-avatar';avatar.textContent=(p.name||'م').trim().slice(0,1);avatar.setAttribute('aria-hidden','true');card.append(avatar);}
        const body=document.createElement('div');body.className='ensha-phone-card-body';const h=document.createElement('h3');h.textContent=p.name;body.append(h);
        if(p.title||p.specialty){const detail=document.createElement('p');detail.textContent=p.title||p.specialty;body.append(detail);}
        if(p.short_bio){const bio=document.createElement('p');bio.textContent=p.short_bio;body.append(bio);}
        const actions=document.createElement('div');actions.className='ensha-phone-actions';const intro=document.createElement('button');intro.type='button';intro.textContent='معرفی مشاور';
        const panel=document.createElement('div');panel.className='ensha-phone-intro';panel.hidden=true;intro.setAttribute('aria-expanded','false');
        intro.addEventListener('click',async()=>{if(!panel.hidden){panel.hidden=true;intro.setAttribute('aria-expanded','false');intro.textContent='معرفی مشاور';return;}
          panel.hidden=false;intro.setAttribute('aria-expanded','true');intro.textContent='بستن معرفی';
          if(panel.dataset.loaded)return;
          if(p.profile_public===false){panel.textContent='معرفی عمومی این مشاور هنوز منتشر نشده است.';panel.dataset.loaded='1';return;}
          panel.textContent='در حال دریافت معرفی…';
          try{const response=await api('catalog/profile',{branch_id:branchId,counselor_id:p.id});panel.replaceChildren();
            const profile=response.data||{};const fields=[['درباره مشاور',profile.biography||profile.short_bio],['تحصیلات',profile.education],['سوابق',profile.experience],['رویکرد مشاوره',profile.therapeutic_approach],['شماره پروانه',profile.license_number],['توضیح رزرو',profile.booking_notice]];
            for(const [label,value] of fields)if(value){const section=document.createElement('section'),heading=document.createElement('h4'),content=document.createElement('div');heading.textContent=label;content.className='ensha-phone-richtext';
              if(['درباره مشاور','تحصیلات','سوابق','رویکرد مشاوره','توضیح رزرو'].includes(label))content.innerHTML=String(value);
              else content.textContent=String(value);
              section.append(heading,content);panel.append(section);}
            if(!panel.childNodes.length)panel.textContent='هنوز معرفی تکمیلی برای این مشاور ثبت نشده است.';panel.dataset.loaded='1';
          }catch(error){panel.textContent=error.message;}
        });actions.append(intro);
        if(bookable instanceof Set?bookable.has(String(p.id)):bookable){const book=document.createElement('button');book.type='button';book.textContent='گرفتن نوبت و دیدن ساعت‌ها';book.addEventListener('click',()=>loadAvailability(p,0));actions.append(book);}
        else{const note=document.createElement('small');note.className='ensha-phone-unavailable';note.textContent=topicId && !categories.find(c=>String(c.id)===categoryId)?.topics?.find(t=>String(t.id)===topicId)?.telephone?'نوبت تلفنی این موضوع فعال نیست.':'هنوز ساعت تلفنی قابل رزرو برای این مسیر فعال نشده است.';actions.append(note);}
        body.append(actions,panel);card.append(body);people.append(card);
      }
    }
    form.addEventListener('submit',async event=>{event.preventDefault();if(!slot)return;if(!cfg.logged){const link=document.createElement('a');link.href=cfg.login;link.textContent='برای پرداخت وارد حساب شوید.';status.replaceChildren(link);return;}
      const button=form.querySelector('button[type=submit]');button.disabled=true;status.textContent='در حال نگهداری نوبت و اتصال به درگاه…';let heldId=null;
      try{const hold=await api('hold',{branch_id:Number(branchId),category_id:Number(categoryId),topic_id:Number(topicId),counselor_id:Number(person.id),slot_id:Number(slot.id),phone:form.elements.phone.value.trim(),notes:form.elements.notes.value.trim(),idempotency_key:holdKey},'POST');heldId=hold.booking.id;
        const result=await api('checkout',{booking_id:hold.booking.id,return_url:location.origin+location.pathname,idempotency_key:paymentKey},'POST');
        if(new URL(result.redirect_url).origin!=='https://www.zarinpal.com')throw new Error('نشانی درگاه معتبر نیست.');location.assign(result.redirect_url);
      }catch(e){status.textContent=e.message;button.disabled=false;
        if(heldId){const cancel=document.createElement('button');cancel.type='button';cancel.textContent='آزاد کردن زمان نگهداری‌شده';
          cancel.addEventListener('click',async()=>{cancel.disabled=true;try{await api('cancel-hold',{booking_id:heldId,idempotency_key:idempotency()},'POST');status.textContent='زمان آزاد شد. برای رزرو جدید، دوباره زمان را انتخاب کنید.';clear();}
            catch(error){status.textContent=error.message;cancel.disabled=false;}});status.append(cancel);}
      }});
    api('catalog/branches').then(result=>{branches=result.data||[];
      if(fixedCentre){const match=branches.find(b=>Number(b.id)===fixedCentre);if(match)selectCentre(match.id);else status.textContent='مرکز تعیین‌شده فعال یا متصل نیست.';}
      else showCentres();
    }).catch(error=>{status.textContent=error.message;});
  }
  document.querySelectorAll('[data-ensha-phone-catalog]').forEach(init);
})();
