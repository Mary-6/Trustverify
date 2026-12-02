<?php

namespace App\Services\Suppliers;

use App\Models\Category;
use App\Models\Product;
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
        $codeToApp = [];

        foreach ($targets as $slug => $target) {
            foreach ($target['codes'] as $code) {
                $codeToApp[$code] = $slug;
            }
        }

        $grouped = [];
        foreach ($offers as $offer) {
            $service = (string) ($offer['service'] ?? '');
            if (! isset($codeToApp[$service])) {
                continue;
            }

            $country = (string) ($offer['country'] ?? '');
            $price = (float) ($offer['price'] ?? 0);
            $counts = (int) ($offer['counts']['total'] ?? 0);

            if ($country === '' || $price <= 0 || $counts <= 0) {
                continue;
            }

            $grouped[$service][] = [
                'country' => $country,
                'price' => $price,
                'counts' => $counts,
            ];
        }

        if ($grouped === []) {
            return $this->result(count($offers), 0, 0, 'No target HeroSMS services are available.', $dryRun);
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

        $imported = 0;
        $matched = 0;
        $importedCodes = [];

        foreach ($targets as $slug => $target) {
            $serviceCode = null;
            $rows = null;

            foreach ($target['codes'] as $candidate) {
                if (! empty($grouped[$candidate])) {
                    $serviceCode = $candidate;
                    $rows = $grouped[$candidate];
                    break;
                }
            }

            if (! $serviceCode || ! $rows) {
                continue;
            }

            $countryMap = [];
            $countryPrices = [];
            $maxPrice = 0.0;

            foreach ($rows as $row) {
                $countryId = (string) $row['country'];
                $info = $countries[(int) $countryId] ?? $countries[$countryId] ?? null;
                $countryMap[$countryId] = (string) ($info['name'] ?? ('Country '.$countryId));
                $usdPrice = (float) $row['price'];
                $maxPrice = max($maxPrice, $usdPrice);
                $countryPrices[$countryId] = [
                    'cost_usd' => $usdPrice,
                    'cost_xaf' => $this->roundXaf($this->convertRate($usdPrice, 1, $usdXafRate)),
                    'price_xaf' => $this->roundXaf($this->convertRate($usdPrice, 1 + ($markup / 100), $usdXafRate)),
                ];
            }

            if ($countryMap === [] || $maxPrice <= 0) {
                continue;
            }

            uasort($countryMap, fn ($a, $b) => strnatcasecmp((string) $a, (string) $b));

            $supplierCost = $this->convertRate($maxPrice, 1, $usdXafRate);
            $price = $this->convertRate($maxPrice, 1 + ($markup / 100), $usdXafRate);
            if (bccomp($price, '0', 2) <= 0) {
                continue;
            }

            $countryCount = count($countryMap);
            $serviceName = (string) ($services[$serviceCode] ?? $target['service_name']);
            $name = $target['label'].' SMS Verification (All Countries)';
            $summary = 'SMS verification for '.$target['label'].' across '.$countryCount.' countries.';
            $description = 'Receive an SMS verification number for '.$target['label'].'. Choose any supported country, use the issued number on the app or service, then request the code there.';
            $terms = 'Use the issued number quickly on the selected app or service and request the SMS/code there. One number is issued per order.';
            $slugValue = Str::slug($slug.'-herosms-all-countries-sms-verification');

            if ($dryRun) {
                $imported++;
                $matched += $countryCount;
                $importedCodes[] = $serviceCode;

                continue;
            }

            $existing = Product::where('supplier_adapter', 'herosms')
                ->where('supplier_product_id', $serviceCode)
                ->where('type', 'virtual_number')
                ->first();
            $adminDisabled = (bool) ($existing?->meta['admin_disabled'] ?? false);

            Product::updateOrCreate(
                [
                    'supplier_adapter' => 'herosms',
                    'supplier_product_id' => $serviceCode,
                    'type' => 'virtual_number',
                ],
                [
                    'category_id' => $category?->id,
                    'name' => $name,
                    'slug' => $existing?->slug ?: $slugValue,
                    'type' => 'virtual_number',
                    'summary' => $summary,
                    'description' => $description,
                    'terms' => $terms,
                    'price' => $adminDisabled ? ($existing?->price ?? $price) : $price,
                    'currency' => 'XAF',
                    'supplier_cost' => $supplierCost,
                    'supplier' => 'herosms',
                    'supplier_product_id' => $serviceCode,
                    'supplier_adapter' => 'herosms',
                    'meta' => [
                        'app' => $slug,
                        'service' => $serviceName,
                        'country_scope' => 'all',
                        'countries' => $countryMap,
                        'country_prices' => $countryPrices,
                        'country_count' => $countryCount,
                        'pricing_unit' => 'per_unit',
                        'herosms' => [
                            'service' => $serviceCode,
                            'service_name' => $serviceName,
                            'max_price_usd' => $maxPrice,
                            'country_count' => $countryCount,
                        ],
                        'usd_xaf_rate' => $usdXafRate,
                        'markup_percent' => $markup,
                        'supplier_price_usd' => $maxPrice,
                        'admin_disabled' => $adminDisabled,
                    ],
                    'status' => $adminDisabled ? 'inactive' : $status,
                    'is_active' => ! $adminDisabled,
                    'min_order' => 1,
                    'max_order' => 1,
                    'stock_quantity' => null,
                ]
            );

            $imported++;
            $matched += $countryCount;
            $importedCodes[] = $serviceCode;
        }

        if (! $dryRun && $importedCodes !== []) {
            Product::where('supplier_adapter', 'herosms')
                ->where('type', 'virtual_number')
                ->whereNotNull('supplier_product_id')
                ->whereNotIn('supplier_product_id', $importedCodes)
                ->update(['status' => 'archived', 'is_active' => false]);
        }

        return $this->result(count($offers), $imported, $matched, null, $dryRun);
    }

    private function targets(): array
    {
        return [
            'whatsapp' => ['label' => 'WhatsApp', 'service_name' => 'Whatsapp', 'codes' => ['wa']],
            'facebook' => ['label' => 'Facebook', 'service_name' => 'Facebook', 'codes' => ['fb']],
            'tiktok' => ['label' => 'TikTok', 'service_name' => 'TikTok / Douyin', 'codes' => ['lf']],
            'instagram' => ['label' => 'Instagram', 'service_name' => 'Instagram + Threads', 'codes' => ['ig']],
            'snapchat' => ['label' => 'Snapchat', 'service_name' => 'Snapchat', 'codes' => ['fu']],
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
