# راهنمای ارتقای انشا از 0.44.21 به 0.45.0 (VoIP / SmartAPI)

## پیش‌نیاز و پشتیبان

- سورس مبنا: `ensha-source-v0.44.21-directadmin-counselor-report-save-fix(1).zip`؛ از فایل‌های واقعی همین نسخه استفاده شده است.
- بسته حاضر شامل **کل سورس نسخه 0.45.0** است و `.env`, `vendor`, DB و فایل‌های runtime سایت زنده را شامل نمی‌شود. فایل `.env` و دیتابیس واقعی **نباید با نسخه نمونه جایگزین شوند**.
- پیش از هر انتشار، از پایگاه‌داده کامل، سورس زنده و `.env` بکاپ جداگانه بگیرید و در staging اجرا کنید.
- **رمز SIP پیشگامان داخل ZIP و دیتابیس seed نیست**؛ آن را پس از نصب در فرم Password ثبت و در صورت افشای قبلی تعویض کنید.

## نصب از طریق DirectAdmin / Git

1. سورس به نسخه `0.45.0` به شیوه به‌روزرسانی فعلی پروژه deploy شود؛ مسیرهای `storage`, `vendor`, `.env`، `.git` و `public/storage` حفظ شوند. در صورت استفاده از Git، ابتدا commit و سپس از مسیر کنترل‌شده deploy کنید.
2. از محل پروژه با PHP CLI دارای extensionهای لازم: `php artisan down` سپس `php artisan optimize:clear` و `php artisan migrate --force` اجرا شود.
3. `APP_URL` باید نشانی واقعی سایت باشد، مانند `https://markaz.enshaa.ir` و SSL معتبر داشته باشد.
4. `php artisan route:list --path=voip` و `php artisan about` یا `php artisan route:list --path=centres`، سپس `php artisan view:cache` و `php artisan up`.
5. CRON قبلی Laravel `schedule:run` باید هر دقیقه اجرا شود؛ فرمان `ensha:voip-prewarm` خودکار به scheduler موجود افزوده شده است. صف SMS قبلی انشا با `ensha:sms-send` باقی است.
6. روی نسخه آزمایشی `php artisan test --filter=Voip0450Test` و سپس کل آزمون‌های قبلی اجرا شوند.
7. صفحه `/centres/1/integrations?tab=phone` را باز کنید. مشخصات غیرمحرمانه خط پیشگامان باید درج شده باشد. Password و ظرفیت‌ها را پس از دریافت قرارداد سرویس‌دهنده کامل کنید.
8. در تلفنچی داخلی‌های SIP واقعی بسازید؛ آن‌ها را در پنل اضافه کنید؛ مشاوران/منشی‌ها را به مرکز اختصاص دهید، وضعیت آماده را تنظیم و توکن جدا برای هر گوشی صادر کنید.
9. SmartAPI URL و Event URL از پنل کپی و در Simotel/آداپتور وارد شوند؛ خروجی `connect/end` و مسیر نتیجه پاسخ را با فایل `docs-voip-telephonechi-0.45.0.fa.md` تنظیم کنید.
10. برای شروع، `ENSHA_VOIP_SMS_ENABLED=false` نگه داشته شود؛ پس از تأیید واقعی busy و no_answer و داشتن SMS Provider فعال، مقدار `true` شود و `php artisan config:cache` اجرا گردد.
11. تا پایان تأیید تمامی مراحل، گزینه «فعال‌سازی مسیریابی SmartAPI» در مرکز غیرفعال بماند.

## تنظیمات اختیاری محیط

```dotenv
ENSHA_VOIP_TIMEZONE=Asia/Tehran
ENSHA_VOIP_EARLY_MINUTES=10
ENSHA_VOIP_PREWARM_MINUTES=12
ENSHA_VOIP_REQUIRE_PAID=false
ENSHA_VOIP_SMS_ENABLED=false
```

## محدودیت‌های نسخه

- **این نسخه از راه دور روی سایت نصب نشده**؛ هیچ تماس زنده‌ای تأیید نشده است.
- مرکز ۱ با شماره و SIP server/username به‌صورت امن seed می‌شود و با `enabled=false` آغاز می‌کند. رمز واردشده توسط مالک در گفتگو در سورس درج نشده است.
- وضعیت واقعی busy/no-answer از رویداد نرمال‌شده PBX لازم است؛ اتصال خام Simotel Event API به JSON قرارداد این نسخه هنوز باید با نمونه payload واقعی تلفنچی تطبیق داده شود.
- `voip-android-prototype/` پروژه **نمونه اولیه Foreground** است، نه APK منتشرشده یا برنامه با سرویس پایدار پس‌زمینه. برای دریافت تماس در پس‌زمینه، سرویس Foreground/Telecom و آزمون SIP، FCM/Push و بررسی مجوزهای SDK لازم است.
- تابلوی PHP سناریو **فقط پیش‌نویس غیراجرایی** را نگه می‌دارد؛ اجرای آزاد PHP از پنل غیرفعال است.
- پروژه اصلی در ZIP اولیه `vendor/` ندارد، پس تست کامل Laravel نیازمند نصب Composer در محیط آماده‌سازی است.
- DB migration افزایشی است و down عمداً داده‌های تماس را پاک نمی‌کند. Rollback کد نیازمند نگه‌داشتن اسکیمای جدید یا بازگرداندن بکاپ سازگار است.
