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
const capabilities=await json(config.urls.ai_capabilities);
const named=new Map((config.assessments||[]).map(a=>[Number(a.id),a]));
const profileNames=new Map((config.profile_fields||[]).map(f=>[f.key,f.label]));
const people=(state.audience?.person_slots||[]).map(slot=>({variable_key:slot.key,label:slot.label,required:slot.required,filters:slot.filters||[],profile_fields:(slot.profile_fields||[]).map(key=>({key,label:profileNames.get(key)||key}))}));
const tests=(state.audience?.assessment_selection||[]).map(policy=>({...policy,assessment_name:named.get(Number(policy.assessment_id))?.title||'آزمون حذف‌شده',assessment_code:named.get(Number(policy.assessment_id))?.code||null}));
const sourceVars=(state.sources||[]).map(source=>({...source,assessment_name:named.get(Number(source.assessment_id))?.title||'آزمون حذف‌شده',assessment_code:named.get(Number(source.assessment_id))?.code||null}));
const embedded=(state.data_tables||[]).map(table=>({name:table.name,title:table.title,columns:table.columns,rows_count:table.rows?.length||0,library_id:table.library_id||null,library_revision:table.library_revision||null}));
const codePath=state.personality_engine?.studio==='0.44.5'&&state.personality_engine?.engine==='PersonalityExcelEngine437'?'legacy_personality_engine':'report_script';
const formulas=(state.blocks||[]).flatMap(block=>[...(block.rows||[]).map(row=>({block_id:block.id,row_key:row.key,formula:row.formula})),...(block.columns||[]).filter(c=>c.formula).map(c=>({block_id:block.id,column_key:c.key,formula:c.formula})),...(['metric','card','progress'].includes(block.type)&&block.formula?[{block_id:block.id,formula:block.formula}]:[])]);
const guide={schema:'ensha-report-ai-v1',guide_version:2,purpose:'قرارداد ورودی و خروجی طراحی تحلیل؛ تنها definition معتبر درون همین JSON ایمپورت می‌شود.',centre_id:config.centre_id,
execution_path:codePath,execution_note:codePath==='report_script'?'definition.script و scripts به ترتیب اجرا می‌شوند. خروجی emit در vars قابل استفاده است.':'در این نسخهٔ قدیمی موتور اختصاصی شخصیت اجرا می‌شود و script عمومی نادیده گرفته می‌شود؛ برای تحلیل با اسکریپت از قالب عمومی جدید استفاده کنید.',
configured_variables:{defined_people:people,selected_people:bridge.getPeople?.()||[],actual_names_available:Boolean(bridge.getPeople?.()?.length),assessment_bindings:tests,assessment_sources:sourceVars,defined_inputs:state.inputs||[],profile_fields:config.profile_fields,published_outputs:state.published_variables||[],runtime_bindings:['inputs','inputs.report_ready','inputs.person_profiles','vars','people','persons','report']},
data_inventory:{system_tables:capabilities.system_tables,embedded_tables:embedded,reference_library:references.map(t=>({name:t.name,title:t.title,columns:t.columns,rows_count:t.rows?.length||0,revision:t.revision})),relations:state.relations||[]},
initial_code:{main:state.script||'',modules:state.scripts||[],block_formulas:formulas,personality_formulas:state.personality_formulas||{}},
initial_design:{page:state.page,layout_rows:state.layout_rows||[],blocks:state.blocks||[]},
capabilities,contract:{output_shape:{schema:'ensha-report-ai-v1',definition:'تعریف کامل معتبر، با همان ساختار definition موجود'},instructions:'کلیدهای definition را حفظ کنید؛ جداول Excel جدید را داخل definition.data_tables قرار دهید؛ محاسبات را با Ensha Report Script بنویسید؛ همه خروجی‌ها را با emit منتشر و به بلوک‌های طراحی وصل کنید. تنها JSON برگردانید. PHP خام اجرا نمی‌شود.'},
available_assessments:config.assessments,available_profile_fields:config.profile_fields,accepted_fields:config.validation_rules,reference_tables:references,definition:state};
download(guide,'ensha-report-ai-guide-v2.json');bridge.message('فهرست متغیرها، کد اولیه، جداول و راهنمای کامل طراحی دریافت شد.');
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
