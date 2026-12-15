<?php

namespace App\Services;


/** The same read-only policy resolution used by the public OTP endpoint. */
final class AuthOtpInspection
{
    public static function inspect(string $phone): array
    {
        $last = AuthOtpDiagnostics::latest($phone);
        try {
            // Do not supply the dashboard's centre: the public login of an
            // existing user resolves its own identity and scope.
            $decision = AuthSmsScope::decision($phone);
            $settings = $decision['settings'];
            return [
                'reason' => $decision['reason'],
                'identity_found' => $decision['user'] !== null,
                'setting_scope' => $settings ? ($settings->centre_id ? 'centre' : 'global') : null,
                'centre_id' => $settings?->centre_id,
                'ready' => $settings?->ready() ?? false,
                'send_enabled' => (bool) $settings?->send_enabled,
                'login_enabled' => (bool) $settings?->login_enabled,
                'driver' => $settings?->driver ?? ($settings && !$settings->centre_id ? 'sms_ippanel' : null),
                'last_request' => $last,
            ];
        } catch (\Throwable $e) {
            return [
                'reason' => 'inspection_exception',
                'exception_type' => get_class($e),
                'file' => basename($e->getFile()),
                'line' => $e->getLine(),
                'last_request' => $last,
            ];
        }
    }
}
