<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'features.smm_enabled'], [
            'value' => '1', 'type' => 'boolean', 'group' => 'features', 'is_encrypted' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'features.smm_enabled')->update(['value' => '0', 'updated_at' => now()]);
    }
};
