<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Suppliers\HeroSmsCatalogImporter;
use App\Services\Suppliers\HeroSmsSupplierAdapter;
use App\Support\VerificationCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class HeroSmsCatalogImporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_creates_one_product_per_service_and_country(): void
    {
        $this->configureHeroSms();
        $this->fakeHeroSmsCatalog();
        $legacy = $this->allCountryProduct();

        $result = app(HeroSmsCatalogImporter::class)->sync([
            'markup' => 24,
            'usd_xaf_rate' => 600,
            'status' => 'active',
        ]);

        $this->assertSame(6, $result['catalog_count']);
        $this->assertSame(6, $result['imported']);
        $this->assertSame(1, $result['removed_all_country_products']);
        $this->assertNull(Product::find($legacy->id));
        $this->assertSame(0, Product::where('name', 'like', '%All Countries%')->count());

        $indonesia = Product::where('supplier_product_id', 'wa:6')->firstOrFail();
        $kenya = Product::where('supplier_product_id', 'wa:8')->firstOrFail();

        $this->assertSame('WhatsApp SMS Verification – Indonesia', $indonesia->name);
        $this->assertSame('ID', $indonesia->meta['country']);
        $this->assertSame('6', $indonesia->meta['herosms']['country_id']);
        $this->assertSame(600.0, (float) $indonesia->supplier_cost);
        $this->assertSame(744.0, (float) $indonesia->price);
        $this->assertSame(1200.0, (float) $kenya->supplier_cost);
        $this->assertSame(1488.0, (float) $kenya->price);

        $catalog = VerificationCatalogue::catalog();
        $whatsappApp = collect($catalog['apps'])->firstWhere('slug', 'whatsapp');
        $codes = array_map(fn ($country) => $country['code'], $whatsappApp['countries']);
        $this->assertEqualsCanonicalizing(['ID', 'KE'], $codes);
        $id = collect($whatsappApp['countries'])->firstWhere('code', 'ID');
        $this->assertSame('Indonesia', $id['name']);
        $this->assertSame('+62', $id['dial_code']);
        $this->assertCount(1, $id['options']);
        $this->assertSame($indonesia->id, $id['options'][0]['id']);
        $this->assertSame(744.0, $id['options'][0]['price']);

        $this->assertTrue(VerificationCatalogue::selectionMatches($indonesia, 'whatsapp', 'ID'));
        $this->assertFalse(VerificationCatalogue::selectionMatches($indonesia, 'whatsapp', 'KE'));
    }

    public function test_sync_keeps_locked_prices_and_hides_countries_no_longer_offered(): void
    {
        $this->configureHeroSms();
        $this->fakeHeroSmsCatalog();
        $importer = app(HeroSmsCatalogImporter::class);
        $importer->sync(['markup' => 24, 'usd_xaf_rate' => 600]);

        $indonesia = Product::where('supplier_product_id', 'wa:6')->firstOrFail();
        $indonesia->forceFill(['price' => 999, 'meta' => array_merge($indonesia->meta, ['price_locked' => true])])->save();
        $gone = Product::create([
            'name' => 'WhatsApp SMS Verification – Old',
            'type' => 'virtual_number',
            'price' => 100,
            'supplier' => 'herosms',
            'supplier_adapter' => 'herosms',
            'supplier_product_id' => 'wa:999',
            'meta' => ['app' => 'whatsapp', 'country' => 'H999', 'herosms' => ['service' => 'wa', 'country_id' => '999']],
            'status' => 'active',
            'is_active' => true,
        ]);

        $importer->sync(['markup' => 24, 'usd_xaf_rate' => 600]);

        $this->assertSame(999.0, (float) $indonesia->fresh()->price);
        $this->assertFalse($gone->fresh()->is_active);
        $this->assertTrue($gone->fresh()->meta['unavailable']);
    }

    public function test_herosms_country_product_orders_with_mapped_country(): void
    {
        $this->configureHeroSms();
        $product = Product::create([
            'name' => 'WhatsApp SMS Verification – Indonesia',
            'type' => 'virtual_number',
            'price' => 744,
            'currency' => 'XAF',
            'supplier' => 'herosms',
            'supplier_adapter' => 'herosms',
            'supplier_product_id' => 'wa:6',
            'meta' => ['app' => 'whatsapp', 'country' => 'ID', 'herosms' => ['service' => 'wa', 'country_id' => '6']],
            'status' => 'active',
            'is_active' => true,
        ]);
        $order = $this->orderFor($product, ['verification' => ['app' => 'whatsapp', 'country' => 'ID']]);

        Http::fake(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/activations')
            ? Http::response(['data' => [['id' => 'act_country', 'phone' => '+628100000000', 'status' => 'WAIT']]])
            : Http::response([], 404));

        $result = app(HeroSmsSupplierAdapter::class)->placeOrder($order);

        $this->assertSame('success', $result->status);
        Http::assertSent(fn ($request) => ($request->data()['service'] ?? null) === 'wa'
            && ($request->data()['country'] ?? null) === '6');
    }

    public function test_herosms_all_country_order_uses_selected_country(): void
    {
        $this->configureHeroSms();
        $product = $this->allCountryProduct();
        $order = $this->orderFor($product, ['verification' => ['app' => 'whatsapp', 'country' => '6']]);

        Http::fake(function ($request) {
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/activations')) {
                return Http::response(['data' => [[
                    'id' => 'act_hero',
                    'phone' => '+628123456789',
                    'status' => 'WAIT',
                    'expiredAt' => '2026-01-01T00:00:00Z',
                    'activationCost' => 1.2,
                ]]]);
            }

            return Http::response([], 404);
        });

        $result = app(HeroSmsSupplierAdapter::class)->placeOrder($order);

        $this->assertSame('success', $result->status);
        $this->assertSame('act_hero', $result->reference);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/activations')
            && ($request->data()['service'] ?? null) === 'wa'
            && ($request->data()['country'] ?? null) === '6');
    }

    public function test_herosms_all_country_order_rejects_unmapped_country_before_http(): void
    {
        $this->configureHeroSms();
        $product = $this->allCountryProduct();
        $order = $this->orderFor($product, ['verification' => ['app' => 'whatsapp', 'country' => '8']]);

        Http::fake();

        $result = app(HeroSmsSupplierAdapter::class)->placeOrder($order);

        $this->assertSame('failed', $result->status);
        $this->assertTrue($result->safeToRefund);
        Http::assertNothingSent();
    }

    public function test_herosms_account_balance_parses_handler_response(): void
    {
        $this->configureHeroSms();

        Http::fake(fn ($request) => str_contains($request->url(), 'handler_api.php')
            ? Http::response('ACCESS_BALANCE:12.34')
            : Http::response([], 404));

        $balance = app(HeroSmsSupplierAdapter::class)->accountBalance();

        $this->assertSame(12.34, $balance['balance']);
        $this->assertSame('USD', $balance['currency']);
    }

    private function configureHeroSms(): void
    {
        config()->set('herosms.enabled', true);
        config()->set('herosms.base_url', 'https://herosms.test/api/v1');
        config()->set('herosms.handler_url', 'https://herosms.test/stubs/handler_api.php');
        config()->set('herosms.api_key', 'hero-key');
    }

    private function fakeHeroSmsCatalog(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, 'handler_api.php')) {
                $query = $request->data();
                if (! is_array($query) || $query === []) {
                    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                }
                $action = $query['action'] ?? '';

                if ($action === 'getServicesList') {
                    return Http::response(['data' => [
                        ['id' => 1, 'code' => 'wa', 'name' => 'Whatsapp'],
                        ['id' => 2, 'code' => 'fb', 'name' => 'Facebook'],
                        ['id' => 3, 'code' => 'lf', 'name' => 'TikTok / Douyin'],
                        ['id' => 4, 'code' => 'ig', 'name' => 'Instagram + Threads'],
                        ['id' => 5, 'code' => 'fu', 'name' => 'Snapchat'],
                    ]]);
                }

                if ($action === 'getCountries') {
                    return Http::response([
                        6 => ['id' => 6, 'eng' => 'Indonesia', 'visible' => 1],
                        8 => ['id' => 8, 'eng' => 'Kenya', 'visible' => 1],
                    ]);
                }

                return Http::response(['status' => 'ERROR'], 400);
            }

            if (str_ends_with($url, '/activations/offers/sms')) {
                return Http::response(['data' => [
                    'wa' => [
                        '6' => ['counts' => ['total' => 10], 'prices' => ['default' => 1.0, 'retail' => 1.2, 'min' => 1.0], 'map' => [], 'operators' => []],
                        '8' => ['counts' => ['total' => 4], 'prices' => ['default' => 2.0, 'retail' => 2.4, 'min' => 2.0], 'map' => [], 'operators' => []],
                    ],
                    'fb' => [
                        '6' => ['counts' => ['total' => 7], 'prices' => ['default' => 0.8, 'retail' => 1.0, 'min' => 0.8], 'map' => [], 'operators' => []],
                    ],
                    'lf' => [
                        '8' => ['counts' => ['total' => 3], 'prices' => ['default' => 1.5, 'retail' => 1.8, 'min' => 1.5], 'map' => [], 'operators' => []],
                    ],
                    'ig' => [
                        '6' => ['counts' => ['total' => 9], 'prices' => ['default' => 1.1, 'retail' => 1.3, 'min' => 1.1], 'map' => [], 'operators' => []],
                    ],
                    'fu' => [
                        '8' => ['counts' => ['total' => 2], 'prices' => ['default' => 0.9, 'retail' => 1.1, 'min' => 0.9], 'map' => [], 'operators' => []],
                    ],
                ]]);
            }

            return Http::response([], 404);
        });
    }

    private function allCountryProduct(): Product
    {
        return Product::create([
            'name' => 'WhatsApp SMS Verification (All Countries)',
            'type' => 'virtual_number',
            'price' => 600,
            'currency' => 'XAF',
            'supplier' => 'herosms',
            'supplier_adapter' => 'herosms',
            'supplier_product_id' => 'wa',
            'meta' => [
                'app' => 'whatsapp',
                'service' => 'Whatsapp',
                'country_scope' => 'all',
                'countries' => ['6' => 'Indonesia'],
                'herosms' => ['service' => 'wa', 'service_name' => 'Whatsapp'],
            ],
            'status' => 'active',
            'is_active' => true,
        ]);
    }

    private function orderFor(Product $product, array $payload = []): Order
    {
        $user = User::factory()->create();

        return Order::create([
            'order_number' => 'TVS-TEST-'.Str::random(8),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'type' => 'virtual_number',
            'product_name' => $product->name,
            'quantity' => 1,
            'unit_price' => $product->price,
            'total_price' => $product->price,
            'currency' => 'XAF',
            'status' => Order::STATUS_PENDING,
            'idempotency_key' => 'order-'.Str::random(12),
            'payload' => $payload,
            'paid_at' => now(),
        ]);
    }
}
