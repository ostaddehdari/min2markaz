const fs=require('node:fs');const vm=require('node:vm');const path=require('node:path');
const renderer=fs.readFileSync(path.resolve(__dirname,'../../public/js/report-renderer.js'),'utf8');
const w={};const context={window:w,document:{createElement:()=>({textContent:''})},console,Math,Intl};vm.createContext(context);vm.runInContext(renderer,context);
function root(){return{dataset:{},markup:'',classList:{toggle(){}},style:{setProperty(){}},set innerHTML(v){this.markup=v},get innerHTML(){return this.markup},querySelectorAll(){return[]},prepend(style){this.customCSS=style.textContent}};}
const r=root();const snap={title:'چیدمان نمونه',page:{size:'A4',orientation:'landscape',custom_css:'.report-paper h2 {font-size:12px;}'},layout_rows:[{id:'layout_alpha',columns:[4,8]}],people:[],blocks:[{id:'free',type:'text',title:'آزاد',text:'متن آزاد'},{id:'col0',type:'text',title:'اول',text:'متن اول',layout_row_id:'layout_alpha',layout_col:0,custom_css:'padding:5px;'},{id:'col1',type:'text',title:'دوم',text:'متن دوم',layout_row_id:'layout_alpha',layout_col:1}],warnings:[]};
w.EnshaReport.render(r,snap,{editable:true});
for(const x of ['report-layout-wrapper','grid-template-columns:4fr 8fr','data-layout-slot="layout_alpha"','data-layout-col="1"','padding:5px','report-free-blocks'])if(!r.markup.includes(x))throw Error('missing '+x);
if(r.customCSS!==snap.page.custom_css)throw Error('page CSS not injected');
const old=root();w.EnshaReport.render(old,{...snap,layout_rows:[],blocks:[{id:'old',type:'text',title:'قدیمی',text:'گزارش قدیمی'}]},{editable:false});if(!old.markup.includes('گزارش قدیمی'))throw Error('legacy blocks missing');
console.log('PASS: 0.44.13 layout, legacy reports, page CSS');
