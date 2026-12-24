<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * JustAnotherPanel starts with a short YouTube list (views, likes, subscribers, comments, shares, watch time).
 * The services are imported by `php artisan suppliers:sync-smm` once JUSTANOTHERPANEL_API_KEY is set.
 */
return new class extends Migration
{
    private const KEY = 'smm.justanotherpanel.approved_service_ids';

    public function up(): void
    {
        if (DB::table('settings')->where('key', self::KEY)->exists()) {
            return;
        }

        DB::table('settings')->insert([
            'key' => self::KEY,
            'value' => json_encode(['6682', '10484', '8236', '10232', '8620', '3389']),
            'type' => 'json', 'group' => 'supplier', 'is_encrypted' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', self::KEY)->delete();
    }
};
