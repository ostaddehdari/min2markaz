# Ensha v0.28.0 — ENSHA-P1-S07-W02

این ورک بخش عمومی مرحله S07 نقشه اصلی را تکمیل می‌کند: مراجع واردشده در WordPress می‌تواند نوبت‌های خود را ببیند، نوبت آینده را لغو یا جابه‌جا کند و فرم پذیرش را به‌صورت پیش‌نویس یا نهایی ثبت کند.

## قابلیت‌ها

- `GET /api/v1/centres/{centre}/portal/appointments`
- `POST /api/v1/centres/{centre}/portal/appointments/{publicId}/cancel`
- `POST /api/v1/centres/{centre}/portal/appointments/{publicId}/reschedule`
- `GET /api/v1/centres/{centre}/portal/intake`
- `POST /api/v1/centres/{centre}/portal/intake`
- Shortcode رزرو: `[ensha_booking]`
- Shortcode نوبت‌های من: `[ensha_appointments]`
- Shortcode فرم پذیرش: `[ensha_intake]`
- سه ویجت متناظر در Elementor

## امنیت

- تمام درخواست‌ها با HMAC-SHA256، Timestamp و Nonce امضا می‌شوند.
- تمام درخواست‌های تغییردهنده کلید Idempotency دارند.
- نوبت با `public_id` عمومی پیدا می‌شود، ولی مرکز و مراجع متصل نیز هم‌زمان کنترل می‌شوند.
- فقط نوبت آینده با وضعیت `pending` یا `confirmed` از پرتال قابل لغو و جابه‌جایی است.
- جابه‌جایی از سرویس اتمیک تقویم استفاده می‌کند و ظرفیت اسلات‌ها زیر قفل ردیف تغییر می‌کند.
- کلید API در HTML یا JavaScript وردپرس نمایش داده نمی‌شود.

## معیار پذیرش

- حساب WordPress فقط نوبت‌های مراجع متصل به خودش را مشاهده کند.
- حساب دیگر نتواند نوبت را لغو یا جابه‌جا کند.
- لغو ظرفیت را یک بار آزاد کند و Replay پاسخ قبلی را برگرداند.
- جابه‌جایی ظرفیت مبدأ و مقصد را سازگار نگه دارد.
- فرم پذیرش برای هر مراجع Upsert شود و رکورد تکراری نسازد.
- سه Shortcode و سه ویجت Elementor ثبت شوند.
- آزمون اختصاصی و کل مجموعه برنامه موفق باشند.

## خط مبنا

- نسخه مورد انتظار: `0.27.0`
- نسخه پس از نصب: `0.28.0`
- نصب Laravel از پنل `/admin/deployment` انجام می‌شود.
