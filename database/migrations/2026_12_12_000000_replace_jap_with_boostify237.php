<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MOVED_KEYS = ['jap.approved_service_ids', 'jap.rejected_service_ids', 'jap.whitelist_only', 'jap.catalogue_per_group'];

    public function up(): void
    {
        foreach (self::MOVED_KEYS as $key) {
            $row = DB::table('settings')->where('key', $key)->first();
            if ($row) {
                DB::table('settings')->updateOrInsert(['key' => 'legacy.'.$key], [
                    'value' => $row->value, 'type' => $row->type, 'group' => 'supplier', 'is_encrypted' => $row->is_encrypted,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('settings')->where('key', $key)->delete();
            }
        }

        $this->put('jap.catalogue_per_group', '1000', 'integer');
        $this->put('smm.panel', 'boostify237', 'string');
        DB::table('settings')->updateOrInsert(['key' => 'pricing.jap_markup_percent'], [
            'value' => '50', 'type' => 'string', 'group' => 'pricing', 'is_encrypted' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('products')
            ->where(fn ($query) => $query->where('supplier_adapter', 'justanotherpanel')->orWhere('supplier', 'justanotherpanel'))
            ->update(['is_active' => false, 'status' => 'archived', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_merge(self::MOVED_KEYS, ['smm.panel']))->delete();

        foreach (self::MOVED_KEYS as $key) {
            $row = DB::table('settings')->where('key', 'legacy.'.$key)->first();
            if ($row) {
                DB::table('settings')->insert([
                    'key' => $key, 'value' => $row->value, 'type' => $row->type, 'group' => 'supplier', 'is_encrypted' => $row->is_encrypted,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('settings')->where('key', 'legacy.'.$key)->delete();
            }
        }
    }

    private function put(string $key, string $value, string $type): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], [
            'value' => $value, 'type' => $type, 'group' => 'supplier', 'is_encrypted' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
};
