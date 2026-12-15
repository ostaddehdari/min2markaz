<?php

return [
    // Ensha stores appointment starts_at/ends_at in application local time.
    'timezone' => env('ENSHA_VOIP_TIMEZONE', 'Asia/Tehran'),
    'early_minutes' => (int) env('ENSHA_VOIP_EARLY_MINUTES', 10),
    'prewarm_minutes' => (int) env('ENSHA_VOIP_PREWARM_MINUTES', 12),
    'ready_within_seconds' => 120,
    // Set true only if ALL phone appointments must be fully paid before connection.
    'require_paid' => (bool) env('ENSHA_VOIP_REQUIRE_PAID', false),
    'enable_sms_dispatch' => (bool) env('ENSHA_VOIP_SMS_ENABLED', false),
];
