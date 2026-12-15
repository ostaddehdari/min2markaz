<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DeploymentQueueHeartbeat implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $directory = storage_path('app/deployment');
        if (! is_dir($directory)) {
            mkdir($directory, 0770, true);
        }
        file_put_contents($directory.'/queue-heartbeat.json', json_encode([
            'timestamp' => now()->toIso8601String(),
            'connection' => config('queue.default'),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX);
    }
}
