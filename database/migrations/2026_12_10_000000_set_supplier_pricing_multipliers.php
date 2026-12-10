<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const UP = [
        'pricing.herosms_markup_percent' => '2300',
        'pricing.textverified_markup_percent' => '250',
        'pricing.textverified_whatsapp_markup_percent' => '200',
        'pricing.jap_markup_percent' => '100',
    ];

    public function up(): void
    {
        $this->apply(self::UP);
    }

    public function down(): void
    {
        $this->apply([
            'pricing.herosms_markup_percent' => '24',
            'pricing.textverified_markup_percent' => '24',
            'pricing.jap_markup_percent' => '24',
        ]);
        DB::table('settings')->where('key', 'pricing.textverified_whatsapp_markup_percent')->delete();
    }

    private function apply(array $values): void
    {
        foreach ($values as $key => $value) {
            DB::table('settings')->updateOrInsert(
                ['key' => $key],
                [
                    'value' => $value,
                    'type' => 'string',
                    'group' => 'pricing',
                    'is_encrypted' => false,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }
    }
};
