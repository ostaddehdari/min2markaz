<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('service_categories', 'parent_id')) {
            Schema::table('service_categories', function (Blueprint $table) {
                $table->foreignId('parent_id')->nullable()->after('centre_id')->constrained('service_categories')->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('service_categories', 'sort_order')) {
            Schema::table('service_categories', fn (Blueprint $table) => $table->unsignedInteger('sort_order')->default(0));
        }
        if (! Schema::hasColumn('service_categories', 'is_general')) {
            Schema::table('service_categories', fn (Blueprint $table) => $table->boolean('is_general')->default(false));
        }
        // Only normalize invalid historic fixture mode when present; do not change valid modes.
        DB::table('service_topics')->select('id', 'allowed_modes')->orderBy('id')->chunkById(300, function ($topics) {
            foreach ($topics as $topic) {
                $modes = json_decode($topic->allowed_modes ?: '[]', true);
                if (! is_array($modes) || ! in_array('online', $modes, true)) continue;
                $fixed = array_values(array_unique(array_merge(array_filter($modes, fn ($m) => $m !== 'online'), ['phone', 'video'])));
                DB::table('service_topics')->where('id', $topic->id)->update(['allowed_modes' => json_encode($fixed), 'updated_at' => now()]);
            }
        });
        // Do not change, delete, or reassign existing service topics during migration.
        DB::table('centres')->select('id')->orderBy('id')->chunkById(200, function ($centres) {
            foreach ($centres as $centre) {
                $row = DB::table('service_categories')->where('centre_id', $centre->id)->where('name', 'عمومی')->first();
                if ($row) {
                    DB::table('service_categories')->where('id', $row->id)->update(['is_general' => true, 'parent_id' => null, 'updated_at' => now()]);
                } else {
                    DB::table('service_categories')->insert(['centre_id' => $centre->id, 'name' => 'عمومی', 'parent_id' => null, 'sort_order' => 0, 'is_general' => true, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        });
    }

    public function down(): void
    {
        // Do not drop parent_id or the general category: rollback would otherwise
        // invalidate a hierarchy created and populated by users after deployment.
    }
};
