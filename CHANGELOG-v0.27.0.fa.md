# تغییرات نسخه 0.27.0

- افزودن پنل «استقرار و نگهداری» ویژهٔ مدیر کل
- افزودن مجوز `deployments.manage` فقط برای نقش `super_admin`
- افزودن بکاپ و بازیابی MySQL/MariaDB بدون shell و `proc_open`
- افزودن بکاپ فایل‌ها و `.env` در فضای غیرعمومی
- افزودن استقرار از staging مربوط به DirectAdmin Git
- افزودن rollback خودکار و بازگشت دستی همراه بکاپ ایمنی
- افزودن بررسی سلامت Queue، Scheduler، Migration، PHP، دیتابیس، HTTPS و فضای دیسک
- افزودن گزارش دیتابیسی، Audit Log و گزارش فایل
- افزودن Queue/Scheduler heartbeat و راهنمای Cron هاست اشتراکی
- جلوگیری از استقرار هنگام تغییر `composer.lock`
- افزودن ۴ آزمون Feature برای دسترسی، مجوز، تأیید رمز و ثبت بررسی سلامت
