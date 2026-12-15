# نصب ENSHA-P1-S07-W02 — v0.28.0

## بخش Laravel

1. بسته منبع `ensha-source-v0.28.0.zip` را در پوشه staging دایرکت‌ادمین Extract کنید تا فایل `VERSION` در مسیر زیر مقدار `0.28.0` داشته باشد:

```text
/home/ACCOUNT/domains/markaz.enshaa.ir/git/ensha/VERSION
```

2. وارد `/admin/deployment` شوید.
3. «بررسی دوباره» را بزنید و نسخه آماده Git را کنترل کنید.
4. در کارت «اعمال نسخه Git»، رمز فعلی مدیر کل را وارد کنید و «اعمال به‌روزرسانی» را بزنید.
5. پنل به‌صورت خودکار بکاپ، جایگزینی فایل‌ها، Migration، Cache، Health و در خطا Rollback را انجام می‌دهد.

این نسخه Migration جدید ندارد، ولی اجرای Migration توسط پنل باید همچنان موفق و بدون مورد باقی‌مانده پایان یابد.

## بخش WordPress

1. از بخش افزونه‌های WordPress، بسته `ensha-client-portal-v0.28.0.zip` را نصب/جایگزین کنید.
2. در Settings → Ensha Client Portal مقادیر زیر را کنترل کنید:
   - Ensha URL: `https://markaz.enshaa.ir`
   - Centre ID: شناسه مرکز فعال
   - API Key: همان کلید اتصال WordPress مرکز
3. در Elementor از ویجت‌های «رزرو نوبت انشا»، «نوبت‌های من انشا» و «فرم پذیرش انشا» استفاده کنید؛ یا Shortcodeهای متناظر را در صفحات قرار دهید.
4. کاربران برای رزرو و مشاهده اطلاعات باید وارد حساب WordPress شده باشند.

## کنترل نهایی

- نسخه نصب‌شده Laravel برابر `0.28.0`
- Migration باقی‌مانده صفر
- Health، Scheduler، Queue و منبع staging سبز
- رزرو آزمایشی موفق
- نمایش نوبت در «نوبت‌های من»
- جابه‌جایی و لغو نوبت آینده
- ذخیره پیش‌نویس و ثبت نهایی فرم پذیرش
