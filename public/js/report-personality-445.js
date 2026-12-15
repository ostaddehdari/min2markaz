(()=>{'use strict';
const root=document.getElementById('report-studio'),bridge=window.EnshaReportStudioBridge445;
if(!root||!bridge)return;
const button=root.querySelector('[data-personality-445-toggle]'),panel=root.querySelector('[data-personality-445-panel]');
if(!button||!panel)return;
const output=panel.querySelector('[data-personality-445-content]');
const names={reverse:'اصلاح پاسخ معکوس',weighted:'نمره وزنی',overall:'نمره کلی من / مردم',expected:'ارزش مورد انتظار تیپ',mirror:'نمره آینه',display:'تبدیل به مقیاس نمایشی',difference:'اختلاف جهت‌دار',difference_abs:'قدر مطلق اختلاف',final:'امتیاز نهایی صفت'};
const esc=x=>String(x??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function state(){return bridge.getState();}
function table(key){return(state().data_tables||[]).find(t=>t.name==='mm_'+key);}
function render(){const d=state(),formulas=d.personality_formulas||{},validation=table('trait_validation_map')?.rows||[],composites=table('composite_indices')?.rows||[],types=table('trait_type_values')?.rows||[];
output.innerHTML=`<header class="personality-445-head"><div><small>ENSHA · EXCEL CALCULATION ENGINE 0.44.5</small><h2>جداول ارزش، فرمول‌ها و طراحی واقعی</h2><p>هر دو گزارش از همین داده‌های مرتبط با قالب استفاده می‌کنند. تغییر فرمول پس از ذخیره قالب در اجرای بعدی اعمال می‌شود؛ گزارش‌های قبلی تغییر نمی‌کنند.</p></div><div><button type="button" data-p445-preview class="studio-primary">پیش‌نمایش واقعی</button><button type="button" data-p445-save>ذخیره تغییرات</button></div></header>
<div class="p445-stats"><span><b>${d.data_tables?.length||0}</b> جدول متصل</span><span><b>${types.length}</b> ارزش تیپی</span><span><b>${validation.length}</b> رابطه اعتبارسنجی</span><span><b>${composites.length}</b> شاخص ترکیبی</span><span><b>${Object.keys(formulas).length}</b> فرمول پایه</span></div>
<div class="p445-columns"><section><h3>فرمول‌های فعال و قابل ویرایش</h3><p>عبارت‌ها با مفسر امن عددی سرور اجرا می‌شوند؛ از <code dir="ltr">{variable}</code> برای ارجاع استفاده کنید.</p>
${Object.entries(names).map(([key,label])=>`<label class="p445-formula"><span>${esc(label)} <code dir="ltr">${key}</code></span><textarea dir="ltr" rows="2" data-p445-formula="${key}">${esc(formulas[key]||'')}</textarea></label>`).join('')}
</section><section><h3>جدول‌های مرجع مرتبط با قالب</h3><p>برای ویرایش هر جدول به تب «جدول‌های مرجع» بروید؛ امکان ذخیره نسخه در کتابخانه مرکز نیز وجود دارد.</p>
${(d.data_tables||[]).filter(t=>t.name.startsWith('mm_')).map(t=>`<div class="p445-table-row"><div><b>${esc(t.title)}</b><code dir="ltr">${esc(t.name)}</code><small>${t.rows?.length||0} ردیف · نسخه کتابخانه ${t.library_revision||1}</small></div><button data-p445-table="${esc(t.name)}" type="button">ویرایش جدول</button></div>`).join('')}
<h3>متغیرهای قابل استفاده در طراحی</h3><div class="p445-vars">${(d.published_variables||[]).map(v=>`<button type="button" data-p445-copy="${esc(v.key)}" title="کپی مسیر متغیر"><code dir="ltr">vars.${esc(v.key)}</code><span>${esc(v.title)}</span></button>`).join('')}</div>
</section></div>
<h3>۷۵ رابطه اعتبارسنجی مبتنی بر فرمول‌های اکسل</h3><p>ارجاعات در این جدول بر اساس <code>analysis_slot_id</code> هستند، نه شماره سؤال خام؛ برای ویرایش رابطه، جدول <code>mm_trait_validation_map</code> را باز کنید.</p>
<div class="p445-formula-list"><table><thead><tr><th>جایگاه</th><th>صفت</th><th>فرمول مردم</th><th>فرمول من</th></tr></thead><tbody>${validation.map(v=>`<tr><td>${esc(v.target_internal_trait_index)}</td><td>${esc(v.target_trait_title)}</td><td dir="ltr">${esc(v.people_excel_formula)}</td><td dir="ltr">${esc(v.self_excel_formula)}</td></tr>`).join('')}</tbody></table></div>
<h3>۱۲ شاخص مرکب</h3><div class="p445-formula-list"><table><thead><tr><th>عنوان</th><th>فرمول مرجع</th><th>تعداد مؤلفه</th></tr></thead><tbody>${composites.map(c=>`<tr><td>${esc(c.title)}</td><td dir="ltr">${esc(c.excel_formula||'فرمول موجود نیست')}</td><td>${c.sources?.length||0}</td></tr>`).join('')}</tbody></table></div>
<footer class="p445-help">نمره «عقل» در سند پیوست فرمول مصوب ندارد؛ هیچ مقدار حدسی برای آن محاسبه نمی‌شود. نمایش نتایج منوط به تکمیل دو آزمون و تیپ و درصد در پروفایل است.</footer>`;
output.querySelectorAll('[data-p445-formula]').forEach(el=>el.addEventListener('change',()=>bridge.mutate(()=>{d.personality_formulas??={};d.personality_formulas[el.dataset.p445Formula]=el.value.trim();})));
output.querySelectorAll('[data-p445-table]').forEach(el=>el.onclick=()=>{hide();dispatchEvent(new CustomEvent('ensha:edit-reference-445',{detail:{name:el.dataset.p445Table}}));});
output.querySelectorAll('[data-p445-copy]').forEach(el=>el.onclick=()=>{const v='vars.'+el.dataset.p445Copy;if(navigator.clipboard?.writeText)navigator.clipboard.writeText(v).then(()=>bridge.message('مسیر متغیر کپی شد.'));else bridge.message(v);});
output.querySelector('[data-p445-save]').onclick=()=>bridge.save();output.querySelector('[data-p445-preview]').onclick=()=>{hide();bridge.peopleDialog();};}
function hide(){panel.hidden=true;button.setAttribute('aria-expanded','false');}
function show(){panel.hidden=false;button.setAttribute('aria-expanded','true');render();}
button.addEventListener('click',()=>panel.hidden?show():hide());
root.querySelectorAll('[data-pro-tab]').forEach(el=>el.addEventListener('click',hide));
})();
