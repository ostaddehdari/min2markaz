<?php

namespace App\Support;

/** Final layout after role/permission filtering; keep integrations together and unique. */
final class SidebarNavigation
{
    public static function arrange(array $items, string $role, bool $canManageCentreIntegrations): array
    {
        $integrationSlugs = ['auth-sms', 'integrations', 'centre-messengers', 'global-messengers', 'sms-centres'];
        $result = [];
        $seen = [];
        $section = null;
        foreach ($items as $item) {
            if (isset($item['section'])) {
                $section = in_array($item['section'], ['اتصالات مرکز', 'اتصالات سامانه'], true) ? null : $item;
                continue;
            }
            $slug = $item['slug'] ?? '';
            if ($slug === '' || isset($seen[$slug]) || in_array($slug, $integrationSlugs, true)) {
                continue;
            }
            if ($section !== null) {
                $result[] = $section;
                $section = null;
            }
            $seen[$slug] = true;
            $result[] = $item;
        }
        if ($role === 'manager' && $canManageCentreIntegrations) {
            $result[] = ['section' => 'اتصالات مرکز'];
            $result[] = ['label'=>'تنظیمات پیامک و ورود','slug'=>'auth-sms','icon'=>'ki-filled ki-message-text'];
            $result[] = ['label'=>'پیام‌رسان‌های مرکز','slug'=>'centre-messengers','icon'=>'ki-filled ki-message-text-2'];
            $result[] = ['label'=>'درگاه بانکی، تلفن و هوش مصنوعی','slug'=>'integrations','icon'=>'ki-filled ki-data'];
        } elseif ($role === 'super_admin') {
            // admin.auth-sms.index redirects to centres.index. Do not duplicate that link.
            $result[] = ['section' => 'اتصالات سامانه'];
            $result[] = ['label'=>'پیام‌رسان‌های سامانه','slug'=>'global-messengers','icon'=>'ki-filled ki-message-text-2'];
        }
        return $result;
    }
}
