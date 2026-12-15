# تغییرات نسخه 0.29.1

- رفع خطای 404 فایل‌های CSS، JavaScript، فونت و تصویر در Document Root دایرکت‌ادمین
- افزودن مسیر امن تحویل فایل‌های `assets`، `css` و `js` از پوشه `app/public`
- افزودن تحویل فایل‌های دیسک عمومی Laravel از `storage/app/public`
- افزودن Content-Type صحیح، Cache-Control و `nosniff`
- جلوگیری از Path Traversal و محدودکردن پسوندهای قابل انتشار
- افزودن آزمون رگرسیون برای فایل‌های ثابت صفحه ورود
