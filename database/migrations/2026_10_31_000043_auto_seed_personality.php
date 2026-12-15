<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Version 0.43 fixtures are explicitly requested by the site owner.
 * Installs only into centres containing ALL THREE published assessments.
 * No existing non-demo profiles or real answers may be modified.
 * If prerequisites are unavailable, deployment remains functional and the
 * deploy hook retries once the assessments have been published.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('assessments') || !Schema::hasTable('centres')) {
            Log::warning('personality043: assessments/centres missing; seed postponed');
            return;
        }
        $codes = ['GF-PERSONALITY-SELF','GF-PERSONALITY-OTHERS','GF-OLFAT'];
        $centres = DB::table('assessments')->whereIn('code', $codes)
            ->select('centre_id')->groupBy('centre_id')->havingRaw('COUNT(DISTINCT code) = 3')
            ->pluck('centre_id');
        foreach ($centres as $centreId) {
            try {
                $exit = Artisan::call('ensha:seed-personality-043', ['--centre' => (int)$centreId, '--force' => true]);
                if ($exit !== 0) Log::warning('personality043: fixture import failed; will retry on deploy', ['centre_id'=>$centreId,'output'=>Artisan::output()]);
                else Log::info('personality043: fixtures imported with migration', ['centre_id'=>$centreId]);
            } catch (\Throwable $e) {
                Log::error('personality043: fixture import postponed', ['centre_id'=>$centreId,'error'=>$e->getMessage()]);
            }
        }
    }
    public function down(): void
    {
        // Deliberately don't delete any clients or assessment results on rollback.
    }
};
