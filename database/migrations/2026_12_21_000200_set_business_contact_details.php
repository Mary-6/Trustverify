<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const DETAILS = [
        'general.contact_address' => 'Bamenda, North-West Region, Cameroon',
        'general.contact_whatsapp' => '+237 682 557 588',
    ];

    public function up(): void
    {
        foreach (self::DETAILS as $key => $value) {
            $current = DB::table('settings')->where('key', $key)->value('value');
            if (trim((string) $current) !== '') {
                continue;
            }

            DB::table('settings')->updateOrInsert(['key' => $key], [
                'value' => $value, 'type' => 'string', 'group' => 'general', 'is_encrypted' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach (self::DETAILS as $key => $value) {
            DB::table('settings')->where('key', $key)->where('value', $value)->delete();
        }
    }
};
