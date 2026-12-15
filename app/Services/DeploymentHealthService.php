<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DeploymentHealthService
{
    public function __construct(private readonly DeploymentFileService $files)
    {
    }

    public function report(): array
    {
        $checks = [];
        $this->check($checks, 'php', 'PHP 8.3 یا بالاتر', version_compare(PHP_VERSION, '8.3.0', '>='), PHP_VERSION, true);

        try {
            DB::connection()->getPdo();
            $this->check($checks, 'database', 'اتصال دیتابیس', true, DB::connection()->getDatabaseName(), true);
        } catch (Throwable $exception) {
            $this->check($checks, 'database', 'اتصال دیتابیس', false, $exception->getMessage(), true);
        }

        foreach ([storage_path() => 'storage', base_path('bootstrap/cache') => 'bootstrap/cache'] as $path => $label) {
            $this->check($checks, 'writable_'.$label, "دسترسی نوشتن {$label}", is_dir($path) && is_writable($path), $path, true);
        }

        $this->check($checks, 'environment', 'محیط production', app()->environment('production'), app()->environment(), true);
        $this->check($checks, 'debug', 'APP_DEBUG خاموش', ! (bool) config('app.debug'), config('app.debug') ? 'روشن' : 'خاموش', true);
        $this->check($checks, 'url', 'نشانی HTTPS', str_starts_with((string) config('app.url'), 'https://'), (string) config('app.url'), true);

        $pending = $this->pendingMigrations();
        $this->check($checks, 'migrations', 'Migrationهای باقی‌مانده', $pending === [], $pending === [] ? 'ندارد' : implode('، ', $pending), false);

        $scheduler = $this->heartbeat(storage_path('app/deployment/scheduler-heartbeat.json'), 180);
        $this->check($checks, 'scheduler', 'Scheduler', $scheduler['fresh'], $scheduler['detail'], false, $scheduler['exists'] ? 'warn' : 'warn');
        $queue = $this->heartbeat(storage_path('app/deployment/queue-heartbeat.json'), 600);
        $this->check($checks, 'queue', 'Queue worker', $queue['fresh'], $queue['detail'], false, 'warn');

        $free = @disk_free_space(base_path());
        $enoughDisk = $free !== false && $free >= 512 * 1024 * 1024;
        $this->check($checks, 'disk', 'فضای آزاد دیسک', $enoughDisk, $free === false ? 'نامشخص' : $this->humanBytes((int) $free), true);

        $source = $this->files->sourceReport();
        $this->check($checks, 'source', 'منبع Git دایرکت‌ادمین', $source['ready'], $source['ready'] ? 'آماده' : implode(' ', $source['errors']), false, 'warn');

        $criticalFailures = collect($checks)->where('critical', true)->where('status', 'fail')->count();

        return [
            'ok' => $criticalFailures === 0,
            'checks' => $checks,
            'source' => $source,
            'pending_migrations' => $pending,
            'checked_at' => now(),
        ];
    }

    private function pendingMigrations(): array
    {
        $files = collect(glob(database_path('migrations/*.php')) ?: [])->map(fn ($path) => pathinfo($path, PATHINFO_FILENAME));
        if (! Schema::hasTable('migrations')) {
            return $files->values()->all();
        }
        $ran = DB::table('migrations')->pluck('migration');

        return $files->diff($ran)->values()->all();
    }

    private function heartbeat(string $file, int $maximumAge): array
    {
        if (! is_file($file)) {
            return ['exists' => false, 'fresh' => false, 'detail' => 'هنوز سیگنالی ثبت نشده است.'];
        }
        $payload = json_decode((string) file_get_contents($file), true);
        $timestamp = isset($payload['timestamp']) ? strtotime((string) $payload['timestamp']) : false;
        $fresh = $timestamp !== false && (time() - $timestamp) <= $maximumAge;

        return [
            'exists' => true,
            'fresh' => $fresh,
            'detail' => $timestamp === false ? 'فایل سیگنال نامعتبر است.' : Carbon::createFromTimestamp($timestamp)->diffForHumans(),
        ];
    }

    private function check(array &$checks, string $key, string $label, bool $passed, string $detail, bool $critical, string $failedStatus = 'fail'): void
    {
        $checks[] = [
            'key' => $key,
            'label' => $label,
            'status' => $passed ? 'pass' : $failedStatus,
            'detail' => $detail,
            'critical' => $critical,
        ];
    }

    private function humanBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = 0;
        $value = (float) $bytes;
        while ($value >= 1024 && $index < count($units) - 1) {
            $value /= 1024;
            $index++;
        }

        return number_format($value, $index === 0 ? 0 : 1).' '.$units[$index];
    }
}
