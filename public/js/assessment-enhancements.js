(()=>{
const root=document.querySelector('#assessment-editor');if(!root)return;
const status=document.querySelector('#assessment-editor-status');
const node=(tag,text)=>{const el=document.createElement(tag);if(text!==undefined)el.textContent=text;return el;};
const forms=new Map([...root.querySelectorAll('[data-question]')].map(q=>[q.dataset.question,q.querySelector('.assessment-question-form')]));
if(root.dataset.editable==='1')root.querySelectorAll('textarea[name=options_text]').forEach(source=>{
 const form=source.form,wrap=node('div'),table=node('table'),body=node('tbody'),head=node('tr');wrap.className='assessment-choice-editor';head.append(node('th','عنوان گزینه'),node('th','امتیاز'),node('th',''));table.append(head,body);
 const sync=()=>{source.value=[...body.rows].map(row=>row.querySelector('[data-option-label]').value+'|'+row.querySelector('[data-option-score]').value).join('\n');};
 const row=(label='',score='0')=>{const tr=node('tr'),a=node('td'),b=node('td'),c=node('td'),input=node('input'),num=node('input'),del=node('button');input.value=label;input.dataset.optionLabel='';input.setAttribute('aria-label','عنوان گزینه');num.type='number';num.step='any';num.value=score;num.dataset.optionScore='';num.setAttribute('aria-label','امتیاز گزینه');del.type='button';del.textContent='×';del.setAttribute('aria-label','حذف گزینه');del.onclick=()=>{tr.remove();sync();};input.oninput=num.oninput=sync;a.append(input);b.append(num);c.append(del);tr.append(a,b,c);body.append(tr);};
 const rebuild=()=>{body.replaceChildren();source.value.split(/\r?\n/).filter(x=>x.trim()).forEach(line=>{const parts=line.split('|');row(parts.slice(0,-1).join('|'),parts.at(-1));});};rebuild();source.addEventListener('input',rebuild);
 const add=node('button','+ افزودن گزینه');add.type='button';add.onclick=()=>{row();sync();};wrap.append(table,add);source.after(wrap);
 source.hidden=true;source.required=false;const help=source.parentElement.querySelector('small');if(help)help.textContent='عنوان و امتیاز هر گزینه را در جدول ویرایش کنید.';
 const reverse=form.elements.reverse_score,changeType=()=>{const type=form.elements.type.value,choices=['single_choice','multiple_choice','scale'].includes(type);wrap.hidden=!choices;if(reverse){reverse.disabled=!['single_choice','scale'].includes(type);if(reverse.disabled)reverse.checked=false;}};form.elements.type.addEventListener('change',changeType);changeType();form.addEventListener('submit',sync);
});
let busy=false;
root.querySelectorAll('[data-section-move]').forEach(button=>button.onclick=async()=>{
 if(busy)return;const section=button.closest('[data-section-card]'),list=section.parentElement,before=[...list.children],sections=[...list.querySelectorAll(':scope > [data-section-card]')],index=sections.indexOf(section),target=sections[index+Number(button.dataset.sectionMove)];if(!target)return;
 if(button.dataset.sectionMove==='-1')target.before(section);else target.after(section);busy=true;status.textContent='ذخیره ترتیب بخش‌ها…';
 try{const response=await fetch(root.dataset.sectionReorder,{method:'POST',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':root.dataset.csrf},body:JSON.stringify({ids:[...list.querySelectorAll(':scope > [data-section-card]')].map(s=>Number(s.dataset.sectionCard))})});if(!response.ok)throw Error('ذخیره ترتیب نشد.');status.textContent='ترتیب بخش‌ها ذخیره شد.';}catch(error){before.forEach(s=>list.append(s));status.textContent=error.message;}finally{busy=false;}
});
const dialog=document.querySelector('#assessment-preview'),content=dialog?.querySelector('[data-preview-content]');
document.querySelector('[data-assessment-preview]')?.addEventListener('click',()=>{
 content.replaceChildren();root.querySelectorAll('[data-section-card]').forEach(section=>{
 const block=node('section'),titleForm=section.querySelector('.assessment-side-form');block.append(node('h3',titleForm?.elements.title?.value||section.querySelector('h3').textContent),node('p',titleForm?.elements.instructions?.value||section.querySelector('.assessment-section-head p')?.textContent||''));
 section.querySelectorAll('[data-question]').forEach(question=>{
 const form=forms.get(question.dataset.question),field=node('fieldset'),prompt=form?.elements.prompt.value||question.querySelector('.assessment-question-head strong').textContent,type=form?.elements.type.value||question.dataset.questionType||'';field.append(node('legend',prompt+(form?.elements.is_required.checked?' *':'')));
 if(form&&['text','number'].includes(type)){const input=node(type==='text'?'textarea':'input');if(type==='number')input.type='number';input.setAttribute('aria-label',prompt);field.append(input);}else{
 const options=form?form.elements.options_text.value.split(/\r?\n/).filter(x=>x.trim()).map(line=>line.split('|').slice(0,-1).join('|')):[...question.querySelectorAll('.assessment-options li span')].map(s=>s.textContent);
 options.forEach(label=>{const row=node('label'),input=node('input');input.type=type==='multiple_choice'?'checkbox':'radio';input.name='preview-'+question.dataset.question;row.append(input,document.createTextNode(label));field.append(row);});if(!options.length)field.append(node('textarea'));
 }block.append(field);
 });content.append(block);
 });if(dialog.showModal)dialog.showModal();else dialog.setAttribute('open','');
});dialog?.querySelector('[data-preview-close]')?.addEventListener('click',()=>{if(dialog.close)dialog.close();else dialog.removeAttribute('open');});
})();
