<?php

namespace App\Http\Controllers;

use App\Models\DeploymentRun;
use App\Services\DeploymentHealthService;
use App\Services\DeploymentManager;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class DeploymentController extends Controller
{
    public function index(DeploymentHealthService $health): View
    {
        return view('admin.deployment.index', [
            'report' => $health->report(),
            'runs' => DeploymentRun::with('user')->latest('id')->limit(25)->get(),
            'phpCli' => (string) config('deployment.php_cli'),
        ]);
    }

    public function health(Request $request, DeploymentManager $manager): RedirectResponse
    {
        return $this->perform($request, 'health', fn () => $manager->healthCheck($request->user()), false);
    }

    public function backup(Request $request, DeploymentManager $manager): RedirectResponse
    {
        return $this->perform($request, 'backup', fn () => $manager->backup($request->user()));
    }

    public function migrate(Request $request, DeploymentManager $manager): RedirectResponse
    {
        return $this->perform($request, 'migrate', fn () => $manager->migrate($request->user()));
    }

    public function cache(Request $request, DeploymentManager $manager): RedirectResponse
    {
        return $this->perform($request, 'cache', fn () => $manager->rebuildCache($request->user()));
    }

    public function apply(Request $request, DeploymentManager $manager): RedirectResponse
    {
        return $this->perform($request, 'apply', fn () => $manager->apply($request->user()));
    }

    public function rollback(Request $request, DeploymentRun $deploymentRun, DeploymentManager $manager): RedirectResponse
    {
        return $this->perform($request, 'rollback', fn () => $manager->rollback($request->user(), $deploymentRun));
    }

    private function perform(Request $request, string $action, callable $callback, bool $confirmPassword = true): RedirectResponse
    {
        if ($confirmPassword) {
            $request->validate([
                'current_password' => ['required', 'current_password'],
            ], [], ['current_password' => 'رمز فعلی']);
        }

        try {
            /** @var DeploymentRun $run */
            $run = $callback();
            Audit::record('عملیات پنل استقرار با موفقیت انجام شد', $request, 'info', [
                'deployment_action' => $action,
                'run_id' => $run->id,
            ], $run, 'deployment.'.$action.'.completed');

            return redirect()->route('admin.deployment.index')
                ->with('success', $this->successMessage($action));
        } catch (Throwable $exception) {
            report($exception);
            Audit::record('عملیات پنل استقرار ناموفق بود', $request, 'error', [
                'deployment_action' => $action,
                'error' => $exception->getMessage(),
            ], null, 'deployment.'.$action.'.failed');

            return redirect()->route('admin.deployment.index')
                ->withErrors(['deployment' => $exception->getMessage()]);
        }
    }

    private function successMessage(string $action): string
    {
        return match ($action) {
            'health' => 'بررسی سلامت سامانه انجام شد.',
            'backup' => 'بکاپ کامل با موفقیت ساخته شد.',
            'migrate' => 'Migrationهای باقی‌مانده با موفقیت اجرا شدند.',
            'cache' => 'Cache برنامه پاک‌سازی و بازسازی شد.',
            'apply' => 'نسخهٔ جدید با موفقیت روی سایت اعمال شد.',
            'rollback' => 'بازگشت به بکاپ انتخاب‌شده با موفقیت انجام شد.',
            default => 'عملیات با موفقیت انجام شد.',
        };
    }
}
