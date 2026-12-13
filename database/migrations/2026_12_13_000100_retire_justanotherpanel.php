<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $renames = [
            'jap.approved_service_ids' => 'smm.approved_service_ids',
            'jap.rejected_service_ids' => 'smm.rejected_service_ids',
            'jap.whitelist_only' => 'smm.whitelist_only',
            'jap.catalogue_per_group' => 'smm.catalogue_per_group',
            'jap.service_limit' => 'smm.service_limit',
            'pricing.jap_markup_percent' => 'pricing.smm_markup_percent',
        ];

        foreach ($renames as $old => $new) {
            $row = DB::table('settings')->where('key', $old)->first();
            if ($row && ! DB::table('settings')->where('key', $new)->exists()) {
                DB::table('settings')->insert([
                    'key' => $new, 'value' => $row->value, 'type' => $row->type, 'group' => $row->group,
                    'is_encrypted' => $row->is_encrypted, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        DB::table('settings')->whereIn('key', array_merge(array_keys($renames), ['supplier.justanotherpanel_enabled', 'smm.panel']))->delete();

        $japProducts = DB::table('products')->where(fn ($query) => $query->where('supplier', 'justanotherpanel')->orWhere('supplier_adapter', 'justanotherpanel'));
        $referenced = DB::table('orders')->whereNotNull('product_id')->distinct()->pluck('product_id');

        (clone $japProducts)->whereNotIn('id', $referenced)->delete();
        (clone $japProducts)->update(['is_active' => false, 'status' => 'archived', 'updated_at' => now()]);
    }

    public function down(): void
    {
    }
};
