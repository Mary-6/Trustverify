<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * JustAnotherPanel sells a short list for Instagram, TikTok, Facebook, YouTube, Telegram, X, LinkedIn and WhatsApp.
 * Products for these services may survive from when JAP was retired, still flagged as admin-disabled,
 * which made the sync keep them off sale; clear those legacy flags so `php artisan suppliers:sync-smm`
 * puts the whole list on sale.
 */
return new class extends Migration
{
    private const KEY = 'smm.justanotherpanel.approved_service_ids';

    private const IDS = [
        '9351', '6562', '6326', '3273', '3020',      // Instagram
        '10090', '10026', '3365', '6474',            // TikTok
        '10045', '1323', '580', '6620',              // Facebook
        '6682', '10484', '8236', '10232', '8620', '3389', // YouTube
        '8525', '7395', '7951',                      // Telegram
        '711', '10341', '7974',                      // X (Twitter)
        '10429', '2062', '2095', '1664',             // LinkedIn
        '9278', '9291',                              // WhatsApp
    ];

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
