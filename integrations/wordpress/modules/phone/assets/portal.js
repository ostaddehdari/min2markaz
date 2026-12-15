(() => {
  const cfg=window.EnshaPhonePortal||{};
  const date=(value,zone='Asia/Tehran')=>new Intl.DateTimeFormat('fa-IR-u-ca-persian',{
    timeZone:zone,year:'numeric',month:'long',day:'numeric',weekday:'long',hour:'2-digit',minute:'2-digit'
  }).format(new Date(value));
  const number=new Intl.NumberFormat('fa-IR');
  const element=(tag,text)=>{const e=document.createElement(tag);e.textContent=text||'';return e;};
  async function api(path,body) {
    const response=await fetch(cfg.rest+path,{method:body?'POST':'GET',credentials:'same-origin',
      headers:{Accept:'application/json','X-WP-Nonce':cfg.nonce,...(body?{'Content-Type':'application/json'}:{})},
      ...(body?{body:JSON.stringify(body)}:{})});
    let data;try{data=await response.json();}catch{throw Error('پاسخ سامانه قابل خواندن نیست.');}
    if(!response.ok)throw Error(data.message||'درخواست ناموفق بود.');return data;
  }
  for(const root of document.querySelectorAll('[data-ensha-portal]')){
    const rows=root.querySelector('[data-portal-rows]'),status=root.querySelector('[data-portal-status]');
    if(!cfg.logged){
      const a=element('a','برای دیدن نوبت‌ها وارد حساب شوید.');a.href=cfg.login;rows.append(a);continue;
    }
    const load=async()=>{
      status.textContent='در حال دریافت نوبت‌ها…';
      try{const result=await api('portal');rows.replaceChildren();
        const all=[...(result.data||[]).map(x=>({...x,telephone:true})),...(result.historical||[]).map(x=>({...x,telephone:false}))];
        if(!all.length)rows.append(element('p','هنوز نوبتی برای این حساب ثبت نشده است.'));
        for(const item of all){const card=element('article');card.className='ensha-phone-appointment';
          card.append(element('h3',(item.number||'نوبت')+' · '+(item.counselor?.name||item.counselor||'مشاور')));
          const zone=item.timezone||'Asia/Tehran';
          const info=element('p',[(item.centre||''),item.topic?.name||item.topic||'',item.start?date(item.start,zone):'',item.status_label||item.status||''].filter(Boolean).join(' | '));card.append(info);
          card.append(element('p','وضعیت پرداخت: '+(item.payment_status||'ثبت نشده')+(item.amount!=null?' · '+number.format(item.amount)+' ریال':'')));
          if(item.booking_id){const receipt=element('button','رسید و وضعیت پرداخت');receipt.type='button';
            receipt.addEventListener('click',async()=>{try{const r=await api('receipt?booking_id='+encodeURIComponent(item.booking_id));
              const p=r.data;status.textContent='وضعیت: '+p.status+'؛ شماره پیگیری: '+(p.payment_reference||'ثبت نشده');}
              catch(e){status.textContent=e.message;}});card.append(receipt);}
          if(item.can_cancel&&item.booking_id){const cancel=element('button','لغو نگهداری نوبت');cancel.type='button';
            cancel.addEventListener('click',async()=>{if(!confirm('نگهداری این نوبت لغو شود؟'))return;
              cancel.disabled=true;try{await api('portal/'+encodeURIComponent(item.booking_id)+'/cancel',{
                idempotency_key:crypto.randomUUID().replaceAll('-','')});await load();status.textContent='نوبت لغو شد.';}
              catch(e){status.textContent=e.message;cancel.disabled=false;}});card.append(cancel);}
          if(item.can_reschedule&&item.booking_id&&item.branch_id&&item.category_id){const move=element('button','تغییر زمان پیش از پرداخت');move.type='button';
            move.addEventListener('click',async()=>{move.disabled=true;status.textContent='در حال دریافت زمان‌های آزاد…';
              try{const now=new Date(),from=now.toISOString().slice(0,10),to=new Date(now.getTime()+28*86400000).toISOString().slice(0,10);
                const query=new URLSearchParams({branch_id:item.centre_local_id,category_id:item.category_id,topic_id:item.topic_id,counselor_id:item.counselor_id,from,to});
                const response=await api('catalog/availability?'+query);const picker=element('select');picker.setAttribute('aria-label','زمان جدید');
                for(const slot of response.data||[]){const option=element('option',date(slot.start,zone)+' · '+number.format(slot.amount)+' ریال');option.value=slot.id;picker.append(option);}
                if(!picker.options.length){status.textContent='زمان آزاد یافت نشد.';return;}
                const button=element('button','ثبت زمان جدید');button.type='button';card.append(picker,button);
                button.addEventListener('click',async()=>{button.disabled=true;try{await api('portal/'+encodeURIComponent(item.booking_id)+'/reschedule',{
                  slot_id:Number(picker.value),idempotency_key:crypto.randomUUID().replaceAll('-','')});await load();status.textContent='زمان نگهداری تغییر کرد.';}
                  catch(e){status.textContent=e.message;button.disabled=false;}});status.textContent='زمان جدید را انتخاب کنید.';
              }catch(e){status.textContent=e.message;}finally{move.disabled=false;}});card.append(move);}
          rows.append(card);
        }
        status.textContent='';
      }catch(e){status.textContent=e.message;}
    };load();
  }
})();
