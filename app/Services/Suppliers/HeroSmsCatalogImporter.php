<?php

namespace App\Services\Suppliers;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Support\CountryDialCodes;
use Illuminate\Support\Str;

class HeroSmsCatalogImporter
{
    public function sync(array $options = []): array
    {
        $markup = (float) ($options['markup'] ?? 10);
        $usdXafRate = (float) ($options['usd_xaf_rate'] ?? 597.85);
        $statusOption = $options['status'] ?? 'active';
        $status = in_array($statusOption, ['active', 'draft', 'inactive', 'archived'], true) ? $statusOption : 'draft';
        $dryRun = (bool) ($options['dry_run'] ?? false);

        $adapter = app(HeroSmsSupplierAdapter::class);
        if (! $adapter->isConfigured()) {
            return $this->result(0, 0, 0, 'HeroSMS is not configured.', $dryRun);
        }

        $offers = $adapter->catalog();
        if ($offers === []) {
            return $this->result(0, 0, 0, 'HeroSMS catalogue is unavailable.', $dryRun);
        }

        $services = $adapter->serviceCatalog();
        $countries = $adapter->countryCatalog();
        $targets = $this->targets();

        $grouped = [];
        foreach ($offers as $offer) {
            $service = (string) ($offer['service'] ?? '');
            $country = (string) ($offer['country'] ?? '');
            $price = (float) ($offer['price'] ?? 0);
            $counts = (int) ($offer['counts']['total'] ?? 0);

            if ($service === '' || $country === '' || $price <= 0 || $counts <= 0) {
                continue;
            }

            $grouped[$service][$country] = ['price' => $price, 'counts' => $counts];
        }

        $category = null;
        if (! $dryRun) {
            $category = Category::updateOrCreate(
                ['slug' => 'virtual-numbers-sms'],
                [
                    'name' => 'Virtual Numbers & SMS Verification',
                    'summary' => 'Receive SMS verification codes for supported apps and services.',
                    'description' => 'Temporary virtual numbers for SMS and OTP verification.',
                    'icon' => 'shield-check',
                    'sort_order' => 30,
                    'is_active' => true,
                    'meta' => ['verification' => true],
                ]
            );
        }

        $existing = Product::where('supplier_adapter', 'herosms')
            ->where('type', 'virtual_number')
            ->get()
            ->keyBy('supplier_product_id');

        $imported = 0;
        $matched = 0;
        $seen = [];
        $now = now()->toIso8601String();

        foreach ($targets as $slug => $target) {
            $serviceCode = collect($target['codes'])->first(fn ($code) => ! empty($grouped[$code]));
            if (! $serviceCode) {
                continue;
            }

            $serviceName = (string) ($services[$serviceCode] ?? $target['service_name']);
            $usedCodes = [];

            foreach ($grouped[$serviceCode] as $countryId => $offer) {
                $countryId = (string) $countryId;
                $info = $countries[$countryId] ?? null;
                if ($info !== null && ! ($info['visible'] ?? true)) {
                    continue;
                }

                $countryName = (string) ($info['name'] ?? '');
                if ($countryName === '') {
                    continue;
                }

                $dial = CountryDialCodes::forName($countryName);
                $iso = $dial['iso'] ?? null;
                $code = $iso && ! isset($usedCodes[$iso]) && strtolower($countryName) !== 'world' ? $iso : 'H'.$countryId;
                $usedCodes[$code] = true;

                $supplierProductId = $serviceCode.':'.$countryId;
                $seen[] = $supplierProductId;
                $matched++;

                if ($dryRun) {
                    $imported++;

                    continue;
                }

                $product = $existing->get($supplierProductId);
                $meta = $product?->meta ?? [];
                $adminDisabled = (bool) ($meta['admin_disabled'] ?? false);
                $priceLocked = (bool) ($meta['price_locked'] ?? false);

                $usd = (float) $offer['price'];
                $supplierCost = $this->roundXaf($this->convertRate($usd, 1, $usdXafRate));
                $price = $this->roundXaf($this->convertRate($usd, 1 + ($markup / 100), $usdXafRate));

                $attributes = [
                    'category_id' => $category?->id,
                    'name' => $target['label'].' SMS Verification – '.$countryName,
                    'slug' => $product?->slug ?: Str::slug($slug.'-sms-verification-'.$countryName.'-hs'.$countryId),
                    'type' => 'virtual_number',
                    'summary' => 'Receive a '.$target['label'].' verification SMS on a '.$countryName.' number.',
                    'description' => 'Get a '.$countryName.' virtual number for '.$target['label'].', use it on the app, then receive the verification SMS in your account.',
                    'terms' => 'Use the issued number quickly on '.$target['label'].' and request the SMS there. One number is issued per order.',
                    'price' => $priceLocked && $product ? $product->price : $price,
                    'currency' => 'XAF',
                    'supplier_cost' => $supplierCost,
                    'supplier' => 'herosms',
                    'supplier_product_id' => $supplierProductId,
                    'supplier_adapter' => 'herosms',
                    'meta' => array_merge(
                        array_diff_key($meta, array_flip(['countries', 'country_prices', 'country_scope', 'country_count'])),
                        [
                            'app' => $slug,
                            'service' => $serviceName,
                            'country' => $code,
                            'country_id' => $countryId,
                            'country_name' => $countryName,
                            'pricing_unit' => 'per_unit',
                            'herosms' => [
                                'service' => $serviceCode,
                                'service_name' => $serviceName,
                                'country_id' => $countryId,
                            ],
                            'stock' => (int) $offer['counts'],
                            'usd_xaf_rate' => $usdXafRate,
                            'markup_percent' => $markup,
                            'supplier_price_usd' => $usd,
                            'admin_disabled' => $adminDisabled,
                            'price_locked' => $priceLocked,
                            'unavailable' => false,
                            'synced_at' => $now,
                        ]
                    ),
                    'status' => $adminDisabled ? 'inactive' : $status,
                    'is_active' => ! $adminDisabled && $status === 'active',
                    'min_order' => 1,
                    'max_order' => 1,
                    'stock_quantity' => null,
                ];

                if ($product) {
                    $product->forceFill($attributes)->save();
                } else {
                    Product::create($attributes);
                }

                $imported++;
            }
        }

        $unavailable = 0;
        $removed = 0;

        if (! $dryRun && $seen !== []) {
            foreach ($existing as $supplierProductId => $product) {
                if (in_array($supplierProductId, $seen, true)) {
                    continue;
                }

                if (! str_contains((string) $supplierProductId, ':')) {
                    if (Order::where('product_id', $product->id)->exists()) {
                        $product->forceFill([
                            'status' => 'archived',
                            'is_active' => false,
                            'meta' => array_merge($product->meta ?? [], ['legacy_all_countries' => true]),
                        ])->save();
                    } else {
                        $product->delete();
                    }
                    $removed++;

                    continue;
                }

                $product->forceFill([
                    'status' => 'inactive',
                    'is_active' => false,
                    'meta' => array_merge($product->meta ?? [], ['unavailable' => true, 'synced_at' => $now]),
                ])->save();
                $unavailable++;
            }
        }

        if ($matched === 0) {
            return $this->result(count($offers), 0, 0, 'No target HeroSMS services are available.', $dryRun);
        }

        return $this->result(count($offers), $imported, $matched, null, $dryRun) + [
            'unavailable' => $unavailable,
            'removed_all_country_products' => $removed,
        ];
    }

