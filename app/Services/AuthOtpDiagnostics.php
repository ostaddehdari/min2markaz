<?php

namespace App\Services;

use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\Cache;

/** Short-lived diagnostic metadata only. Never store credentials, OTP, or session data. */
final class AuthOtpDiagnostics
{
    private static function key(string $phone): ?string
    {
        $phone = PhoneNormalizer::normalize($phone);
        $secret = (string) config('app.key');
        if ($secret === '' || !preg_match('/^09[0-9]{9}$/D', $phone)) return null;
        return 'auth-otp-diagnostic:v1:'.hash_hmac('sha256', $phone, $secret);
    }

    public static function record(string $phone, string $reason, string $stage, ?string $reference, ?\Throwable $error = null): void
    {
        try {
            $key = self::key($phone);
            if ($key === null) return;
            $entry = ['reason'=>$reason, 'stage'=>$stage, 'reference'=>$reference, 'at'=>now()->toIso8601String()];
            if ($error !== null) {
                $entry['exception_type'] = get_class($error);
                $entry['file'] = basename($error->getFile());
                $entry['line'] = $error->getLine();
            }
            Cache::put($key, $entry, 86400);
        } catch (\Throwable) {
            // Diagnostics must never prevent legitimate authentication.
        }
    }

    public static function latest(string $phone): ?array
    {
        try {
            $key = self::key($phone);
            $value = $key !== null ? Cache::get($key) : null;
            return is_array($value) ? $value : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
