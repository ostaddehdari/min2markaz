<?php
use App\Models\Centre;
use App\Models\User;
use App\Services\GravityAssessmentImportService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        foreach (Centre::where('is_active', true)->get() as $centre) {
            $actorId = DB::table('user_role_centres as urc')->join('roles as role', 'role.id', '=', 'urc.role_id')
                ->where('urc.centre_id', $centre->id)->whereIn('role.slug', ['manager', 'super_admin'])->value('urc.user_id');
            $actor = $actorId ? User::find($actorId) : null;
            if ($actor) app(GravityAssessmentImportService::class)->import($centre, $actor);
        }
    }
    public function down(): void {
        // Imported definitions may have been edited, sold or used. Keep their history on rollback.
    }
};
