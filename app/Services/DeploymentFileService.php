<?php

namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DeploymentFileService
{
    public function sourceReport(): array
    {
        $configured = trim((string) config('deployment.source_path'));
        $real = $configured !== '' ? realpath($configured) : false;
        $errors = [];

        if ($configured === '' || $real === false || ! is_dir($real)) {
            $errors[] = 'پوشهٔ منبع Git وجود ندارد.';
        } elseif ($real === realpath(base_path())) {
            $errors[] = 'پوشهٔ منبع نباید همان پوشهٔ سایت زنده باشد.';
        } else {
            foreach (['artisan', 'composer.json', 'composer.lock', 'VERSION'] as $required) {
                if (! is_file($real.'/'.$required)) {
                    $errors[] = "فایل {$required} در منبع Git وجود ندارد.";
                }
            }
            foreach ((array) config('deployment.managed_paths', []) as $path) {
                $this->assertRelativePath($path);
                if (! file_exists($real.'/'.$path) && ! is_link($real.'/'.$path)) {
                    $errors[] = "مسیر {$path} در منبع Git وجود ندارد.";
                }
            }
        }

        $currentLock = base_path('composer.lock');
        $sourceLock = $real ? $real.'/composer.lock' : null;
        $composerChanged = $sourceLock && is_file($sourceLock) && is_file($currentLock)
            ? ! hash_equals(hash_file('sha256', $currentLock), hash_file('sha256', $sourceLock))
            : false;
        if ($composerChanged && ! config('deployment.allow_composer_lock_changes')) {
            $errors[] = 'composer.lock تغییر کرده است؛ ابتدا وابستگی‌ها را در DirectAdmin آماده کنید.';
        }

        $currentVersion = $this->version(base_path('VERSION'));
        $targetVersion = $real ? $this->version($real.'/VERSION') : null;

        return [
            'ready' => $errors === [],
            'configured_path' => $configured,
            'real_path' => $real ?: null,
            'current_version' => $currentVersion,
            'target_version' => $targetVersion,
            'update_available' => $errors === [] && $currentVersion && $targetVersion
                ? version_compare($targetVersion, $currentVersion, '>')
                : false,
            'composer_changed' => $composerChanged,
            'errors' => $errors,
        ];
    }

    public function createBackupDirectory(string $label): string
    {
        $root = $this->backupRoot();
        $this->ensureDirectory($root);
        $directory = $root.'/'.now()->format('Ymd-His').'-'.Str::slug($label).'-'.Str::lower(Str::random(8));
        $this->ensureDirectory($directory);
        $this->ensureDirectory($directory.'/original');

        return $directory;
    }

    public function snapshotFiles(string $backupDirectory): array
    {
        $paths = (array) config('deployment.managed_paths', []);
        foreach ($paths as $relative) {
            $this->assertRelativePath($relative);
            $source = base_path($relative);
            if (file_exists($source) || is_link($source)) {
                $this->copy($source, $backupDirectory.'/original/'.$relative);
            }
        }
        if (is_file(base_path('.env'))) {
            $this->copy(base_path('.env'), $backupDirectory.'/.env');
        }

        return $paths;
    }

    public function installFromSource(string $source): void
    {
        $source = realpath($source) ?: throw new RuntimeException('پوشهٔ منبع Git معتبر نیست.');
        foreach ((array) config('deployment.managed_paths', []) as $relative) {
            $this->assertRelativePath($relative);
            $from = $source.'/'.$relative;
            $to = base_path($relative);
            if (! file_exists($from) && ! is_link($from)) {
                throw new RuntimeException("مسیر {$relative} در نسخهٔ جدید وجود ندارد.");
            }
            $this->remove($to);
            $this->copy($from, $to);
        }
    }

    public function restoreFiles(string $backupDirectory): void
    {
        $backupDirectory = $this->validatedBackupDirectory($backupDirectory);
        $manifest = $this->readManifest($backupDirectory);
        foreach (($manifest['managed_paths'] ?? []) as $relative) {
            $this->assertRelativePath($relative);
            $backup = $backupDirectory.'/original/'.$relative;
            $live = base_path($relative);
            $this->remove($live);
            if (file_exists($backup) || is_link($backup)) {
                $this->copy($backup, $live);
            }
        }
        if (is_file($backupDirectory.'/.env')) {
            $this->copy($backupDirectory.'/.env', base_path('.env'));
        }
    }

    public function writeManifest(string $directory, array $manifest): void
    {
        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents($directory.'/manifest.json', $json, LOCK_EX) === false) {
            throw new RuntimeException('نوشتن شناسنامهٔ بکاپ ناموفق بود.');
        }
    }

    public function readManifest(string $directory): array
    {
        $directory = $this->validatedBackupDirectory($directory);
        $file = $directory.'/manifest.json';
        if (! is_file($file)) {
            throw new RuntimeException('شناسنامهٔ بکاپ وجود ندارد.');
        }

        try {
            return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new RuntimeException('شناسنامهٔ بکاپ معتبر نیست.', 0, $exception);
        }
    }

    public function prune(): void
    {
        $maximum = max(1, (int) config('deployment.max_backups', 5));
        $directories = glob($this->backupRoot().'/*', GLOB_ONLYDIR) ?: [];
        usort($directories, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice($directories, $maximum) as $directory) {
            $this->remove($directory);
        }
    }

    public function validatedBackupDirectory(string $directory): string
    {
        $root = realpath($this->backupRoot());
        $real = realpath($directory);
        if ($root === false || $real === false || ! is_dir($real) || ! str_starts_with($real.'/', rtrim($root, '/').'/')) {
            throw new RuntimeException('مسیر بکاپ مجاز نیست.');
        }

        return $real;
    }

    private function backupRoot(): string
    {
        return rtrim((string) config('deployment.backup_path'), '/');
    }

    private function version(string $file): ?string
    {
        if (! is_file($file)) {
            return null;
        }
        $version = trim((string) file_get_contents($file));

        return preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-+][A-Za-z0-9.-]+)?$/', $version) ? $version : null;
    }

    private function assertRelativePath(string $path): void
    {
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, '..') || str_contains($path, "\0")) {
            throw new RuntimeException("مسیر مدیریت‌شدهٔ نامعتبر: {$path}");
        }
    }

    private function copy(string $source, string $destination): void
    {
        if (is_link($source)) {
            throw new RuntimeException("پیوند نمادین در مسیر استقرار مجاز نیست: {$source}");
        }
        if (is_dir($source)) {
            $this->ensureDirectory($destination);
            $iterator = new \FilesystemIterator($source, \FilesystemIterator::SKIP_DOTS);
            foreach ($iterator as $item) {
                $this->copy($item->getPathname(), $destination.'/'.$item->getFilename());
            }
            return;
        }

        $this->ensureDirectory(dirname($destination));
        if (! copy($source, $destination)) {
            throw new RuntimeException("کپی فایل {$source} ناموفق بود.");
        }
        @chmod($destination, fileperms($source) & 0777);
    }

    private function remove(string $path): void
    {
        if (! file_exists($path) && ! is_link($path)) {
            return;
        }
        if (is_link($path) || is_file($path)) {
            if (! unlink($path)) {
                throw new RuntimeException("حذف فایل {$path} ناموفق بود.");
            }
            return;
        }

        $iterator = new \FilesystemIterator($path, \FilesystemIterator::SKIP_DOTS);
        foreach ($iterator as $item) {
            $this->remove($item->getPathname());
        }
        if (! rmdir($path)) {
            throw new RuntimeException("حذف پوشهٔ {$path} ناموفق بود.");
        }
    }

    private function ensureDirectory(string $directory): void
    {
        if (! is_dir($directory) && ! mkdir($directory, 0770, true) && ! is_dir($directory)) {
            throw new RuntimeException("ساخت پوشهٔ {$directory} ناموفق بود.");
        }
    }
}
