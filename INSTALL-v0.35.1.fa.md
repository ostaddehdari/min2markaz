# نصب اصلاح تقویم 0.35.1

این اصلاح مخصوص Laravel است؛ اگر افزونه وردپرس 0.35.0 نصب است، آن را تغییر ندهید.

1. ZIP را باز کنید و **محتویات پوشه ensha** را در staging تعریف‌شده پنل Deploy قرار دهید. فایل VERSION و artisan باید مستقیم داخل staging باشند؛ VERSION این بسته 0.35.1 است.
2. در پنل Deploy بررسی نسخه و سپس استقرار را اجرا کنید. فایل env و storage سایت فعلی را جایگزین نکنید. این بسته داده آزمایشی ندارد.
3. پس از استقرار صفحه تقویم را یک بار با Ctrl+Shift+R تازه کنید. روی موبایل صفحه را دوباره باز کنید.

در نصب دستی، سورس را با حفظ env و storage جایگزین کنید و از ریشه نصب با PHP همان هاست اجرا کنید:

```bash
/usr/local/php83/bin/php artisan optimize:clear
/usr/local/php83/bin/php artisan config:cache
/usr/local/php83/bin/php artisan view:cache
```

این اصلاح نسبت به 0.35.0 migration یا نصب وابستگی جدید ندارد. اگر هنوز روی نسخه قدیمی‌تر هستید، ارتقای اصلی و migrationهای راهنمای INSTALL-v0.35.0.fa.md نیز لازم‌اند.

مسیر جدید کتابخانه: /assets/vendors/daypilot/daypilot-javascript.min.js?v=0.35.1
مسیر اسکریپت تقویم: /js/stage06-scheduler.js?v=0.35.1

فقط مسیر دقیق فایل قدیمی سازگار شده است؛ کل پوشه vendor را در وب‌سرور عمومی نکنید.
