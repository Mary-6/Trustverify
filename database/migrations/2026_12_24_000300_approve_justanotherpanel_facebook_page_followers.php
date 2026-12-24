<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds JustAnotherPanel Facebook Page Followers (service 7474) to the approved list.
 * `php artisan suppliers:sync-smm` then puts it on sale.
 */
return new class extends Migration
{
    private const KEY = 'smm.justanotherpanel.approved_service_ids';

    private const IDS = ['7474'];

    public function up(): void
    {
        $row = DB::table('settings')->where('key', self::KEY)->first();
        $current = $row ? (array) json_decode((string) $row->value, true) : [];
        $approved = array_values(array_unique(array_merge(array_map('strval', $current), self::IDS)));

        DB::table('settings')->updateOrInsert(['key' => self::KEY], [
            'value' => json_encode($approved), 'type' => 'json', 'group' => 'supplier', 'is_encrypted' => false,
            'created_at' => $row->created_at ?? now(), 'updated_at' => now(),
        ]);

        $rejected = DB::table('settings')->where('key', 'smm.justanotherpanel.rejected_service_ids')->first();
        if ($rejected) {
            $ids = array_values(array_diff(array_map('strval', (array) json_decode((string) $rejected->value, true)), self::IDS));
            DB::table('settings')->where('key', $rejected->key)->update(['value' => json_encode($ids), 'updated_at' => now()]);
        }

        DB::table('products')
            ->where('supplier_adapter', 'justanotherpanel')
            ->whereIn('supplier_product_id', self::IDS)
            ->get(['id', 'meta', 'status', 'is_active'])
            ->each(function (object $product) {
                $meta = (array) json_decode((string) $product->meta, true);
                unset($meta['admin_disabled'], $meta['price_locked']);
                $onSale = (bool) $product->is_active && $product->status === 'active';
                DB::table('products')->where('id', $product->id)->update([
                    'meta' => json_encode($meta), 'status' => $onSale ? 'active' : 'archived', 'is_active' => $onSale, 'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
    }
};
