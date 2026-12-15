<?php

namespace App\Services;

use App\Models\DeploymentRun;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class DeploymentManager
{
    public function __construct(
        private readonly DeploymentLock $lock,
        private readonly DeploymentFileService $files,
        private readonly DatabaseSnapshotService $database,
        private readonly DeploymentHealthService $health,
    ) {
    }

    public function backup(User $actor): DeploymentRun
    {
        return $this->execute('backup', $actor, function (DeploymentRun $run, array &$output) {
            $bundle = $this->createBundle($run, 'manual-backup', $output);
            $output[] = 'بکاپ کامل با موفقیت ساخته شد.';

            return ['backup_path' => $bundle, 'summary' => ['backup_created' => true]];
        });
    }

    public function migrate(User $actor): DeploymentRun
    {
        return $this->execute('migrate', $actor, function (DeploymentRun $run, array &$output) {
            $bundle = $this->createBundle($run, 'before-migrate', $output);
            $this->maintenance(true, $output);
            try {
                $this->artisan('optimize:clear', [], $output);
                $this->artisan('migrate', ['--force' => true], $output);
                $this->importPersonality043Demo($output);
                $this->artisan('optimize', [], $output);
            } catch (Throwable $exception) {
                $output[] = 'Migration ناموفق بود؛ بازیابی خودکار آغاز شد.';
                $this->restoreBundle($bundle, $output);
                throw $exception;
            } finally {
                $this->maintenance(false, $output);
            }

            return ['backup_path' => $bundle, 'summary' => ['migrated' => true]];
        });
    }

    public function rebuildCache(User $actor): DeploymentRun
    {
        return $this->execute('cache', $actor, function (DeploymentRun $run, array &$output) {
            $this->artisan('optimize:clear', [], $output);
            $this->artisan('optimize', [], $output);

            return ['summary' => ['cache_rebuilt' => true]];
        });
    }

    public function healthCheck(User $actor): DeploymentRun
    {
        return $this->execute('health', $actor, function (DeploymentRun $run, array &$output) {
            $report = $this->health->report();
            foreach ($report['checks'] as $check) {
                $output[] = strtoupper($check['status']).' '.$check['label'].': '.$check['detail'];
            }

            return ['summary' => ['ok' => $report['ok'], 'checks' => $report['checks']]];
        });
    }

    public function apply(User $actor): DeploymentRun
    {
        $source = $this->files->sourceReport();
        if (! $source['ready']) {
            throw new RuntimeException(implode(' ', $source['errors']));
        }
        if (! $source['target_version'] || ! $source['current_version'] || ! version_compare($source['target_version'], $source['current_version'], '>')) {
            throw new RuntimeException('نسخهٔ منبع Git باید از نسخهٔ نصب‌شده جدیدتر باشد.');
        }

        return $this->execute('apply', $actor, function (DeploymentRun $run, array &$output) use ($source) {
            $run->update(['target_version' => $source['target_version']]);
            $bundle = $this->createBundle($run, 'before-'.$source['target_version'], $output);
            $this->maintenance(true, $output);

            try {
                $this->files->installFromSource($source['real_path']);
                $output[] = 'فایل‌های نسخهٔ جدید جایگزین شدند.';
                $this->artisan('optimize:clear', [], $output);
                $this->artisan('migrate', ['--force' => true], $output);
                $this->importPersonality043Demo($output);
                $this->artisan('storage:link', [], $output, [0]);
                $this->artisan('optimize', [], $output);

                $report = $this->health->report();
                if (! $report['ok']) {
                    throw new RuntimeException('آزمون سلامت پس از استقرار ناموفق بود.');
                }
                $output[] = 'آزمون سلامت پس از استقرار موفق بود.';
            } catch (Throwable $exception) {
                $output[] = 'استقرار ناموفق بود؛ بازگشت خودکار آغاز شد.';
                try {
                    $this->restoreBundle($bundle, $output);
                    $output[] = 'بازگشت خودکار با موفقیت انجام شد.';
                } catch (Throwable $rollbackException) {
                    $output[] = 'بازگشت خودکار ناموفق بود: '.$rollbackException->getMessage();
                    throw new RuntimeException($exception->getMessage().' | خطای rollback: '.$rollbackException->getMessage(), 0, $exception);
                }
                throw $exception;
            } finally {
                $this->maintenance(false, $output);
            }

            return [
                'backup_path' => $bundle,
                'target_version' => $source['target_version'],
                'summary' => ['deployed' => true, 'health_ok' => true],
            ];
        });
    }

    /** Automatically import only explicitly tagged 0.43 demo data after normal deployment. */
    private function importPersonality043Demo(array &$output): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('assessments')) {
            $output[] = 'نمونه‌های 0.43: جدول آزمون هنوز موجود نیست.';
            return;
        }
        $codes = ['GF-PERSONALITY-SELF', 'GF-PERSONALITY-OTHERS', 'GF-OLFAT'];
        $centres = DB::table('assessments')->whereIn('code', $codes)
            ->select('centre_id')->groupBy('centre_id')
            ->havingRaw('COUNT(DISTINCT code) = 3')->pluck('centre_id');
        if ($centres->isEmpty()) {
            $output[] = 'نمونه‌های 0.43: مرکز دارای هر سه آزمون یافت نشد؛ اطلاعات واقعی دست نخورده باقی ماند.';
            return;
        }
        foreach ($centres as $centreId) {
            try {
                $exit = Artisan::call('ensha:seed-personality-043', ['--centre' => (int) $centreId, '--force' => true]);
                $output[] = 'نمونه‌های 0.43 / مرکز '.$centreId.': '.($exit === 0 ? 'درون‌ریزی موفق' : 'ناموفق؛ شرایط آزمون‌ها بررسی شود');
                $detail = trim(Artisan::output());
                if ($detail !== '') $output[] = mb_substr($detail, 0, 3000);
                // Repair only flagged DEMO043 responses after seeding, so the new canonical
                // Gravity question mapping is applied and future deploys stay idempotent.
                $repair = app(\App\Services\PersonalityDemoAnswerRepairService::class)->repairCentre((int) $centreId);
                $output[] = 'ممیزی/ترمیم نمونه‌های من و مردم: '.json_encode([
                    'examined'=>$repair['examined'], 'demo'=>$repair['demo'],
                    'updated'=>$repair['updated'], 'created'=>$repair['created'],
                    'unresolved'=>$repair['unresolved'],
                ],JSON_UNESCAPED_UNICODE);
            } catch (Throwable $exception) {
                $output[] = 'نمونه‌های 0.43 / مرکز '.$centreId.': خطا در داده‌های نمونه: '.$exception->getMessage();
            }
        }
    }

    public function rollback(User $actor, DeploymentRun $target): DeploymentRun
    {
        if (! $target->backup_path) {
            throw new RuntimeException('این عملیات بکاپ قابل بازیابی ندارد.');
        }
        $selectedBundle = $this->files->validatedBackupDirectory($target->backup_path);
        $actorId = $actor->id;
        $fromVersion = $this->currentVersion();
        $output = [];
        $this->lock->acquire();

        try {
            $safetyRun = DeploymentRun::create([
                'user_id' => $actorId,
                'action' => 'pre_rollback_backup',
                'status' => 'running',
                'from_version' => $fromVersion,
                'started_at' => now(),
            ]);
            $safety = $this->createBundle($safetyRun, 'before-rollback', $output);
            $safetyRun->update(['status' => 'completed', 'completed_at' => now(), 'output' => implode("\n", $output)]);

            $this->maintenance(true, $output);
            try {
                $this->restoreBundle($selectedBundle, $output);
                $this->artisan('optimize:clear', [], $output);
                $this->artisan('optimize', [], $output);
            } finally {
                $this->maintenance(false, $output);
            }

            // The database restore can remove the in-flight row, so record it afterwards.
            $run = DeploymentRun::create([
                'user_id' => $actorId,
                'action' => 'rollback',
                'status' => 'completed',
                'from_version' => $fromVersion,
                'target_version' => $this->currentVersion(),
                'backup_path' => $safety,
                'summary' => ['restored_run_id' => $target->id, 'safety_backup' => $safety],
                'output' => implode("\n", $output),
                'started_at' => now(),
                'completed_at' => now(),
            ]);
            $this->writeLog($run, $output);
            $this->files->prune();

            return $run;
        } finally {
            $this->lock->release();
        }
    }

    private function execute(string $action, User $actor, callable $operation): DeploymentRun
    {
        $run = DeploymentRun::create([
            'user_id' => $actor->id,
            'action' => $action,
            'status' => 'running',
            'from_version' => $this->currentVersion(),
            'started_at' => now(),
        ]);
        $output = [];

        try {
            $this->lock->acquire();
            $result = $operation($run, $output) ?? [];
            $run->update(array_merge($result, [
                'status' => 'completed',
                'output' => implode("\n", $output),
                'completed_at' => now(),
            ]));
            $this->writeLog($run, $output);
            $this->files->prune();
        } catch (Throwable $exception) {
            $output[] = 'ERROR: '.$exception->getMessage();
            try {
                $run->update([
                    'status' => 'failed',
                    'output' => implode("\n", $output),
                    'summary' => ['error' => $exception->getMessage()],
                    'completed_at' => now(),
                ]);
                $this->writeLog($run, $output);
            } catch (Throwable) {
                $this->writeEmergencyLog($action, $output);
            }
            throw $exception;
        } finally {
            $this->lock->release();
        }

        return $run->fresh();
    }

    private function createBundle(DeploymentRun $run, string $label, array &$output): string
    {
        $directory = $this->files->createBackupDirectory($label);
        // Persist the path before dumping so an automatic DB restore retains it.
        $run->update(['backup_path' => $directory]);
        $managed = $this->files->snapshotFiles($directory);
        $database = $this->database->create($directory.'/database.enshadb.gz');
        $this->files->writeManifest($directory, [
            'format' => 1,
            'created_at' => now()->toIso8601String(),
            'created_by' => $run->user_id,
            'run_id' => $run->id,
            'version' => $this->currentVersion(),
            'managed_paths' => $managed,
            'database_file' => 'database.enshadb.gz',
            'database' => $database,
        ]);
        $output[] = "بکاپ کامل در {$directory} ساخته شد.";
        $output[] = "دیتابیس: {$database['tables']} جدول و {$database['rows']} رکورد.";

        return $directory;
    }

    private function restoreBundle(string $directory, array &$output): void
    {
        $directory = $this->files->validatedBackupDirectory($directory);
        $manifest = $this->files->readManifest($directory);
        $databaseFile = $directory.'/'.($manifest['database_file'] ?? 'database.enshadb.gz');
        $this->database->restore($databaseFile);
        DB::purge();
        DB::reconnect();
        $output[] = 'دیتابیس از بکاپ بازیابی شد.';
        $this->files->restoreFiles($directory);
        $output[] = 'فایل‌ها و .env از بکاپ بازیابی شدند.';
    }

    private function artisan(string $command, array $parameters, array &$output, array $acceptedCodes = [0]): void
    {
        $code = Artisan::call($command, $parameters);
        $text = trim(Artisan::output());
        $output[] = '$ artisan '.$command.($text !== '' ? "\n".$text : '');
        if (! in_array($code, $acceptedCodes, true)) {
            throw new RuntimeException("دستور {$command} با کد {$code} متوقف شد.");
        }
    }

    /**
     * A web request must never put its own application into maintenance mode.
     * Doing so makes the in-flight /admin/deployment/apply request return HTTP 503
     * and can leave the site offline if the PHP worker is terminated.
     * CLI deployments keep the original maintenance behaviour.
     */
    private function maintenance(bool $enabled, array &$output): void
    {
        if (! app()->runningInConsole()) {
            $output[] = $enabled
                ? 'Web deployment: maintenance mode skipped to keep the request reachable.'
                : 'Web deployment: no maintenance state to release.';
            return;
        }

        try {
            $this->artisan($enabled ? 'down' : 'up', $enabled ? ['--retry' => 60] : [], $output);
        } catch (Throwable $exception) {
            if ($enabled) {
                throw $exception;
            }
            $output[] = 'هشدار خروج از حالت تعمیر: '.$exception->getMessage();
        }
    }

    private function currentVersion(): ?string
    {
        return is_file(base_path('VERSION')) ? trim((string) file_get_contents(base_path('VERSION'))) : null;
    }

    private function writeLog(DeploymentRun $run, array $output): void
    {
        $directory = storage_path('app/deployment/logs');
        if (! is_dir($directory)) {
            @mkdir($directory, 0770, true);
        }
        @file_put_contents($directory.'/run-'.$run->id.'.log', implode("\n", $output)."\n", LOCK_EX);
    }

    private function writeEmergencyLog(string $action, array $output): void
    {
        $directory = storage_path('app/deployment/logs');
        if (! is_dir($directory)) {
            @mkdir($directory, 0770, true);
        }
        @file_put_contents($directory.'/emergency-'.now()->format('Ymd-His').'-'.$action.'.log', implode("\n", $output)."\n", LOCK_EX);
    }
}
