# زبان اسکریپت گزارش

این زبان از نظر نگارش شبیه JavaScript است، اما JavaScript کامل نیست. Monaco ویرایشگر است؛ اجرا فقط توسط مفسر محدود Laravel انجام می‌شود. eval، PHP، SQL، DOM، فایل، شبکه و نصب پکیج در اسکریپت وجود ندارند.

## اولین اسکریپت

```javascript
let rows = tbl("test_values", {
  where: { and: [["score", ">=", 0]] },
  select: ["title", "score"],
  orderBy: [["score", "desc"]],
  limit: 100
});
emit("rows", rows);
emit("mean", tblAvg("test_values", "score"));
```

جدول test_values و ستون‌های بالا را خودتان در طراح داده تعریف کنید. خروجی rows به مسیر vars.rows و خروجی mean به vars.mean متصل می‌شود. نام جدول فیزیکی مثل users مجاز نیست.

## tbl و شروط

```javascript
let person = tblOne("people", [["id", inputs.boy_id]]);

let attempts = tbl("test_attempts", {
  where: {
    and: [
      ["person_id", "=", person.id],
      ["selected", "=", true],
      { or: [
        ["test_code", "=", "MAN"],
        ["test_code", "=", "MARDOM"]
      ] }
    ]
  },
  orderBy: [["completed_at", "desc"]]
});
emit("attempts", attempts);
```

MAN و MARDOM نمونه‌اند؛ کد واقعی آزمون مرکز را جایگزین کنید. برای انتخاب قطعی نسخه نتیجه، selected=true را نگه دارید. خواندن سابقه همه تلاش‌های افراد انتخاب‌شده بدون این شرط هم ممکن است؛ این کار خودبه‌خود سیاست «آخرین نتیجه معتبر» را تعریف نمی‌کند.

شکل کوتاه درخواستی هم پشتیبانی می‌شود:

```javascript
tbl("test_attempts", [
  ["person_id", inputs.boy_id],
  ["status", "submitted", "and"]
]);
```

شکل کوتاه شرط‌ها را از چپ به راست ترکیب می‌کند؛ برای ترکیب پیچیده AND/OR از گروه‌های صریح استفاده کنید. عملگرهای =، ==، ===، !=، !==، <>، >، >=، <، <=، in و contains مجازند. null هرگز معادل صفر نیست.

## منابع سیستم

| منبع | داده |
| --- | --- |
| people | id، name، first_name، last_name، client_code، gender |
| test_attempts | person_id، id شناسه عمومی نتیجه، assessment_id، test_code، test_title، status، scoring_status، score، groups، version، completed_at، selected |
| profile_values | person_id، field_key، value؛ فقط فیلدهای فعال مراجع |
| answers | person_id، assignment، assessment_id، test_code، field_key، answer، score؛ فقط نتایج دقیق انتخاب‌شده |

scoring_status=scored یعنی نمره ثبت شده است؛ این پرچم تأیید علمی آزمون نیست. status=submitted یعنی ثبت نهایی. آزمون‌های بدون نمره مقدار score=null دارند؛ صفر نمره معتبر است. تاریخ completed_at از ثبت نهایی می‌آید و می‌تواند برای تلاش ناتمام null باشد.

## توابع جدول

| تابع | امضا و رفتار |
| --- | --- |
| tbl | `tbl(table, filtersOrOptions)`؛ آرایه ردیف‌ها |
| tblOne | همان ورودی tbl؛ اولین ردیف یا null |
| tblCount / tblExists | تعداد یا وجود ردیف منطبق |
| tblSum / tblAvg / tblMin / tblMax | `(table, column, filtersOrOptions)`؛ داده غیرعددی نادیده گرفته می‌شود؛ نبود عدد = null |
| tblJoin | `(left, right, leftKey, rightKey, "left" یا "inner")` |
| tblUnion | `(first, second)`؛ ترکیب ردیف‌ها |
| tblGroup | `(table, [groupKeys], numericColumn)`؛ خروجی count، sum، avg، min و max |
| tblPivot | `(table, rowKey, columnKey, valueKey)`؛ تجمیع با جمع |
| tblUnpivot | `(table, [columns])`؛ خروجی field/value در کنار ستون‌های دیگر |
| tblCreate | `(name, rows)`؛ جدول موقت جدید؛ جدول موجود یا داده اصلی را تغییر نمی‌دهد |

ورودی table می‌تواند نام منبع مجاز یا آرایه ردیف‌ها باشد. در اتصال، کلید null با کلید null منطبق نمی‌شود. ستون هم‌نام راست با پیشوند right_ حفظ می‌شود؛ در صورت تداخل، پیشوند تکرار می‌شود. اتصال‌ها و جدول‌های محاسباتی سقف ردیف و عملیات دارند.

