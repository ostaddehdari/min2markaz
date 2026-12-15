<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema, Log};

/** Correct only tagged demo responses in an existing installation, without modifying real users. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('assessment_assignments') || !Schema::hasTable('assessments') || !Schema::hasTable('centres')) return;
        $centres=DB::table('assessments')->whereIn('code',['GF-PERSONALITY-SELF','GF-PERSONALITY-OTHERS'])
            ->distinct()->pluck('centre_id');
        foreach ($centres as $centreId) {
            try {
                $result=app(\App\Services\PersonalityDemoAnswerRepairService::class)->repairCentre((int)$centreId);
                Log::info('Personality 0.44.11 demo audit/repair', ['centre_id'=>$centreId,'stats'=>$result]);
            } catch (\Throwable $e) {
                // A diagnostic issue must not fail a production deployment or touch non-demo data.
                Log::warning('Personality 0.44.11 demo repair skipped',
                    ['centre_id'=>$centreId,'error'=>class_basename($e)]);
            }
        }
    }
    public function down(): void { /* Previously stored answers and backups remain intact. */ }
};
