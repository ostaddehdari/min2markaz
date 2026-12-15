const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');

test('AI guide exports names, code, runtime tables, and design catalog',async()=>{
 const handlers={};const make=name=>({disabled:false,addEventListener:(event,cb)=>handlers[name+':'+event]=cb});
 const button=make('guide'),importButton=make('import'),file=make('file');
 const state={title:'گزارش',page:{size:'A4',accent:'#167766'},audience:{person_slots:[{key:'person_1',label:'فرد اول',profile_fields:['age']}],assessment_selection:[{key:'self_test',label:'من',assessment_id:3}]},sources:[{key:'self_total',assessment_id:3,metric:'score'}],inputs:[{key:'threshold',label:'آستانه',type:'number'}],data_tables:[{name:'baseline',title:'جدول معیار',columns:[{key:'weight',title:'ضریب',type:'number'}],rows:[{weight:5}]}],published_variables:[{key:'total',title:'مجموع',type:'number'}],script:'emit("total", tblSum("baseline", "weight", []));',scripts:[],blocks:[{id:'metric_a',type:'metric',formula:'{self_total}'}],layout_rows:[]};
 const config={centre_id:1,assessments:[{id:3,title:'آزمون من',code:'SELF',questions:[]}],profile_fields:[{key:'age',label:'سن'}],validation_rules:{'definition.blocks':'required|array'},urls:{reference_tables:'/reference-tables',ai_capabilities:'/capabilities',validate_import:'/validate'}};
 const capabilities=JSON.parse(fs.readFileSync(path.join(__dirname,'../../public/data/report-ai-capabilities-v1.json'),'utf8'));
 let blob;const requested=[];const root={querySelector:selector=>({'[data-report-ai-guide]':button,'[data-report-ai-import]':importButton,'[data-report-ai-file]':file}[selector])};
 const doc={getElementById:id=>id==='report-studio'?root:id==='report-studio-data'?{textContent:JSON.stringify(config)}:null,querySelector:()=>({content:'csrf'}),createElement:()=>({click(){},remove(){}}),body:{append(){}}};
 const context={document:doc,window:{EnshaReportStudioBridge445:{getState:()=>state,getPeople:()=>[{variable_key:'person_1',label:'فرد اول',name:'مراجع نمونه',client_id:1}],message(){} }},fetch:async url=>{requested.push(url);if(url==='/capabilities')throw Error('HTTP 404');return {ok:true,json:async()=>url==='/reference-tables?centre_id=1'?{tables:[{public_id:'abc'}]}:{table:{name:'baseline',title:'جدول معیار',columns:state.data_tables[0].columns,rows:[{weight:5}],revision:1}}};},Blob,URL:{createObjectURL:b=>{blob=b;return 'blob:guide';},revokeObjectURL(){}},setTimeout(){},console};
 vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../../public/js/report-ai-bridge-0482.js'),'utf8'),context);
 await handlers['guide:click']();
 const output=JSON.parse(await blob.text());
 assert.equal(output.configured_variables.defined_people[0].label,'فرد اول');
 assert.equal(output.configured_variables.selected_people[0].name,'مراجع نمونه');
 assert.equal(output.configured_variables.assessment_bindings[0].assessment_name,'آزمون من');
 assert.equal(output.initial_code.main,state.script);
 assert.equal(output.data_inventory.system_tables.length,4);
 assert.equal(output.reference_tables[0].rows[0].weight,5);
 assert.equal(Object.keys(output.capabilities.visual_design.block_types).length,15);
 assert.equal(Object.keys(output.capabilities.visual_design.chart_types).length,18);
 assert.ok(!requested.includes('/capabilities'));
 assert.equal(output.export_warnings.length,0);
});
