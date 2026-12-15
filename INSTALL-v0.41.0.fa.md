# نصب نسخه ۰٫۴۱٫۰
۱. از فایل‌ها و پایگاه‌داده پشتیبان بگیرید.
۲. ZIP را در ریشه دامنه استخراج کنید؛ پوشه اصلی بسته ensha است.
۳. محتوای پوشه ensha را جایگزین سورس برنامه کنید.
۴. php artisan migrate --force
۵. php artisan optimize:clear
۶. در صورت استفاده از queue: php artisan queue:restart
۷. storage و bootstrap/cache باید قابل نوشتن باشند.

افزونه وردپرس در این نسخه تغییری ندارد.
