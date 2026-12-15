<?php

namespace App\Services;

use RuntimeException;

class DeploymentLock
{
    /** @var resource|null */
    private $handle = null;

    public function acquire(): void
    {
        $directory = storage_path('framework');
        if (! is_dir($directory) && ! mkdir($directory, 0770, true) && ! is_dir($directory)) {
            throw new RuntimeException('پوشهٔ قفل استقرار قابل ساخت نیست.');
        }

        $this->handle = fopen($directory.'/deployment.lock', 'c+');
        if ($this->handle === false || ! flock($this->handle, LOCK_EX | LOCK_NB)) {
            $this->release();
            throw new RuntimeException('یک عملیات استقرار دیگر در حال اجرا است.');
        }

        ftruncate($this->handle, 0);
        fwrite($this->handle, json_encode([
            'pid' => getmypid(),
            'started_at' => now()->toIso8601String(),
        ], JSON_UNESCAPED_UNICODE));
        fflush($this->handle);
    }

    public function release(): void
    {
        if (is_resource($this->handle)) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
        }
        $this->handle = null;
    }

    public function __destruct()
    {
        $this->release();
    }
}
