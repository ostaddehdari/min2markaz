(()=>{'use strict';
const root=document.getElementById('report-studio'),bridge=window.EnshaReportStudioBridge445;
if(!root||!bridge)return;
const config=JSON.parse(document.getElementById('report-studio-data').textContent);
const button=root.querySelector('[data-report-ai-guide]'),importButton=root.querySelector('[data-report-ai-import]'),fileInput=root.querySelector('[data-report-ai-file]');
const download=(value,name)=>{const url=URL.createObjectURL(new Blob([JSON.stringify(value,null,2)],{type:'application/json;charset=utf-8'})),a=document.createElement('a');a.href=url;a.download=name;document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);};
const json=async url=>{const res=await fetch(url,{headers:{Accept:'application/json'},credentials:'same-origin'});const value=await res.json();if(!res.ok)throw Error(value.message||'دریافت جدول مرجع ممکن نشد.');return value;};
button?.addEventListener('click',async()=>{button.disabled=true;bridge.message('در حال آماده‌سازی راهنمای تحلیل و جدول‌های مرجع…');try{
const state=JSON.parse(JSON.stringify(bridge.getState()));const catalog=await json(config.urls.reference_tables+'?centre_id='+encodeURIComponent(config.centre_id));
const references=[];for(const entry of catalog.tables||[]){const full=await json(config.urls.reference_tables+'/'+encodeURIComponent(entry.public_id)+'?centre_id='+encodeURIComponent(config.centre_id));references.push(full.table);}
const guide={schema:'ensha-report-ai-v1',purpose:'راهنما و ورودی برای طراحی تحلیل؛ پاسخ باید با همین schema و definition کامل بازگردد.',centre_id:config.centre_id,
contract:{output_shape:{schema:'ensha-report-ai-v1',definition:'همه تنظیمات گزارش مطابق نمونه definition؛ جدول‌های جدید در definition.data_tables با columns و rows کامل قرار گیرند.'},
execution:'کد PHP خام اجرا نمی‌شود. محاسبات در زبان محدود Ensha Report Script، توسط مفسر امن PHP روی سرور اجرا می‌شود.',
audience:'definition.audience.person_slots: key,label,required,match,filters و assessment_selection: assessment_id,key,label,strategy,count,required؛ یک یا چند فرد و آزمون.',
inputs:'definition.inputs: key,label,type,required,default,options و منبع table_select؛ سقف ۳۰ ورودی.',
assessment_sources:'definition.sources: key,assessment_id,metric(score|group|question),group,question,attempt؛ فقط آزمون‌های فهرست available_assessments.',
data:'definition.data_tables: حداکثر ۲۰ جدول با name,title,columns:[{key,title,type}],rows:[{column_key:value}]. جدول‌های reference_tables تنها منبع نمونه هستند و برای ورود به گزارش باید در definition.data_tables قرار بگیرند.',
relations:'definition.relations: name,left,right,left_key,right_key,join(left|inner).',
scripts:'definition.script و definition.scripts:[{key,title,code,enabled}]. نمونه: const rows = tbl("scores", {where:[["scale","A"]]}); emit("total", tblSum("scores","value")); از let/const/function، tbl، tblOne، tblCount، tblSum، tblAvg، tblJoin، tblCreate، emit استفاده کنید. هیچ PHP، SQL، fetch یا eval ننویسید.',
visuals:'definition.blocks: id,type,title و ویژگی‌های هر بلوک. type های مجاز: profile,text,table,chart,metric,page_break,personality_compact,dataset,readiness,card,progress,person_card,callout,matrix,details. نمودار با chart_type و table_id به جدول گزارش وصل می‌شود.',
layout:'definition.page: size,orientation,margin,font_size,accent,header,footer,custom_css؛ definition.layout_rows و blocks.*.layout_row_id,layout_col؛ CSS باید مطابق محدودیت‌های برنامه باشد.',
limits:'فایل واردشونده حداکثر ۲ مگابایت؛ حداکثر ۶۰ بلوک، ۲۰ جدول و ۲۰۰۰ ردیف برای هر جدول؛ پیش از اعمال در سرور اعتبارسنجی می‌شود.',
workflow:'الگوریتم علمی و فایل Excel را جداگانه به هوش مصنوعی بدهید؛ جدول‌ها را از Excel به rows و columns تبدیل کند. شناسه آزمون‌ها را از available_assessments به کار ببرد. فقط JSON خروجی بدهد. پیش از استفاده واقعی، محاسبات را با نمونه‌های شناخته‌شده بررسی کنید.'},
available_assessments:config.assessments,available_profile_fields:config.profile_fields,accepted_fields:config.validation_rules,reference_tables:references,definition:state};
download(guide,'ensha-report-ai-guide.json');bridge.message('فایل راهنما، ورودی‌های فعلی و جدول‌های مرجع دریافت شد.');
}catch(error){bridge.message(error.message,true);}finally{button.disabled=false;}});
importButton?.addEventListener('click',()=>fileInput.click());
fileInput?.addEventListener('change',async()=>{const file=fileInput.files?.[0];if(!file)return;importButton.disabled=true;try{
if(file.size>2000000)throw Error('حجم فایل JSON باید کمتر از ۲ مگابایت باشد.');const payload=JSON.parse(await file.text());
if(!['ensha-report-ai-v1','ensha-report-v1'].includes(payload.schema)||!payload.definition||Array.isArray(payload.definition))throw Error('ساختار JSON تحلیل معتبر نیست.');
const response=await fetch(config.urls.validate_import,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify({centre_id:config.centre_id,definition:payload.definition})});const result=await response.json();
if(!response.ok)throw Error(Object.values(result.errors||{}).flat().join('؛ ')||result.message||'طرح در سرور معتبر شناخته نشد.');
if(confirm('تحلیل واردشده جایگزین طرح فعلی شود؟ تغییرات فعلی را پیش از ادامه ذخیره کنید.')){bridge.replace(result.definition);bridge.message('تحلیل وارد شد. پس از بررسی پیش‌نمایش، «ذخیره قالب» را بزنید.');}
}catch(error){bridge.message(error.message,true);}finally{fileInput.value='';importButton.disabled=false;}});
})();
