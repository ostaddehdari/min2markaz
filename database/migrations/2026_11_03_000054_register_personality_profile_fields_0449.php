<?php

use App\Models\ProfileField;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Non-destructive: register the two profile fields required by the legacy
 * personality page and the editable Studio templates. The hyphenated key is
 * intentionally kept for compatibility with existing definitions. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('profile_fields')) {
            return;
        }

        ProfileField::firstOrCreate(
            ['role' => 'client', 'key' => 'field_personality-type'],
            [
                'label' => 'تیپ شخصیتی (اول و دوم)',
                'field_type' => 'select',
                'options' => array_map(fn ($value) => ['label' => (string) $value, 'value' => (string) $value],
                    ['12', '21', '24', '42', '43', '34', '13', '31']),
                'is_required' => false,
                'is_active' => true,
                'sort_order' => (int) ProfileField::where('role', 'client')->max('sort_order') + 10,
            ]
        );

        ProfileField::firstOrCreate(
            ['role' => 'client', 'key' => 'field_type_darsad'],
            [
                'label' => 'درصد تیپ اول',
                'field_type' => 'number',
                'is_required' => false,
                'is_active' => true,
                'sort_order' => (int) ProfileField::where('role', 'client')->max('sort_order') + 10,
            ]
        );
    }

    // Never remove profile definitions or user values on rollback.
    public function down(): void {}
};