```javascript
let totals = tblGroup("test_attempts", ["person_id"], "score");
tblCreate("person_totals", totals);
emit("totals", tbl("person_totals", []));
```

## تابع، شرط و آرایه

```javascript
function difference(a, b) {
  if (a == null || b == null) { return null; }
  return abs(a-b);
}

let selected = tbl("test_attempts", [["selected", true]]);
let scores = selected
  .filter(item => item.score != null)
  .map(item => item.score);

emit("average", avg(scores));
emit("total", scores.reduce((total,item) => total+item, 0));
emit("firstThree", selected.slice(0,3));
```

تعریف متغیر با let/const، انتساب دوباره متغیر محلی، function/return، if/else، for(let item of rows)، آرایه و آبجکت، دسترسی با نقطه/اندیس، ?.، ??، شرط سه‌تایی و گسترش آرایه با ... مجازند. توابع و متغیرها را پیش از استفاده تعریف کنید؛ حلقه while، اجرای بازگشتی نامحدود و انتساب مستقیم به خصوصیت آبجکت وجود ندارند. برای ستون محاسباتی، از map و return آبجکت جدید استفاده کنید.

متدهای آرایه: map، filter، find، every، some، reduce، slice، includes و join. متد includes برای رشته هم پشتیبانی می‌شود. سایر متدهای JavaScript خودکار مجاز نیستند.

## آمار و ابزارها

| تابع | معنی |
| --- | --- |
| sum / avg / min / max | آرایه اعداد یا ورودی‌های عددی؛ آرایه خالی = null |
| stdev | انحراف معیار نمونه؛ کمتر از دو عدد = null |
| percentile | `(numbers, percent)`؛ صدک خطی با percent از ۰ تا ۱۰۰ |
| median | میانه |
| correlation | دو آرایه عددی هم‌اندازه، حداقل دو مقدار؛ واریانس صفر = null |
| zscore | `(value, mean, standardDeviation)`؛ انحراف معیار مرجع باید مثبت باشد |
| rank | `(value, numbers)`؛ رتبه نزولی رقابتی، مثلاً ۱،۱،۳ |
| abs / sqrt / pow / round | قدر مطلق، ریشه دوم، توان محدود، گردکردن تا ۶ اعشار |
| dateDiff | دو تاریخ میلادی ISO؛ تعداد روز از اولی تا دومی با علامت |
| number / text | تبدیل مقدار؛ number نامعتبر = null |
| coalesce | اولین مقدار غیر null؛ صفر و false حفظ می‌شوند |
| emit / varSet | `(name, value)`؛ انتشار خروجی برای طراح و بازرس |

این توابع محاسباتی‌اند. برای هنجار، سنجش یا تفسیر علمی، داده مرجع و قاعده تأییدشده مرکز را وارد کنید. نمره استاندارد بدون میانگین/انحراف معیار معتبر، اعتبار علمی ایجاد نمی‌کند.

## خطا و نسخه

اسکریپت اصلی و فایل‌های کمکی با ترتیب مشخص اجرا می‌شوند. خطای محاسبه با نام فایل و شماره خط گزارش می‌شود؛ تغییر تب ویرایشگر، فایل مسئله‌دار را باز می‌کند. «بررسی ساختار» فقط نحو را بررسی می‌کند؛ داده ناموجود، اتصال نامعتبر یا تقسیم بر صفر در اجرای واقعی مشخص می‌شوند.

هر گزارش ثبت‌شده، نتیجه و checksum نسخه کد/جدول را نگه می‌دارد. نسخه کتابخانه به‌صورت کپی وارد قالب می‌شود. تغییر کتابخانه یا حذف آن، کپی قبلی قالب را حذف نمی‌کند. از «دریافت اسکریپت» و «دریافت طرح» برای انتقال و پشتیبان‌گیری استفاده کنید.

## ساخت ویرایشگر از سورس

فایل‌های آماده در public/assets/vendors/ensha-monaco هستند؛ هاست نیازی به build ندارد. سورس build در tools/report-editor قرار دارد:

```bash
cd tools/report-editor
npm ci
node build.cjs
```

نسخه‌ها در package-lock.json ثبت شده‌اند. Monaco با مجوز MIT و اعلان‌های همراه بسته توزیع شده است. منابع پیاده‌سازی: [ادغام ESM](https://github.com/microsoft/monaco-editor/blob/main/docs/integrate-esm.md)، [تکمیل کد](https://microsoft.github.io/monaco-editor/typedoc/functions/editor_editor_api.languages.registerCompletionItemProvider.html) و [نشانه‌گذاری خطا](https://microsoft.github.io/monaco-editor/typedoc/functions/editor_editor_api.editor.setModelMarkers.html).
