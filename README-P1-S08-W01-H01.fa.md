# Ensha v0.29.1 — Hotfix فایل‌های ثابت DirectAdmin

در تنظیم فعلی هاست، LiteSpeed درخواست‌های `/assets`، `/css` و `/js` را به Front Controller لاراول می‌فرستد، درحالی‌که فایل‌ها در `app/public` قرار دارند. نتیجه، پاسخ 404 لاراول برای همه استایل‌ها و اسکریپت‌ها بود.

این Hotfix یک مسیر امن داخل Laravel ایجاد می‌کند تا فایل‌های عمومی از محل واقعی برنامه ارسال شوند. پس از نصب، تغییر دستی Document Root یا کپی دستی فایل‌ها لازم نیست.

## معیار پذیرش

- `/assets/vendors/keenicons/styles.bundle.css` پاسخ 200 و `text/css` بدهد.
- `/assets/css/styles.css` پاسخ 200 بدهد.
- `/assets/css/core.bundle.css` پاسخ 200 بدهد.
- `/css/ensha.css` پاسخ 200 بدهد.
- `/js/ensha.js` پاسخ 200 و `application/javascript` بدهد.
- مسیرهای دارای `..` یا پسوند غیرمجاز قابل دریافت نباشند.
