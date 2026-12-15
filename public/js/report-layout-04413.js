/* EN SHA Report Studio 0.44.13 — persistent multi-column rows and safe CSS editing. */
(()=>{'use strict';
const api=window.EnshaStudioLayoutApi,root=document.getElementById('report-studio');
if(!api||!root)return;
const canvas=root.querySelector('[data-report-canvas]');
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const validateCss=(css,maximum)=>String(css||'').length<=maximum&&!/[<>]|@import|url\s*\(|expression\s*\(|javascript\s*:|behavior\s*:|\\(?:0|3c|3e)/i.test(css||'');
const id=()=>`layout_${crypto.randomUUID().replaceAll('-','').slice(0,10)}`;
const state=()=>api.getState();
let source=null;
function makeDialog(title,markup,save){
 let modal=document.querySelector('[data-layout-dialog]');
 if(!modal){modal=document.createElement('dialog');modal.className='studio-dialog studio-layout-dialog';modal.dataset.layoutDialog='';root.appendChild(modal);}
 modal.innerHTML=`<header><b>${esc(title)}</b><button type="button" data-layout-close aria-label="بستن">×</button></header><div class="layout-dialog-body">${markup}</div><footer><button type="button" data-layout-cancel>انصراف</button><button type="button" data-layout-save class="studio-primary">ذخیره تنظیمات</button></footer>`;
 modal.querySelector('[data-layout-close]').onclick=modal.querySelector('[data-layout-cancel]').onclick=()=>modal.close();
 modal.querySelector('[data-layout-save]').onclick=()=>{try{save(modal);modal.close();}catch(e){api.message(e.message,true);}};
 modal.showModal();
}
function editGlobal(){makeDialog('CSS اختصاصی صفحه گزارش',`<p class="studio-note">قوانین CSS مخصوص گزارش را اینجا بنویسید. مثال: <code dir="ltr">.report-paper h2 { font-size: 13px; }</code>؛ نشانی خارجی، import و کد اجرایی پذیرفته نمی‌شود.</p><textarea class="layout-code" rows="13" data-layout-css dir="ltr" spellcheck="false" placeholder=".report-paper .report-block h2 { font-size: 12px; }">${esc(state().page.custom_css||'')}</textarea><small>حداکثر ۱۲٬۰۰۰ نویسه. در طراحی، خروجی چاپی و سند ثبت‌شده اعمال می‌شود.</small>`,modal=>{
 const css=modal.querySelector('[data-layout-css]').value;
 if(!validateCss(css,12000))throw Error('CSS نامعتبر است؛ import، url، HTML و کد اجرایی مجاز نیستند.');
 api.mutate(()=>state().page.custom_css=css);
 });}
function editRow(rowId){const row=state().layout_rows.find(r=>r.id===rowId);if(!row)return;
 const options={12:'۱۰۰٪', '6,6':'۵۰/۵۰','4,8':'۳۳/۶۷','8,4':'۶۷/۳۳','4,4,4':'سه ستون مساوی','3,6,3':'۲۵/۵۰/۲۵','3,3,3,3':'چهار ستون مساوی'};
 const key=row.columns.join(',');
 makeDialog('چیدمان و CSS ردیف',`<p class="studio-note">تغییر تعداد ستون‌ها، بلوک‌های ستون‌های حذف‌شده را به آخرین ستون منتقل می‌کند.</p><label>نسبت تقسیم عرض<select data-row-pattern>${Object.entries(options).map(([v,t])=>`<option value="${v}" ${v===key?'selected':''}>${t}</option>`).join('')}</select></label><label>CSS اختصاصی ردیف (فقط اعلان‌های CSS)<textarea class="layout-code" data-row-css rows="7" dir="ltr" placeholder="background:#fff; padding:8px; border:1px solid #e2e8f0;">${esc(row.custom_css||'')}</textarea></label>`,dlg=>{
 const columns=dlg.querySelector('[data-row-pattern]').value.split(',').map(Number);
 const css=dlg.querySelector('[data-row-css]').value;
 if(!validateCss(css,4000)||/[{}]/.test(css))throw Error('CSS ردیف باید فقط مجموعه‌ای از خاصیت‌ها باشد (بدون آکولاد یا URL).');
 api.mutate(()=>{row.columns=columns;row.custom_css=css;state().blocks.filter(b=>b.layout_row_id===row.id).forEach(b=>b.layout_col=Math.min(Number(b.layout_col)||0,columns.length-1));});
 });}
function makeRow(columns){api.mutate(()=>{state().layout_rows.push({id:id(),columns,custom_css:''});});root.querySelector('[data-mode]').textContent='ردیف جدید اضافه شد؛ بلوک را داخل ستون بکشید.';}
function applyMove(blockId,rowId,col,targetId){api.mutate(()=>{
 const list=state().blocks,index=list.findIndex(b=>b.id===blockId);
 if(index<0)return;
 const item=list.splice(index,1)[0];item.layout_row_id=rowId||null;item.layout_col=Number(col)||0;
 const targetIndex=targetId?list.findIndex(b=>b.id===targetId):-1;
 list.splice(targetIndex>=0?targetIndex:list.length,0,item);
 });}
function addToSlot(type,rowId,col){api.addBlock(type);const b=api.getSelected();if(b)applyMove(b.id,rowId,col,null);}
function addResourceToSlot(encoded,rowId,col){
 let item;try{item=JSON.parse(encoded);}catch{return;}
 const st=state(), variable=(st.published_variables||[]).find(v=>v.key===item.key), input=(st.inputs||[]).find(v=>v.key===item.key);
 let type='text',dataset=null,path=null,title='';
 if(item.kind==='table'){type='dataset';dataset=item.key;title=st.data_tables.find(t=>t.name===item.key)?.title||item.key;}
 else if(item.kind==='var' && variable){type=variable.type==='table'?'dataset':variable.type==='number'?'card':'text';path='vars.'+item.key;title=variable.title;if(type==='dataset')dataset=path;}
 else if(item.kind==='input' && input){type=input.type==='number'?'card':'text';path='inputs.'+item.key;title=input.label;}
 else if(item.kind==='person-profile'){path='persons.'+item.slot+'.profile_fields.'+item.key;title=item.key;}
 else if(item.kind==='profile'){path='persons.person_1.profile_fields.'+item.key;title=item.key;}
 else return;
 api.addBlock(type);const added=api.getSelected();if(!added)return;
 api.mutate(()=>{added.title=title;if(dataset)added.dataset=dataset;
  if(type==='card')added.value_path=path;
  if(type==='text')added.text='{{ '+path+' }}';
  added.layout_row_id=rowId;added.layout_col=Number(col);
 });
}
const resources=root.querySelector('[data-pro-resources]');
if(resources){
 resources.addEventListener('pointerover',()=>resources.querySelectorAll('[data-design-table],[data-design-var],[data-design-input],[data-design-profile],[data-design-person-profile]').forEach(b=>b.draggable=true));
 resources.addEventListener('dragstart',e=>{const btn=e.target.closest('[data-design-table],[data-design-var],[data-design-input],[data-design-profile],[data-design-person-profile]');if(!btn)return;
  const kind=btn.dataset.designTable?'table':btn.dataset.designVar?'var':btn.dataset.designInput?'input':btn.dataset.designPersonProfile?'person-profile':'profile';
  const key=btn.dataset.designTable||btn.dataset.designVar||btn.dataset.designInput||btn.dataset.designField||btn.dataset.designProfile;
  e.dataTransfer.setData('application/ensha-resource',JSON.stringify({kind,key,slot:btn.dataset.designPersonProfile||null}));e.dataTransfer.effectAllowed='copy';
 });
}
function clearHighlight(){canvas.querySelectorAll('.layout-hover').forEach(e=>e.classList.remove('layout-hover'));}
root.querySelectorAll('[data-layout-preset]').forEach(btn=>btn.addEventListener('click',()=>makeRow(btn.dataset.layoutPreset.split(',').map(Number))));
root.querySelector('[data-layout-global-css]')?.addEventListener('click',editGlobal);
root.querySelector('[data-layout-toolbar]')?.addEventListener('click',e=>{if(e.target.closest('[data-layout-preset]'))return;});
canvas.addEventListener('click',e=>{
 const control=e.target.closest('[data-layout-row-up],[data-layout-row-down],[data-layout-row-edit],[data-layout-row-remove]');if(!control)return;
 e.preventDefault();e.stopImmediatePropagation();
 const up=control.dataset.layoutRowUp,down=control.dataset.layoutRowDown,edit=control.dataset.layoutRowEdit,remove=control.dataset.layoutRowRemove;
 if(edit)return editRow(edit);
 if(remove){if(!confirm('ردیف حذف شود؟ بلوک‌ها حذف نمی‌شوند و به محتوای آزاد منتقل می‌شوند.'))return;api.mutate(()=>{state().layout_rows=state().layout_rows.filter(r=>r.id!==remove);state().blocks.filter(b=>b.layout_row_id===remove).forEach(b=>{b.layout_row_id=null;b.layout_col=0;});});return;}
 const rowId=up||down,index=state().layout_rows.findIndex(r=>r.id===rowId),move=up?-1:1;
 if(index<0||index+move<0||index+move>=state().layout_rows.length)return;
 api.mutate(()=>{const rows=state().layout_rows;[rows[index],rows[index+move]]=[rows[index+move],rows[index]];});
},true);
canvas.addEventListener('dragstart',e=>{
 const block=e.target.closest('[data-report-block]');if(!block)return;
 source=block.dataset.reportBlock;
 e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('application/ensha-layout-block',source);
 e.dataTransfer.setData('text/plain',source);
});
canvas.addEventListener('dragover',e=>{
 const slot=e.target.closest('[data-layout-slot]'),block=e.target.closest('[data-report-block]');
 if(!slot&&!block)return;
 e.preventDefault();e.dataTransfer.dropEffect='move';clearHighlight();(slot||block).classList.add('layout-hover');
});
canvas.addEventListener('dragleave',e=>{if(!canvas.contains(e.relatedTarget))clearHighlight();});
canvas.addEventListener('dragend',()=>{source=null;clearHighlight();});
canvas.addEventListener('drop',e=>{
 const slot=e.target.closest('[data-layout-slot]'),block=e.target.closest('[data-report-block]');
 const type=e.dataTransfer.getData('application/ensha-block');
 const id=e.dataTransfer.getData('application/ensha-layout-block')||e.dataTransfer.getData('application/ensha-layer')||source;
 const resource=e.dataTransfer.getData('application/ensha-resource');
 if(!slot&&!id&&!resource)return;
 e.preventDefault();e.stopImmediatePropagation();clearHighlight();
 if(slot){const rowId=slot.dataset.layoutSlot,col=Number(slot.dataset.layoutCol);
   if(resource)addResourceToSlot(resource,rowId,col);
   else if(type)addToSlot(type,rowId,col);
   else if(id)applyMove(id,rowId,col,block?.dataset.reportBlock===id?null:block?.dataset.reportBlock);
 }else if(id)applyMove(id,null,0,block?.dataset.reportBlock===id?null:block?.dataset.reportBlock);
 source=null;
},true);
// Every editable block is keyboard reachable and draggable. The editor itself decides when the selection changes.
const markDraggable=()=>{canvas.querySelectorAll('[data-report-block]').forEach(b=>{if(b.draggable!==true){b.draggable=true;b.tabIndex=0;b.title='برای جابه‌جایی بکشید؛ تنظیمات مکان در پنل نیز موجود است.';}});};
const observer=new MutationObserver(markDraggable);observer.observe(canvas,{childList:true,subtree:true});markDraggable();
function onProperties(host,b){
 if(!b)return;
 const wrapper=document.createElement('div');wrapper.className='layout-block-properties';
 const rows=state().layout_rows||[];
 const row=rows.find(r=>r.id===b.layout_row_id);
 wrapper.innerHTML=`<h4>چیدمان و CSS بلوک</h4><p class="studio-note">بلوک را با ماوس به ستون موردنظر بکشید، یا مکان آن را از اینجا تعیین کنید.</p><label>ردیف<select data-layout-block-row><option value="">محتوای آزاد (بدون ردیف)</option>${rows.map((r,i)=>`<option value="${esc(r.id)}" ${b.layout_row_id===r.id?'selected':''}>ردیف ${i+1} · ${r.columns.length} ستون</option>`).join('')}</select></label><label>ستون<select data-layout-block-col ${!row?'disabled':''}>${(row?.columns||[1]).map((_,i)=>`<option value="${i}" ${Number(b.layout_col||0)===i?'selected':''}>ستون ${i+1}</option>`).join('')}</select></label><label>CSS اختصاصی همین بلوک<textarea rows="6" spellcheck="false" dir="ltr" data-layout-block-css placeholder="padding: 8px; font-size:12px; border:1px solid #eee;">${esc(b.custom_css||'')}</textarea></label><small>فقط اعلان‌های CSS؛ حداکثر ۴۰۰۰ نویسه</small>`;
 host.appendChild(wrapper);
 wrapper.querySelector('[data-layout-block-row]').addEventListener('change',e=>{applyMove(b.id,e.target.value,0,null);api.properties();});
 wrapper.querySelector('[data-layout-block-col]').addEventListener('change',e=>{applyMove(b.id,b.layout_row_id,Number(e.target.value),null);api.properties();});
 wrapper.querySelector('[data-layout-block-css]').addEventListener('change',e=>{const css=e.target.value;if(!validateCss(css,4000)||/[{}]/.test(css)){api.message('CSS بلوک باید فقط خاصیت‌ها باشد و از URL یا آکولاد استفاده نکند.',true);return;}api.mutate(()=>{b.custom_css=css;});});
}
window.EnshaStudioLayout={onProperties};
api.properties();
})();
