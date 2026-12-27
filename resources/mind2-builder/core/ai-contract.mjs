import {registry,newDocument,validateDocument,isSlug} from './schema.mjs';
import {importWoact} from './import.mjs';
export const labels={page:'برگه',header:'هدر',footer:'فوتر'};
export function downloadJson(value,name){
 const a=document.createElement('a');const url=URL.createObjectURL(new Blob([JSON.stringify(value,null,2)],{type:'application/json'}));a.href=url;a.download=name+'.json';a.click();setTimeout(()=>URL.revokeObjectURL(url),2000);
}
export function documentEnvelope(title,slug,document){return {product:'mind2-document-export',schemaVersion:1,title,slug,document:validateDocument(document)}}
export function aiRequest({kind='page',title='',slug='new-page',brief='',pages=[],currentDocument=null,menus=[]}={}){
 const example=newDocument(kind);
 if(kind!=='page')example.conditions=[{scope:'entire_site',value:'',exclude:false}];
 return {product:'mind2-ai-request',aiContractVersion:1,language:'fa-IR',direction:'rtl',userBrief:brief,
 aiInstructions:[
 'طراحی حرفه‌ای، فارسی، راست‌چین، سازگار با دسکتاپ، تبلت و موبایل. فقط یک JSON معتبر، بدون Markdown یا توضیح برگردان.',
 'قالب دقیق خروجی outputContract است؛ product و schemaVersion را تغییر نده. عنوان فارسی و slug لاتین یکتا انتخاب کن. kind را مطابق درخواست حفظ کن.',
 'فقط widgetCatalog مجاز است؛ props فقط فیلدهای ویجت، style فقط styleSchema، settings فقط settingsSchema. نوع، حدود و enum دقیقاً رعایت شوند؛ همه کلیدهای نمونه node باقی بمانند.',
 'هر id در کل سند یکتا (حروف لاتین، عدد، خط فاصله یا زیرخط). حداکثر ۵۰۰ node، عمق ۱۲، فایل ۵۰۰ کیلوبایت. فرزند فقط در container؛ row فقط column؛ column فقط در row. ریشه هدر و فوتر فقط row.',
 'responsive فقط overrideهای tablet و mobile؛ desktop در style. visibility مقادیر boolean برای desktop/tablet/mobile. برای موبایل فاصله و فونت را جدا تنظیم کن.',
 'برای هدر و فوتر conditions: scope=entire_site با value خالی یا scope=page با slug از knownPages؛ exclude برای استثنا؛ priority بیشتر مقدم است. conditions خالی یعنی همه. هدر sticky و stickyMobile مجاز است.',
 'فقط لینک https/http یا مسیر داخلی مجاز، شناسه تصویر موجود در کتابخانه یا mediaId خالی. هیچ جاوااسکریپت، HTML خام، CSS خام، iframe، رمز، توکن یا داده واقعی بیمار تولید نکن.',
 'برای محتوا از ویجت‌های پویا مانند services/counselors/assessments/booking استفاده کن؛ داده‌های واقعی توسط API مرکز می‌آیند. برای منوی اصلی menuId=primary؛ زیرمنو‌ها در منوساز تنظیم می‌شوند.',
 'پس از import ابتدا پیش‌نمایش، ذخیره و سپس انتشار انجام می‌شود. هیچ داده عملیاتی یا آزمون بالینی جعلی را واقعی معرفی نکن.'
 ],knownPages:pages.map(({slug,title})=>({slug,title})),knownMenus:menus.map(({id,title})=>({id,title})),widgetCatalog:registry.widgets,styleSchema:registry.styles,settingsSchema:registry.settings,
 outputContract:documentEnvelope(title||'عنوان جدید',slug,example),currentDocument:currentDocument?validateDocument(currentDocument):null};
}
export function decodeDesign(input,kind){
 if(input?.product==='mind2-site-demo'){
  if(input.schemaVersion!==1||!Array.isArray(input.documents)||input.documents.length<1||input.documents.length>30)throw Error('بسته دمو نامعتبر است');
  const result=input.documents.map(x=>decodeDesign({...x,product:'mind2-document-export',schemaVersion:1})[0]);if(new Set(result.map(x=>x.document.kind+':'+x.slug)).size!==result.length)throw Error('شناسه تکراری در بسته دمو');return kind?result.filter(d=>d.document.kind===kind):result;
 }
 if(input?.product==='mind2-document-export'){
  if(input.schemaVersion!==1||typeof input.title!=='string'||!input.title.trim()||input.title.length>140||!isSlug(input.slug))throw Error('عنوان یا شناسه خروجی نامعتبر است');
  const doc=validateDocument(input.document);if(kind&&doc.kind!==kind)throw Error('نوع سند هم‌خوان نیست');return [{title:input.title,slug:input.slug,document:doc}];
 }
 if(input?.product==='mind2-document'){const doc=validateDocument(input);if(kind&&kind!==doc.kind)throw Error('نوع سند هم‌خوان نیست');return [{document:doc}];}
 if(input?.product==='mind2-ai-request'||input?.product==='woact-page-ai-request')throw Error('این فایل درخواست هوش مصنوعی است؛ پاسخ JSON تولیدشده را وارد کنید.');
 const docs=importWoact(input);const matches=kind?docs.filter(d=>d.document.kind===kind):docs;if(!matches.length)throw Error('نوع سند هم‌خوان نیست');return matches;
}
