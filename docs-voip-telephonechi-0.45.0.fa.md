# تنظیم تلفنچی / Simotel SmartAPI — نسخه انشا 0.45.0

> این فایل برای متخصص تلفنچی است؛ آدرس واقعی دارای توکن را صرفاً از تب تلفن ابری پنل انشا کپی کنید. هیچ توکنی در بسته سورس نیست.

## مسیر ورودی

1. خط SIP پیشگامان با شماره `+982191097135` توسط تلفنچی به PBX متصل شود. Server=`ngn.pishgaman.net` و Username=`982191097135` مشخصات **خط پیشگامان** است، نه مشخصات داخلی مشاوران. رمز را از پنل امن مسئول فنی دریافت کنید؛ در این سند وجود ندارد.
2. فایل صوتی `ensha-welcome` در شروع تماس پخش شود؛ سپس یک SmartAPI node با نام `ensha_entry` ساخته شود.
3. «API Address» این گره = مقدار **SmartAPI URL** کپی‌شده از پنل `centres/1/integrations?tab=phone`.
4. در درخواست به API، `src`, `unique_id` و `app_name=ensha_entry` ارسال شوند؛ این فیلدها می‌توانند مستقیماً یا در `app_data` (JSON یا فرم) باشند. نام دقیق متغیرهای Dialplan باید توسط تکنسین با نمونه واقعی تأیید شود.
5. پاسخ نمونه تصمیم مسیریابی:

```json
{"ok":"1","commands":"PlayAnnouncement ('ensha-connected'); SetExten ('201'); Exit ('connect');"}
```

6. در Simotel خروجی `connect` را به گره شماره‌گیری داخلی **انتخاب‌شده در SetExten** وصل کنید. Timeout تلاش برای پاسخ **۳۰ ثانیه** تنظیم شود و ویژگی busy / no answer / caller hangup به‌درستی از هم تفکیک شود. خروجی `end` به Hangup وصل شود. با تلفنچی صحت پشتیبانی SetExten در نوع گره اتصال را بررسی کنید.

## آواها

`ensha-welcome`, `ensha-connected`, `ensha-no-appointment`, `ensha-not-yet`, `ensha-busy`, `ensha-no-answer`, `ensha-unavailable`, `ensha-error`.

برای خروجی‌های PBX از این mapping استفاده شود: `busy` -> `ensha-busy` و پایان، `timeout` واقعی پس از 30s -> `ensha-no-answer` و پایان، `network_error` -> `ensha-unavailable` و پایان. اگر تماس‌گیرنده پیش از 30s قطع کرد **نباید** no_answer ارسال شود.

## رویداد تماس

رویدادهای خام Simotel (CDR/Events) باید در آداپتور تلفنچی به قرارداد زیر تبدیل و **با احراز هویت توکن جداگانه Event URL** به API لاراول POST شوند:

```json
{"call_id":"PBX-SAME-UNIQUE-ID","event":"answered"}
{"call_id":"PBX-SAME-UNIQUE-ID","event":"completed","disconnect_reason":"normal"}
{"call_id":"PBX-SAME-UNIQUE-ID","event":"busy","disconnect_reason":"callee_busy"}
{"call_id":"PBX-SAME-UNIQUE-ID","event":"no_answer","ring_seconds":30,"disconnect_reason":"timeout"}
{"call_id":"PBX-SAME-UNIQUE-ID","event":"caller_abandoned","disconnect_reason":"caller_hangup"}
{"call_id":"PBX-SAME-UNIQUE-ID","event":"unavailable","disconnect_reason":"network_error"}
```

**این قرارداد، فرمت خام ادعاشده Simotel نیست.** این کد رویدادهای نرمال‌شده را دریافت می‌کند؛ نوشتن مبدل مطابق payload واقعی تجهیزات شما باید با تکنسین تلفنچی انجام شود. در صورت نبودن رویداد معتبر، پیامک هشدار صادر نمی‌شود. تایم‌اوت ۳۰ ثانیه و قطع زودهنگام باید از لاگ واقعی PBX تأیید شوند. رویداد `answered` قبل از `completed` الزامی است.

## دستورات جانبی و ملاحظات

- Simotel SmartAPI docs: https://simotel.com/wiki/fa/developers/simotelwebhooks/dialplanapicomponents/smart_api/
- Laravel package examples: https://packagist.org/packages/simotel/simotel-laravel-connect
- فقط HTTPS و منبع معتبر رویداد PBX؛ از توکن‌ها در log، اسکرین‌شات یا لینک عمومی استفاده نشود.
- سناریوهای ورودی SmartAPI: `entry/ensha_entry`, `busy`, `no_answer`, `unavailable`؛ مرحله‌های نتیجه باید **فقط** از شاخه مربوط PBX فراخوانی شوند، نه درخواست آزاد کاربر.
- در ساعات پیش از تماس، `ensha:voip-prewarm` داخلی آزاد را رزرو می‌کند و اندروید باید پیش از برقراری تماس SIP registered باشد. ظرفیت و رجیستری واقعی از پنل تلفنچی بررسی شود.
