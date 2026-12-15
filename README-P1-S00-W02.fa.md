# ENSHA P1-S00-W02 — پنل استقرار و نگهداری

نسخه: `0.27.0`

این انتشار یک پنل محدود و ثبت‌شونده در مسیر `/admin/deployment` اضافه می‌کند تا عملیات روزمرهٔ استقرار Laravel روی DirectAdmin بدون دستورات دستی انجام شود.

## قابلیت‌ها

- دسترسی فقط برای نقش `super_admin` با مجوز `deployments.manage`
- تأیید دوبارهٔ رمز فعلی برای تمام عملیات تغییردهنده
- بکاپ فایل‌ها، `.env` و MySQL/MariaDB با PHP خالص
- قفل فایل برای جلوگیری از دو استقرار هم‌زمان
- اجرای Migrationهای باقی‌مانده با بکاپ و rollback خودکار
- پاک‌سازی و بازسازی Cacheهای Laravel
- اعمال نسخه از پوشهٔ staging مربوط به DirectAdmin Git
- آزمون سلامت PHP، دیتابیس، دسترسی پوشه‌ها، محیط، HTTPS، فضای دیسک، Queue و Scheduler
- ثبت عملیات در `deployment_runs`، Audit Log و فایل گزارش
- بازگشت دستی همراه با بکاپ ایمنی پیش از rollback

## مرز امنیتی

پنل هیچ terminal، اجرای دستور دلخواه، ویرایشگر فایل یا ورودی مسیر ندارد. مسیر Git و بکاپ فقط از متغیرهای محیطی خوانده می‌شوند. `.env`، `storage` و فایل‌های موقت نصب از منبع Git روی سایت زنده کپی نمی‌شوند.

به علت غیرفعال بودن `proc_open`، این پنل Composer را اجرا نمی‌کند. اگر `composer.lock` در نسخهٔ staging تغییر کرده باشد، استقرار متوقف می‌شود تا وابستگی‌ها ابتدا با ابزار Git/Composer هاست آماده شوند.

## مسیرهای مهم

- پنل: `https://markaz.enshaa.ir/admin/deployment`
- staging پیش‌فرض: `/home/ACCOUNT/domains/markaz.enshaa.ir/git/ensha`
- بکاپ‌ها: `storage/app/deployment/backups`
- گزارش‌ها: `storage/app/deployment/logs`
- سیگنال Queue و Scheduler: `storage/app/deployment/*.json`

## فایل‌های اصلی

- `app/Services/DeploymentManager.php`
- `app/Services/DatabaseSnapshotService.php`
- `app/Services/DeploymentFileService.php`
- `app/Services/DeploymentHealthService.php`
- `app/Http/Controllers/DeploymentController.php`
- `resources/views/admin/deployment/index.blade.php`
- `config/deployment.php`
- `database/migrations/2026_10_10_000028_deployment_control_panel.php`

راهنمای نصب و تنظیم DirectAdmin در `INSTALL-P1-S00-W02.fa.md` قرار دارد.
