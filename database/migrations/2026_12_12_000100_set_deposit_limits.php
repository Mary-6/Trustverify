<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['payments.min_deposit' => '1000', 'payments.max_deposit' => '5000000'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], [
                'value' => $value, 'type' => 'integer', 'group' => 'payments', 'is_encrypted' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', ['payments.min_deposit', 'payments.max_deposit'])->delete();
    }
};
