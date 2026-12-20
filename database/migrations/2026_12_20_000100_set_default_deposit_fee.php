<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'payments.fees'], [
            'value' => json_encode([
                'mtn_momo' => ['type' => 'percent', 'value' => 5],
                'orange_money' => ['type' => 'percent', 'value' => 5],
            ]),
            'type' => 'json', 'group' => 'payments', 'is_encrypted' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'payments.fees')->delete();
    }
};
