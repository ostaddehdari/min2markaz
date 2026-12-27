import {makeNode,newDocument,validateDocument} from './schema.mjs';
const n=(type,props={},style={},children=[],responsive={})=>({...makeNode(type,props,children),style,responsive});
const col=(width,children,style={})=>n('column',{width},style,children);
const row=(children,style={})=>n('row',{},style,children);
const menu=()=>n('menu',{menuId:'primary',mobileDrawer:true,orientation:'horizontal',drawerAt:'tablet',itemGap:13,itemPadding:6},{fontSize:14});
const logo=()=>n('logo',{text:'',width:150},{fontWeight:700});
const account=()=>n('account',{label:'ورود'},{textAlign:'end'});
export const presetNames={header:[['minimal','ساده و چسبان'],['two-row','دو ردیف تجاری'],['three-row','سه ردیف با نوار تماس']],footer:[['columns','چهار ستون'],['cta','فراخوان و اطلاعات']],page:[['wellness','صفحه معرفی مرکز'],['team','معرفی مشاوران'],['faq','پرسش‌های متداول'],['contact','تماس با مرکز']]};
export function preset(kind,key){
 const d=newDocument(kind);d.settings={...d.settings,contentWidth:1240,background:'#ffffff'};
 if(kind==='header'){
  d.settings.sticky=true;d.settings.stickyMobile=true;d.settings.stickyTablet=true;
  const main=row([col(3,[logo()],{justify:'center'}),col(7,[menu()],{justify:'center'}),col(2,[account()],{justify:'center'})],{padding:14,gap:8,align:'center',background:'#ffffff'});
  main.children[0].responsive={mobile:{columnSpan:5},tablet:{columnSpan:4}};main.children[1].responsive={mobile:{columnSpan:3},tablet:{columnSpan:4}};main.children[2].responsive={mobile:{columnSpan:4},tablet:{columnSpan:4}};d.nodes=key==='minimal'?[main]:[row([col(8,[n('text',{text:'مرکز مشاوره و سلامت روان'},{fontSize:13,color:'#ffffff'})]),col(4,[n('button',{text:'رزرو نوبت',url:'/book'},{textAlign:'end'})])],{background:'#124d47',padding:8,gap:0}),main];
  if(key==='three-row')d.nodes.push(row([col(12,[n('menu',{items:'خدمات|/services\nمشاوران|/counselors\nآزمون‌ها|/shop',mobileDrawer:false},{textAlign:'center'})])],{background:'#ebf5ef',padding:4,gap:0}));
 }
 if(kind==='footer'){d.settings.background='#153e3d';const white={color:'#ffffff',padding:12};d.nodes=[row([col(4,[logo(),n('text',{text:'همراهی حرفه‌ای در مسیر رشد و سلامت روان.'})],white),col(3,[n('heading',{text:'دسترسی سریع',level:'h3'}),n('menu',{items:'خانه|/\nخدمات|/services\nمشاوران|/counselors',orientation:'vertical',mobileDrawer:false})],white),col(3,[n('heading',{text:'خدمات',level:'h3'}),n('menu',{items:'رزرو نوبت|/book\nآزمون‌ها|/shop',orientation:'vertical',mobileDrawer:false})],white),col(2,[n('account',{label:'ورود مراجعان'})],white)],{padding:28,gap:16}),row([col(12,[n('copyright',{text:'© {year} {site_name}'},{textAlign:'center',color:'#d9e9e2'})])],{padding:12})];if(key==='cta')d.nodes.unshift(row([col(12,[n('heading',{text:'برای گفت‌وگو آماده‌اید؟',level:'h2'},{color:'#ffffff'}),n('button',{text:'رزرو جلسه',url:'/book'})])],{background:'#25736b',padding:24}))}
 const title=(text)=>n('heading',{text,level:'h2'},{fontSize:30,color:'#173c37',textAlign:'center',fontWeight:700});
 const sec=(children,style={})=>n('section',{}, {padding:28,gap:22,...style},children,{mobile:{padding:14}});
 if(kind==='page'){
 if(key==='wellness')d.nodes=[sec([n('slider',{items:'با آرامش، قدم بعدی را بردارید|مشاوره فردی، خانوادگی و رشد فردی\nهمراه مسیر شما هستیم|انتخاب مشاور و رزرو آنلاین جلسه',buttonLabel:'رزرو نوبت',buttonUrl:'/book',height:430},{backgroundType:'gradient',background:'#f1f7ef',backgroundColor2:'#cce6d9',radius:20})],{padding:20}),sec([title('خدمات مرکز'),n('services')]),sec([title('با مشاوران آشنا شوید'),n('counselors',{title:'تیم مشاوران'})],{background:'#f0f7f3',radius:18}),sec([title('گام بعدی'),n('booking',{title:'رزرو جلسه مشاوره'})],{textAlign:'center'})];
 if(key==='team')d.nodes=[sec([title('تیم مشاوران'),n('text',{text:'با توجه به نیاز خود، مشاور مناسب را انتخاب کنید.'},{textAlign:'center'}),n('counselors',{title:'مشاوران مرکز'})])];
 if(key==='faq')d.nodes=[sec([title('پرسش‌های متداول'),n('faq',{items:'چگونه نوبت بگیرم؟|از بخش رزرو، خدمت و مشاور را انتخاب کنید.\nمشاوره تلفنی هم هست؟|حالت‌های قابل رزرو هر مشاور در سامانه مشخص است.'})])];
 if(key==='contact')d.nodes=[sec([title('ارتباط با مرکز'),n('contact_cta',{title:'آغاز گفت‌وگو',text:'برای انتخاب زمان و مشاور، از سامانه رزرو استفاده کنید.',buttonLabel:'رزرو',buttonUrl:'/book'})])];
 }
 return validateDocument(d);
}
export function demoPack(){
 const make=(title,slug,document)=>({title,slug,document});
 const page=(title,type,props={})=>{const d=newDocument('page');d.nodes=[n('section',{}, {padding:30,gap:20},[n('heading',{text:title,level:'h1'},{fontSize:36,color:'#173c37'}),n(type,props)])];return validateDocument(d)};
 return {product:'mind2-site-demo',schemaVersion:1,title:'ترنم بهشت | قالب سلامت روان',documents:[
 make('هدر حرفه‌ای','demo-header',preset('header','two-row')),make('فوتر حرفه‌ای','demo-footer',preset('footer','cta')),
 make('خانه','demo-home',preset('page','wellness')),make('آشنایی با مشاوران','demo-team',preset('page','team')),make('پرسش‌های متداول','demo-faq',preset('page','faq')),make('ارتباط با مرکز','demo-contact',preset('page','contact')),
 make('درباره مرکز','demo-about',page('درباره ترنم بهشت','text',{text:'در مسیر سلامت روان، همراه شما هستیم. برای اطلاعات دقیق و خدمات قابل ارائه با مرکز در ارتباط باشید.'})),
 make('خدمات مشاوره','demo-services',page('خدمات مشاوره','services')),make('رزرو مشاوره','demo-booking',page('انتخاب زمان مشاوره','booking')),
 make('آزمون‌ها','demo-assessments',page('آزمون‌های مرکز','assessments')),make('حساب مراجعه‌کننده','demo-account',page('حساب مراجعه‌کننده','account')),
 make('راهنمای تماس','demo-phone',page('مشاوره تلفنی','contact_cta',{title:'تماس با مرکز',text:'زمان و شماره تماس جلسه در رسید نوبت مشخص می‌شود.',buttonLabel:'رزرو جلسه',buttonUrl:'/book'}))
 ],notes:['اطلاعات واقعی خدمات، مشاوران و آزمون‌ها از API مرکز می‌آیند.','تصاویر را از کتابخانه رسانه انتخاب کنید؛ قالب هیچ داده بیمار یا اطلاعات بالینی جعلی وارد نمی‌کند.','ایمپورت به پیش‌نویس با شناسه یکتا انجام می‌گیرد. برای جایگزینی صفحات فعلی، از خروجی تک‌سند و ویرایش سند موجود استفاده کنید.']};
}
