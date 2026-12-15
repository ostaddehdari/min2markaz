(() => {
  'use strict';
  const root = document.getElementById('test-studio');
  const bridge = window.EnshaAssessmentThemeBridge;
  if (!root || !bridge) return;
  const dialog = root.querySelector('[data-theme-dialog]');
  const host = dialog.querySelector('[data-theme-fields]');
  const token = document.querySelector('meta[name=csrf-token]')?.content || '';
  const fields = [
    ['background','پس‌زمینه','#f5f8f4'],['surface','پس‌زمینهٔ سؤال','#ffffff'],
    ['text','رنگ متن','#243e37'],['accent','رنگ تأکیدی','#187766'],
    ['button','رنگ دکمه','#187766'],['button_text','متن دکمه','#ffffff'],
    ['option_background','پس‌زمینهٔ گزینه','#ffffff'],['option_text','متن گزینه','#243e37']
  ];
  let templates = [], selected = '';
  const status = text => { host.querySelector('[data-theme-status]').textContent = text; };
  const escape = text => String(text ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  function read() {
    const theme = Object.fromEntries(fields.map(([key]) => [key, host.querySelector(`[name="theme_${key}"]`).value]));
    theme.background_image = host.querySelector('[name=background_image]').value.trim();
    theme.effect = host.querySelector('[name=effect]').value;
    return {theme, choice_layout:host.querySelector('[name=choice_layout]').value};
  }
  function fill(appearance = {}) {
    fields.forEach(([key,,fallback]) => { host.querySelector(`[name="theme_${key}"]`).value = /^#[a-f0-9]{6}$/i.test(appearance.theme?.[key] || '') ? appearance.theme[key] : fallback; });
    host.querySelector('[name=background_image]').value = appearance.theme?.background_image || '';
    host.querySelector('[name=effect]').value = appearance.theme?.effect || 'none';
    host.querySelector('[name=choice_layout]').value = appearance.choice_layout || 'stack';
    preview();
  }
  function preview() {
    const sample = host.querySelector('[data-theme-preview]');
    EnshaAssessment.applyAppearance(sample, read());
  }
  async function request(url, method = 'GET', body = null) {
    const response = await fetch(url, {method, credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':token,...(body instanceof FormData?{}:{'Content-Type':'application/json'})},body:body instanceof FormData?body:body?JSON.stringify(body):undefined});
    const payload = await response.json();
    if (!response.ok) throw new Error(Object.values(payload.errors || {}).flat()[0] || payload.message || 'درخواست انجام نشد.');
    return payload;
  }
  function list() {
    const picker = host.querySelector('[data-theme-list]');
    picker.innerHTML = '<option value="">قالب ذخیره‌شده را انتخاب کنید</option>' + templates.map(t => `<option value="${t.id}">${escape(t.name)}</option>`).join('');
    picker.value = selected;
  }
  function render() {
    host.innerHTML = `<p class="studio-note">${bridge.editable?'اعمال قالب، تغییرات پیش‌نویس را ذخیره می‌کند.':'این نسخه منتشر و قفل شده است. با اعمال قالب، بازنگری قابل ویرایش ساخته می‌شود؛ برای نمایش قالب به مراجعان، آن را منتشر کنید.'} قالب‌های ذخیره‌شده برای آزمون‌های دیگر همین مرکز نیز در دسترس‌اند.</p>
      <label>قالب‌های این مرکز<select data-theme-list></select></label>
      <div class="studio-theme-fields">${fields.map(([key,label])=>`<label>${label}<input type="color" name="theme_${key}"></label>`).join('')}
      <label class="studio-theme-span">تصویر پس‌زمینه (نشانی HTTPS)<input type="url" name="background_image" dir="ltr" placeholder="https://…"></label>
      <label class="studio-theme-span">بارگذاری تصویر پس‌زمینه JPG، PNG یا WebP (حداکثر ۳ مگابایت)<input type="file" data-background-file accept="image/jpeg,image/png,image/webp"></label>
      <label>افکت نمایش صفحه<select name="effect"><option value="none">بدون افکت</option><option value="fade">محو شدن</option><option value="slide">ورود از پایین</option><option value="zoom">بزرگ‌نمایی ملایم</option></select></label>
      <label>چیدمان گزینه‌ها<select name="choice_layout"><option value="stack">زیر هم</option><option value="row_mobile_two">دسکتاپ در یک ردیف؛ موبایل دو ستون</option></select></label></div>
      <div class="studio-theme-preview assessment-runner" style="--ensha-choice-count:2" data-theme-preview><section class="runner-section"><h3 class="runner-section-title">پیش‌نمایش قالب</h3><div class="runner-choices"><label class="runner-choice"><input type="radio" name="sample" checked> گزینهٔ اول</label><label class="runner-choice"><input type="radio" name="sample"> گزینهٔ دوم</label></div><button type="button">ادامه</button></section></div>
      <label>نام قالب برای ذخیره و استفادهٔ دوباره<input name="template_name" maxlength="120" placeholder="مثلاً فیروزه‌ای آرام"></label>
      <div class="studio-theme-actions"><button type="button" data-theme-apply class="studio-primary">${bridge.editable?'اعمال و ذخیره در آزمون':'اعمال در بازنگری آزمون'}</button><button type="button" data-theme-save>ذخیره به‌عنوان قالب جدید</button><button type="button" data-theme-update>ویرایش قالب انتخاب‌شده</button><button type="button" data-theme-delete class="studio-danger">حذف قالب انتخاب‌شده</button></div><p class="studio-theme-dialog-status" data-theme-status role="status"></p>`;
    list(); fill(bridge.get());
    host.querySelectorAll('input[type=color],input[name=background_image],select[name=effect],select[name=choice_layout]').forEach(e => e.addEventListener('input',preview));
    host.querySelector('[data-theme-list]').onchange = e => {
      selected = e.target.value;
      const template = templates.find(t => String(t.id) === selected);
      if (template) { host.querySelector('[name=template_name]').value = template.name; fill(template.appearance); }
    };
    host.querySelector('[data-background-file]').onchange = async e => {
      const file = e.target.files[0]; if (!file) return;
      if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size > 3 * 1024 * 1024) { status('فقط تصویر JPG، PNG یا WebP تا ۳ مگابایت مجاز است.'); return; }
      const data = new FormData(); data.append('image',file); data.append('centre_id',root.dataset.centreId);
      try { status('در حال بارگذاری تصویر…'); const result = await request(root.dataset.backgroundUpload,'POST',data);host.querySelector('[name=background_image]').value=result.url;preview();status('تصویر آماده است؛ قالب را ذخیره کنید.'); }
      catch (error) { status(error.message); }
    };
    host.querySelector('[data-theme-apply]').onclick = async e => {
      const button = e.currentTarget;
      button.disabled = true;
      try {
        if (bridge.editable) {
          bridge.apply(read());
          applyCanvas();
          const saved = await bridge.save();
          status(saved ? 'قالب در پیش‌نویس آزمون ذخیره شد. برای نمایش به مراجعان، نسخه را منتشر کنید.' : root.querySelector('[data-status]').textContent);
        } else {
          status('در حال ساخت بازنگری و اعمال قالب…');
          const result = await request(root.dataset.reviseUrl, 'POST', {appearance:read()});
          window.location.assign(result.url);
        }
      } catch (error) { status(error.message); }
      finally { button.disabled = false; }
    };
    host.querySelector('[data-theme-save]').onclick = () => saveTemplate(false);
    host.querySelector('[data-theme-update]').onclick = () => saveTemplate(true);
    host.querySelector('[data-theme-delete]').onclick = async () => {
      if (!selected || !confirm('این قالب ذخیره‌شده حذف شود؟ آزمون‌های قبلی بدون تغییر می‌مانند.')) return;
      try { await request(root.dataset.templateSave+'/'+selected+'?centre_id='+root.dataset.centreId,'DELETE');templates=templates.filter(t=>String(t.id)!==selected);selected='';list();status('قالب حذف شد.'); }
      catch(error){status(error.message);}
    };
  }
  async function saveTemplate(update) {
    const name = host.querySelector('[name=template_name]').value.trim();
    if (!name) {status('نام قالب را وارد کنید.');return;}
    if (update && !selected) {status('ابتدا یک قالب ذخیره‌شده را انتخاب کنید.');return;}
    try {const result=await request(root.dataset.templateSave+(update?'/'+selected:''),update?'PUT':'POST',{centre_id:Number(root.dataset.centreId),name,appearance:read()});
      templates=templates.filter(t=>t.id!==result.data.id).concat(result.data).sort((a,b)=>a.name.localeCompare(b.name,'fa'));selected=String(result.data.id);list();status('قالب ذخیره شد و برای آزمون‌های دیگر مرکز در دسترس است.');}
    catch(error){status(error.message);}
  }
  function applyCanvas() {
    const canvas = root.querySelector('[data-canvas]');
    if (canvas) {canvas.classList.add('assessment-runner'); EnshaAssessment.applyAppearance(canvas,bridge.get());}
  }
  root.querySelector('[data-theme-open]').onclick = async () => {
    selected='';render();dialog.showModal();
    try { const result=await request(root.dataset.templatesUrl);templates=result.data||[];list(); }
    catch(error){status(error.message);}
  };
  dialog.querySelector('[data-theme-close]').onclick=()=>dialog.close();
  applyCanvas();
  new MutationObserver(() => applyCanvas()).observe(root.querySelector('[data-canvas]'),{childList:true});
})();
