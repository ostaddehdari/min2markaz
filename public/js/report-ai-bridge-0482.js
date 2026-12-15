(()=>{'use strict';
const root=document.getElementById('report-studio'),bridge=window.EnshaReportStudioBridge445;
if(!root||!bridge)return;
const config=JSON.parse(document.getElementById('report-studio-data').textContent);
const capabilities={
  "schema": "ensha-report-capabilities-v1",
  "language": {
    "name": "Ensha Report Script",
    "runtime": "PHP server-side restricted interpreter",
    "raw_php_supported": false,
    "raw_javascript_supported": false,
    "syntax": [
      "const/let assignment",
      "function name(args) { ... }",
      "if/else",
      "for (const row of rows)",
      "return",
      "arrays and object literals",
      "null, boolean, arithmetic, comparisons, ternary and ??",
      "safe array methods map/filter/find/reduce/every/some/slice/includes/join"
    ],
    "runtime_bindings": {
      "inputs": "تعریف inputs و مقدار report_ready و person_profiles؛ ورودی انتخابی شخص در اینجا قرار می‌گیرد.",
      "tables": "جداول فقط با tbl(name, options) خوانده می‌شوند؛ جداول سیستمی در زمان اجرا و جداول data_tables از قالب.",
      "vars": "متغیرهای منتشرشده با emit در طراحی با vars.key دیده می‌شوند.",
      "persons": "نام جایگاه شخص در طراحی به صورت persons.person_1؛ در کد اسکریپت به جای آن از inputs.person_profiles یا جدول people استفاده کنید."
    },
    "builtins": {
      "query": [
        "tbl(name, options)",
        "tblOne(name, options)",
        "tblExists(name, options)",
        "tblCount(name, options)",
        "tblSum(name, column, options)",
        "tblAvg(name, column, options)",
        "tblMin(name, column, options)",
        "tblMax(name, column, options)"
      ],
      "transform": [
        "tblJoin(left, right, left_key, right_key, left|inner)",
        "tblGroup(rows, keys, value_column)",
        "tblPivot(rows, index_key, column_key, value_key)",
        "tblUnpivot(rows, keys)",
        "tblUnion(left, right)",
        "tblCreate(name, rows)"
      ],
      "math": [
        "sum",
        "avg",
        "min",
        "max",
        "stdev",
        "percentile",
        "median",
        "round",
        "abs",
        "sqrt",
        "pow",
        "rank",
        "zscore",
        "correlation",
        "dateDiff",
        "coalesce",
        "number",
        "text"
      ],
      "output": [
        "emit(key, value)",
        "varSet(key, value)"
      ]
    },
    "query_options": {
      "where": "[ [column, operator, value] ] یا {and:[...]} / {or:[...]}؛ عملگرهای =, ==, !=, >, >=, <, <=, in, contains",
      "select": "[column_key,...]",
      "orderBy": "[[column_key, asc|desc],...]",
      "limit": "حداکثر ۲۰۰۰"
    },
    "examples": [
      {
        "goal": "جمع ضرایب جدول مرجع",
        "code": "const totalWeight = tblSum(\"mm_traits_75\", \"weight\", []);\nemit(\"total_weight\", totalWeight);"
      },
      {
        "goal": "فیلتر و انتشار جدول قابل نمایش",
        "code": "const rows = tbl(\"mm_traits_75\", {where:{and:[[\"weight\", \">=\", 8]]}, orderBy:[[\"weight\",\"desc\"]], limit:30});\nemit(\"important_traits\", rows);"
      },
      {
        "goal": "جدول سیستمی پاسخ‌ها برای آزمون و شخص تعریف‌شده",
        "code": "const answers = tbl(\"answers\", {where:{and:[[\"person_variable\",\"=\",\"person_1\"],[\"test_variable\",\"=\",\"self_test\"]]}, orderBy:[[\"question_number\",\"asc\"]], limit:75});\nemit(\"selected_answers\", answers);"
      },
      {
        "goal": "دریافت مقدار پروفایل انتخاب‌شده",
        "code": "const profile = tblOne(\"profile_values\", {where:[[\"person_variable\",\"=\",\"person_1\"],[\"field_key\",\"=\",\"field_personality-type\"]]});\nemit(\"person_type\", profile === null ? null : profile.value);"
      },
      {
        "goal": "ساخت جدول محاسباتی برای بلوک جدول یا نمودار",
        "code": "const rows = [{label:\"نمونه\",value:10}];\ntblCreate(\"calculated_scores\", rows);\nemit(\"score_rows\", rows);"
      }
    ],
    "formula_examples": {
      "source": "{self_total}",
      "cell": "{row_key.column_key}",
      "computed_output": "vars.total_weight",
      "text_binding": "{{ vars.total_weight }}"
    },
    "limits": {
      "code_characters": 30000,
      "operations": 100000,
      "table_rows": 2000,
      "output_variables": 100,
      "data_tables": 20,
      "script_modules": 12,
      "blocks": 60,
      "definition_bytes": 1800000
    },
    "security": "دسترسی به فایل، SQL، fetch، eval و PHP خام وجود ندارد. اسکریپت باید با مفسر محدود سازگار باشد."
  },
  "system_tables": [
    {
      "name": "people",
      "availability": "در زمان اجرای گزارش پس از انتخاب افراد",
      "columns": [
        "id",
        "variable_key",
        "name",
        "first_name",
        "last_name",
        "client_code",
        "gender",
        "date_of_birth",
        "age"
      ],
      "source": "AssessmentReportEngine"
    },
    {
      "name": "test_attempts",
      "availability": "در زمان اجرای گزارش؛ سوابق آزمون فرد انتخاب‌شده",
      "columns": [
        "person_id",
        "person_variable",
        "id",
        "assessment_id",
        "test_variable",
        "attempt",
        "test_code",
        "test_title",
        "status",
        "scoring_status",
        "score",
        "groups",
        "version",
        "completed_at",
        "selected"
      ],
      "source": "AssessmentReportEngine"
    },
    {
      "name": "profile_values",
      "availability": "در زمان اجرای گزارش؛ فقط فیلدهای مجاز پروفایل",
      "columns": [
        "person_id",
        "person_variable",
        "field_key",
        "value"
      ],
      "source": "AssessmentReportEngine"
    },
    {
      "name": "answers",
      "availability": "در زمان اجرای گزارش؛ پاسخ‌های آزمون‌های نهایی انتخاب‌شده",
      "columns": [
        "person_id",
        "person_variable",
        "assignment",
        "assessment_id",
        "test_variable",
        "attempt",
        "test_code",
        "test_title",
        "question_id",
        "question_number",
        "field_key",
        "answer",
        "answer_value",
        "score",
        "score_value"
      ],
      "source": "AssessmentReportEngine"
    }
  ],
  "visual_design": {
    "block_types": {
      "profile": {
        "label": "مشخصات افراد",
        "properties": [
          "fields",
          "span",
          "visibility",
          "layout_row_id",
          "layout_col",
          "custom_css"
        ]
      },
      "text": {
        "label": "عنوان و توضیح پویا",
        "properties": [
          "text",
          "title",
          "span",
          "visibility",
          "custom_css"
        ]
      },
      "table": {
        "label": "جدول فرمولی",
        "properties": [
          "rows.key",
          "rows.label",
          "rows.formula",
          "columns.key",
          "columns.title",
          "columns.kind",
          "columns.person",
          "columns.formula",
          "precision",
          "format_rules",
          "span",
          "custom_css"
        ]
      },
      "chart": {
        "label": "نمودار",
        "properties": [
          "chart_type",
          "height",
          "table_id",
          "dataset",
          "label_key",
          "value_keys",
          "data_columns",
          "target",
          "span",
          "custom_css"
        ]
      },
      "metric": {
        "label": "شاخص محاسباتی",
        "properties": [
          "formula",
          "value_path",
          "unit",
          "span",
          "visibility"
        ]
      },
      "page_break": {
        "label": "صفحه جدید",
        "properties": [
          "title"
        ]
      },
      "personality_compact": {
        "label": "جدول مختصر شخصیت من و مردم",
        "properties": [
          "dataset",
          "data_columns",
          "span"
        ]
      },
      "dataset": {
        "label": "جدول متصل به داده",
        "properties": [
          "dataset",
          "data_columns",
          "table_style",
          "precision",
          "span",
          "custom_css"
        ]
      },
      "readiness": {
        "label": "وضعیت پیش‌نیازها",
        "properties": [
          "visibility",
          "span"
        ]
      },
      "card": {
        "label": "کارت شاخص",
        "properties": [
          "value_path",
          "formula",
          "comparison_path",
          "card_style",
          "tone",
          "unit",
          "subtitle",
          "span",
          "custom_css"
        ]
      },
      "progress": {
        "label": "پیشرفت و هدف",
        "properties": [
          "value_path",
          "target",
          "target_path",
          "tone",
          "subtitle",
          "span"
        ]
      },
      "person_card": {
        "label": "کارت شخص",
        "properties": [
          "person_index",
          "fields",
          "span",
          "custom_css"
        ]
      },
      "callout": {
        "label": "کارت توضیح",
        "properties": [
          "text",
          "tone",
          "span",
          "custom_css"
        ]
      },
      "matrix": {
        "label": "ماتریس پویا",
        "properties": [
          "dataset",
          "data_columns",
          "matrix_row",
          "matrix_column",
          "matrix_value",
          "aggregate",
          "totals",
          "table_style",
          "span"
        ]
      },
      "details": {
        "label": "جدول جزئیات",
        "properties": [
          "dataset",
          "data_columns",
          "label_key",
          "table_style",
          "precision",
          "span"
        ]
      }
    },
    "chart_types": {
      "bar": "ستونی",
      "line": "خطی",
      "radar": "راداری",
      "donut": "دوناتی",
      "heatmap": "نقشه حرارتی",
      "area": "سطحی",
      "horizontal": "میله‌ای افقی",
      "scatter": "پراکندگی",
      "stacked": "انباشته",
      "percent_stacked": "انباشته درصدی",
      "pie": "دایره‌ای",
      "bubble": "حبابی",
      "gauge": "سنجش هدف",
      "waterfall": "آبشاری",
      "histogram": "هیستوگرام",
      "boxplot": "جعبه‌ای",
      "funnel": "قیفی",
      "treemap": "درختی"
    },
    "card_styles": {
      "stat": "شاخص ساده",
      "bordered": "حاشیه‌دار",
      "gradient": "رنگی برجسته",
      "compact": "فشرده",
      "status": "وضعیت",
      "delta": "تغییر نسبت به مرجع"
    },
    "tones": {
      "green": "سبز",
      "blue": "آبی",
      "gold": "طلایی",
      "rose": "صورتی"
    },
    "table_styles": {
      "standard": "استاندارد",
      "striped": "راه‌راه",
      "minimal": "کم‌خط",
      "heatmap": "حرارتی عددی"
    },
    "layout_presets": [
      [
        12
      ],
      [
        6,
        6
      ],
      [
        4,
        8
      ],
      [
        8,
        4
      ],
      [
        4,
        4,
        4
      ],
      [
        3,
        6,
        3
      ],
      [
        3,
        3,
        3,
        3
      ]
    ],
    "page": {
      "size": [
        "A4",
        "A5"
      ],
      "orientation": [
        "portrait",
        "landscape"
      ],
      "margin": "۶ تا ۳۰ میلی‌متر",
      "font_size": "۹ تا ۱۸",
      "accent": "رنگ اصلی شش‌رقمی",
      "header": "سربرگ",
      "footer": "پابرگ",
      "density": [
        "comfortable",
        "compact"
      ],
      "watermark": "نشان متن",
      "number_pages": "شماره صفحه",
      "custom_css": "CSS کل گزارش"
    },
    "conditional_visibility": "blocks[].visibility عبارت زبان محدود اسکریپت است، مانند !report.ready؛ با داده واقعی سنجیده می‌شود.",
    "text_binding": [
      "{{ vars.key }}",
      "{{ persons.person_1.name }}",
      "{first_name, 1}"
    ],
    "data_binding": [
      "vars.key",
      "inputs.key",
      "people",
      "persons.person_1",
      "نام جدول متصل به قالب"
    ],
    "conditional_formatting": "blocks[].format_rules: [{column,op: gt|gte|lt|lte|eq,value,color:#RRGGBB}] برای جدول فرمولی.",
    "css_levels": {
      "page": "definition.page.custom_css شامل قواعد CSS",
      "row": "definition.layout_rows[].custom_css فقط declaration",
      "block": "definition.blocks[].custom_css فقط declaration"
    },
    "css_restrictions": "HTML، @import، url()، expression()، javascript: و نشانی فایل خارجی مجاز نیست؛ در CSS ردیف و بلوک آکولاد ممنوع است.",
    "responsive_print": "ردیف‌ها تا ۴ ستون، Drag & Drop، پیش‌نمایش طرح، اجرای واقعی، چاپ/PDF مرورگر و خروجی Word.",
    "examples": [
      {
        "goal": "دو کارت شاخص در یک ردیف",
        "layout_row": {
          "id": "scores_row",
          "columns": [
            6,
            6
          ],
          "custom_css": "gap:8px;"
        },
        "blocks": [
          {
            "id": "score_a",
            "type": "card",
            "title": "نمره من",
            "value_path": "vars.self_score",
            "card_style": "gradient",
            "tone": "green",
            "span": 1,
            "layout_row_id": "scores_row",
            "layout_col": 0
          },
          {
            "id": "score_b",
            "type": "card",
            "title": "نمره مردم",
            "value_path": "vars.people_score",
            "card_style": "bordered",
            "tone": "blue",
            "span": 1,
            "layout_row_id": "scores_row",
            "layout_col": 1
          }
        ]
      }
    ]
  },
  "import_workflow": {
    "required_return_shape": {
      "schema": "ensha-report-ai-v1",
      "definition": "تعریف کامل معتبر، با همه کلیدهای موردنیاز؛ دیگر کلیدهای راهنما اختیاری هستند."
    },
    "steps": [
      "از تعریف موجود کپی بگیرید و کلیدهای آن را حفظ کنید.",
      "اگر Excel دارید جدول‌های استخراج‌شده را با columns و rows در definition.data_tables قرار دهید.",
      "برای هر جدول نتیجه، یک emit و published_variables مناسب تعریف کنید.",
      "بلوک‌های گرافیکی را با dataset/value_path یا table_id به داده واقعی وصل کنید.",
      "قالب را JSON معتبر بدون توضیح Markdown بازگردانید.",
      "در UI ایمپورت کنید، خطاهای اعتبارسنجی را رفع کنید، با داده واقعی بسنجید و ذخیره کنید."
    ],
    "names_and_results": "نام افراد واقعی در قالب ذخیره نمی‌شود؛ جایگاه‌ها با variable_key و label تعریف می‌شوند. تنها نام افراد انتخاب‌شده در همین نشست می‌تواند به خروجی راهنما افزوده شود؛ پاسخ یا کد ملی همراه خروجی نمی‌آید."
  }
};
const button=root.querySelector('[data-report-ai-guide]'),importButton=root.querySelector('[data-report-ai-import]'),fileInput=root.querySelector('[data-report-ai-file]');
const download=(value,name)=>{const url=URL.createObjectURL(new Blob([JSON.stringify(value,null,2)],{type:'application/json;charset=utf-8'})),a=document.createElement('a');a.href=url;a.download=name;document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);};
const json=async url=>{const res=await fetch(url,{headers:{Accept:'application/json'},credentials:'same-origin'});const value=await res.json();if(!res.ok)throw Error(value.message||'دریافت جدول مرجع ممکن نشد.');return value;};
button?.addEventListener('click',async()=>{button.disabled=true;bridge.message('در حال آماده‌سازی راهنمای تحلیل و جدول‌های مرجع…');try{
const state=JSON.parse(JSON.stringify(bridge.getState()));
const warnings=[];const references=[];
try{
 const catalog=await json(config.urls.reference_tables+'?centre_id='+encodeURIComponent(config.centre_id));
 for(const entry of catalog.tables||[]){
  try{const full=await json(config.urls.reference_tables+'/'+encodeURIComponent(entry.public_id)+'?centre_id='+encodeURIComponent(config.centre_id));references.push(full.table);}
  catch(error){warnings.push('جدول مرجع «'+entry.name+'» در دسترس نبود: '+error.message);}
 }
}catch(error){warnings.push('کتابخانهٔ جدول‌های مرجع در دسترس نبود: '+error.message);}
const named=new Map((config.assessments||[]).map(a=>[Number(a.id),a]));
const profileNames=new Map((config.profile_fields||[]).map(f=>[f.key,f.label]));
const people=(state.audience?.person_slots||[]).map(slot=>({variable_key:slot.key,label:slot.label,required:slot.required,filters:slot.filters||[],profile_fields:(slot.profile_fields||[]).map(key=>({key,label:profileNames.get(key)||key}))}));
const tests=(state.audience?.assessment_selection||[]).map(policy=>({...policy,assessment_name:named.get(Number(policy.assessment_id))?.title||'آزمون حذف‌شده',assessment_code:named.get(Number(policy.assessment_id))?.code||null}));
const sourceVars=(state.sources||[]).map(source=>({...source,assessment_name:named.get(Number(source.assessment_id))?.title||'آزمون حذف‌شده',assessment_code:named.get(Number(source.assessment_id))?.code||null}));
const embedded=(state.data_tables||[]).map(table=>({name:table.name,title:table.title,columns:table.columns,rows_count:table.rows?.length||0,library_id:table.library_id||null,library_revision:table.library_revision||null}));
const codePath=state.personality_engine?.studio==='0.44.5'&&state.personality_engine?.engine==='PersonalityExcelEngine437'?'legacy_personality_engine':'report_script';
const formulas=(state.blocks||[]).flatMap(block=>[...(block.rows||[]).map(row=>({block_id:block.id,row_key:row.key,formula:row.formula})),...(block.columns||[]).filter(c=>c.formula).map(c=>({block_id:block.id,column_key:c.key,formula:c.formula})),...(['metric','card','progress'].includes(block.type)&&block.formula?[{block_id:block.id,formula:block.formula}]:[])]);
const guide={schema:'ensha-report-ai-v1',guide_version:3,export_warnings:warnings,purpose:'قرارداد ورودی و خروجی طراحی تحلیل؛ تنها definition معتبر درون همین JSON ایمپورت می‌شود.',centre_id:config.centre_id,
execution_path:codePath,execution_note:codePath==='report_script'?'definition.script و scripts به ترتیب اجرا می‌شوند. خروجی emit در vars قابل استفاده است.':'در این نسخهٔ قدیمی موتور اختصاصی شخصیت اجرا می‌شود و script عمومی نادیده گرفته می‌شود؛ برای تحلیل با اسکریپت از قالب عمومی جدید استفاده کنید.',
configured_variables:{defined_people:people,selected_people:bridge.getPeople?.()||[],actual_names_available:Boolean(bridge.getPeople?.()?.length),assessment_bindings:tests,assessment_sources:sourceVars,defined_inputs:state.inputs||[],profile_fields:config.profile_fields,published_outputs:state.published_variables||[],runtime_bindings:['inputs','inputs.report_ready','inputs.person_profiles','vars','people','persons','report']},
data_inventory:{system_tables:capabilities.system_tables,embedded_tables:embedded,reference_library:references.map(t=>({name:t.name,title:t.title,columns:t.columns,rows_count:t.rows?.length||0,revision:t.revision})),relations:state.relations||[]},
initial_code:{main:state.script||'',modules:state.scripts||[],block_formulas:formulas,personality_formulas:state.personality_formulas||{}},
initial_design:{page:state.page,layout_rows:state.layout_rows||[],blocks:state.blocks||[]},
capabilities,contract:{output_shape:{schema:'ensha-report-ai-v1',definition:'تعریف کامل معتبر، با همان ساختار definition موجود'},instructions:'کلیدهای definition را حفظ کنید؛ جداول Excel جدید را داخل definition.data_tables قرار دهید؛ محاسبات را با Ensha Report Script بنویسید؛ همه خروجی‌ها را با emit منتشر و به بلوک‌های طراحی وصل کنید. تنها JSON برگردانید. PHP خام اجرا نمی‌شود.'},
available_assessments:config.assessments,available_profile_fields:config.profile_fields,accepted_fields:config.validation_rules,reference_tables:references,definition:state};
download(guide,'ensha-report-ai-guide-v3.json');bridge.message(warnings.length?'JSON ساخته شد؛ '+warnings.join('؛ '):'فهرست متغیرها، کد اولیه، جداول و راهنمای کامل طراحی دریافت شد.',Boolean(warnings.length));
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
