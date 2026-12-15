# نصب و تنظیم پنل استقرار روی DirectAdmin

## ۱. نصب اولیهٔ نسخه 0.27.0

نصب اولیه باید با نصب‌کنندهٔ وب امضاشدهٔ همین انتشار انجام شود. نصب‌کننده پیش از تغییر، از فایل‌های هدف و دیتابیس بکاپ می‌گیرد، Migration را اجرا می‌کند، Cache را بازسازی می‌کند و پس از موفقیت خود را حذف می‌کند.

پس از نصب، با حساب مدیر کل وارد شوید و این نشانی را باز کنید:

`https://markaz.enshaa.ir/admin/deployment`

## ۲. تنظیم Git در DirectAdmin

در بخش **Git** یک checkout از مخزن برنامه بسازید:

- Branch: شاخهٔ انتشار، معمولاً `main`
- Deploy directory: `/home/ACCOUNT/domains/markaz.enshaa.ir/git/ensha`
- این مسیر نباید `app` یا `public_html` باشد.

Webhook اختیاری است. بدون webhook نیز می‌توان پیش از انتشار روی Pull/Deploy در DirectAdmin زد.

## ۳. متغیرهای محیطی

این مقادیر را یک‌بار به `.env` سایت زنده اضافه کنید:

```dotenv
DEPLOY_SOURCE_PATH=/home/ACCOUNT/domains/markaz.enshaa.ir/git/ensha
DEPLOY_BACKUP_PATH=/home/ACCOUNT/domains/markaz.enshaa.ir/app/storage/app/deployment/backups
DEPLOY_MAX_BACKUPS=5
DEPLOY_PHP_CLI=/usr/local/php83/bin/php
```

اگر مسیر PHP 8.3 هاست متفاوت است، مقدار `DEPLOY_PHP_CLI` را مطابق **System Info & Files** تغییر دهید. این مقدار فقط برای نمایش دستور Cron استفاده می‌شود.

## ۴. Cron Jobs

دو Cron زیر را در DirectAdmin اضافه کنید:

```cron
* * * * * /usr/local/php83/bin/php /home/ACCOUNT/domains/markaz.enshaa.ir/app/artisan schedule:run >> /dev/null 2>&1
* * * * * /usr/local/php83/bin/php /home/ACCOUNT/domains/markaz.enshaa.ir/app/artisan queue:work --stop-when-empty --max-time=50 --tries=3 >> /dev/null 2>&1
```

مدل `--stop-when-empty` برای هاست اشتراکی انتخاب شده تا Queue به فرایند دائمی نیاز نداشته باشد.

## ۵. روند انتشارهای بعدی

1. نسخهٔ جدید در Git ثبت می‌شود و مقدار `VERSION` افزایش می‌یابد.
2. DirectAdmin Git شاخه را در پوشهٔ staging همگام می‌کند.
3. مدیر کل پنل استقرار را باز می‌کند.
4. پس از سبز بودن بررسی منبع، رمز فعلی را وارد و «اعمال به‌روزرسانی» را می‌زند.
5. سامانه بکاپ می‌گیرد، فایل‌ها را اعمال می‌کند، Migration و Cache را اجرا و سلامت را بررسی می‌کند.
6. اگر مرحله‌ای شکست بخورد، بازگشت خودکار انجام می‌شود.

## محدودیت انتشار

اگر `composer.lock` تغییر کرده باشد، پنل انتشار را متوقف می‌کند. در این حالت وابستگی‌ها باید بیرون از درخواست وب و با امکانات مجاز هاست آماده شوند؛ سپس انتشار انجام شود. رمز DirectAdmin یا Git در Laravel ذخیره نمی‌شود.
