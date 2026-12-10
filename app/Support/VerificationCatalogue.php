<?php

namespace App\Support;

use App\Models\Country;
use App\Models\Product;
use App\Services\Suppliers\SupplierManager;

class VerificationCatalogue
{
    public static function catalog(): array
    {
        $products = Product::active()
            ->where('type', 'virtual_number')
            ->orderBy('price')
            ->orderBy('name')
            ->get();

        $apps = [];
        $manager = app(SupplierManager::class);
        $readiness = [];

        foreach ($products as $product) {
            $app = self::appFor($product);
            $countryEntries = $app ? self::countryEntries($product) : [];

            if (! $app || $countryEntries === []) {
                continue;
            }

            $readinessKey = ($product->supplier_adapter ?: $product->supplier ?: 'manual');
            if (! array_key_exists($readinessKey, $readiness)) {
                try {
                    $readiness[$readinessKey] = $manager->adapterFor($product)->supports($product);
                } catch (\Throwable) {
                    $readiness[$readinessKey] = false;
                }
            }
            $providerReady = $readiness[$readinessKey];

            $slug = $app['slug'];
            $apps[$slug]['app'] = $app;

            foreach ($countryEntries as $countryCode => $country) {
                if ($countryCode === '') {
                    continue;
                }

                $purchase = self::purchaseQuote($product, $countryCode);
                $apps[$slug]['countries'][$countryCode] ??= $country;
                $apps[$slug]['countries'][$countryCode]['options'][] = [
                    'id' => $product->id,
                    'price' => (float) $purchase['price'],
                    'currency' => $purchase['currency'] ?? $product->currency,
                    'price_decimals' => $product->priceDecimals(),
                    'available' => $product->isAvailable() && $providerReady,
                    'provider_ready' => $providerReady,
                ];
            }
        }

        $catalog = [];
        foreach ($apps as $entry) {
            $app = $entry['app'];
            $countries = $entry['countries'];
            uasort($countries, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

            foreach ($countries as &$country) {
                usort($country['options'], fn ($a, $b) => $a['price'] <=> $b['price'] ?: $a['id'] <=> $b['id']);
                $country['options'] = array_values($country['options']);
                $country['lowest_price'] = $country['options'][0]['price'] ?? null;
                $country['available_options'] = count(array_filter($country['options'], fn ($option) => $option['available']));
            }
            unset($country);

            $catalog[] = [
                'slug' => $app['slug'],
                'label' => $app['label'],
                'logo' => $app['logo'],
                'color' => $app['color'],
                'gradient' => $app['gradient'],
                'countries' => array_values($countries),
                'country_count' => count($countries),
                'option_count' => array_sum(array_map(fn ($country) => count($country['options']), $countries)),
            ];
        }

        usort($catalog, fn ($a, $b) => strcasecmp($a['label'], $b['label']));

        return ['apps' => $catalog];
    }

    public static function selectionMatches(Product $product, string $app, string $country): bool
    {
        $selectedApp = self::appFor($product);

        if ($selectedApp === null || $selectedApp['slug'] !== $app) {
            return false;
        }

        if (self::isAllCountryProduct($product)) {
            return in_array((string) $country, self::allCountryCodes($product), true);
        }

        return self::countryCode($product) === strtoupper($country);
    }

    public static function purchaseQuote(Product $product, string $country): array
    {
        $countryCode = strtoupper(trim($country));

        if (self::isAllCountryProduct($product)) {
            $prices = (array) ($product->meta['country_prices'] ?? []);
            $entry = $prices[$countryCode] ?? null;

            if (is_array($entry) && isset($entry['price_xaf'])) {
                return [
                    'price' => (string) $entry['price_xaf'],
                    'supplier_cost' => isset($entry['cost_xaf']) ? (string) $entry['cost_xaf'] : $product->supplier_cost,
                    'currency' => $product->currency,
                ];
            }
        }

        return [
            'price' => $product->price,
            'supplier_cost' => $product->supplier_cost,
            'currency' => $product->currency,
        ];
    }

    private static function appFor(Product $product): ?array
    {
        $haystack = strtolower(implode(' ', [
            $product->meta['app'] ?? '',
            $product->meta['service'] ?? '',
            $product->supplier_product_id ?? '',
            $product->name,
        ]));

        $map = [
            'whatsapp' => ['slug' => 'whatsapp', 'label' => 'WhatsApp', 'logo' => 'whatsapp', 'color' => '#25D366', 'gradient' => 'linear-gradient(135deg,#128C7E 0%,#25D366 100%)'],
            'facebook' => ['slug' => 'facebook', 'label' => 'Facebook', 'logo' => 'facebook', 'color' => '#1877F2', 'gradient' => 'linear-gradient(135deg,#1877F2 0%,#0A5BE0 100%)'],
            'tiktok' => ['slug' => 'tiktok', 'label' => 'TikTok', 'logo' => 'tiktok', 'color' => '#FE2C55', 'gradient' => 'linear-gradient(135deg,#010101 0%,#25F4EE 55%,#FE2C55 100%)'],
            'instagram' => ['slug' => 'instagram', 'label' => 'Instagram', 'logo' => 'instagram', 'color' => '#E1306C', 'gradient' => 'linear-gradient(135deg,#833AB4 0%,#E1306C 45%,#F56040 75%,#FCAF45 100%)'],
            'snapchat' => ['slug' => 'snapchat', 'label' => 'Snapchat', 'logo' => 'snapchat', 'color' => '#000000', 'gradient' => 'linear-gradient(135deg,#000000 0%,#1F2937 100%)'],
            'telegram' => ['slug' => 'telegram', 'label' => 'Telegram', 'logo' => 'telegram', 'color' => '#229ED9', 'gradient' => 'linear-gradient(135deg,#229ED9 0%,#1E96D4 100%)'],
            'twitter' => ['slug' => 'x-twitter', 'label' => 'X / Twitter', 'logo' => 'x', 'color' => '#000000', 'gradient' => 'linear-gradient(135deg,#1F2937 0%,#000000 100%)'],
        ];

        foreach ($map as $needle => $app) {
            if (str_contains($haystack, $needle)) {
                return $app;
            }
        }

        return null;
    }

    private static function countryEntries(Product $product): array
    {
        if (self::isAllCountryProduct($product)) {
            $entries = [];

            foreach ((array) ($product->meta['countries'] ?? []) as $code => $name) {
                $code = (string) $code;
                if ($code === '') {
                    continue;
                }

                $entries[$code] = self::countryFromName($code, (string) $name);
            }

            return $entries;
        }

        $code = self::countryCode($product);

        return $code === '' ? [] : [$code => self::country($code, (string) ($product->meta['country_name'] ?? ''))];
    }

    private static function countryFromName(string $code, string $name): array
    {
        $info = CountryDialCodes::forName($name) ?? (preg_match('/^[A-Z]{2}$/i', $code) === 1 ? CountryDialCodes::forIso($code) : null);

        return [
            'code' => $code,
            'name' => $name !== '' ? $name : ($info['iso'] ?? $code),
            'iso' => $info['iso'] ?? null,
            'dial_code' => $info['dial_code'] ?? null,
            'flag' => $info['flag_url'] ?? null,
            'flag_emoji' => $info['flag_emoji'] ?? null,
            'flag_url' => $info['flag_url'] ?? null,
            'options' => [],
        ];
    }

    private static function isAllCountryProduct(Product $product): bool
    {
        $meta = $product->meta ?? [];

        return ($meta['country_scope'] ?? null) === 'all' || (isset($meta['countries']) && is_array($meta['countries']));
    }

    private static function allCountryCodes(Product $product): array
    {
        $countries = (array) ($product->meta['countries'] ?? $product->meta['country_codes'] ?? []);

        if ($countries !== [] && array_is_list($countries)) {
            return array_values(array_unique(array_map('strval', $countries)));
        }

        return array_values(array_unique(array_map('strval', array_keys($countries))));
    }

    private static function countryCode(Product $product): string
    {
        $code = strtoupper(trim((string) ($product->meta['country'] ?? $product->meta['country_code'] ?? '')));

        return preg_match('/^([A-Z]{2}|H\d{1,6})$/', $code) === 1 ? $code : '';
    }

    private static array $countryRecords = [];

    private static function country(string $code, string $name = ''): array
    {
        if ($name !== '' && str_starts_with($code, 'H')) {
            return self::countryFromName($code, $name);
        }

        if (! array_key_exists($code, self::$countryRecords)) {
            self::$countryRecords[$code] = Country::where('code', $code)->first();
        }
        $country = self::$countryRecords[$code];
        $info = CountryDialCodes::forIso($code);

        return [
            'code' => $code,
            'name' => $name !== '' ? $name : ($country?->name ?? $info['iso'] ?? $code),
            'iso' => $info['iso'] ?? strtoupper($code),
            'dial_code' => $country?->dial_code ?: ($info['dial_code'] ?? null),
            'flag' => 'https://flagcdn.com/w80/'.strtolower($code).'.png',
            'flag_emoji' => $info['flag_emoji'] ?? null,
            'flag_url' => $info['flag_url'] ?? null,
            'options' => [],
        ];
    }
}