    private function targets(): array
    {
        return [
            'whatsapp' => ['label' => 'WhatsApp', 'service_name' => 'Whatsapp', 'codes' => ['wa']],
            'facebook' => ['label' => 'Facebook', 'service_name' => 'Facebook', 'codes' => ['fb']],
            'tiktok' => ['label' => 'TikTok', 'service_name' => 'TikTok / Douyin', 'codes' => ['lf']],
            'instagram' => ['label' => 'Instagram', 'service_name' => 'Instagram + Threads', 'codes' => ['ig']],
            'snapchat' => ['label' => 'Snapchat', 'service_name' => 'Snapchat', 'codes' => ['fu']],
            'telegram' => ['label' => 'Telegram', 'service_name' => 'Telegram', 'codes' => ['tg']],
            'twitter' => ['label' => 'X / Twitter', 'service_name' => 'Twitter', 'codes' => ['tw']],
        ];
    }

    private function roundXaf(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }

    private function convertRate(float $rate, float $multiplier, float $usdXafRate): string
    {
        return bcmul(bcdiv(bcmul((string) $rate, (string) $multiplier, 8), '1', 8), (string) $usdXafRate, 8);
    }

    private function result(int $catalogCount, int $imported, int $matched, ?string $error, bool $dryRun): array
    {
        $result = [
            'catalog_count' => $catalogCount,
            'imported' => $imported,
            'matched' => $matched,
            'dry_run' => $dryRun,
        ];

        if ($error !== null) {
            $result['error'] = $error;
        }

        return $result;
    }
}
