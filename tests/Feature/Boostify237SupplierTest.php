<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Suppliers\Boostify237SupplierAdapter;
use App\Services\Suppliers\JustAnotherPanelCatalogImporter;
use App\Services\Suppliers\SupplierManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class Boostify237SupplierTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('boostify237.base_url', 'https://boostify.test');
        config()->set('boostify237.endpoint', '/api/v2');
        config()->set('boostify237.api_key', 'b237-key');
        config()->set('boostify237.xaf_per_rate_unit', 1);
    }

    public function test_sync_imports_boostify_services_in_xaf_and_archives_jap_products(): void
    {
        $jap = Product::create([
            'name' => 'Old JAP Service', 'type' => 'smm_service', 'price' => 100, 'currency' => 'XAF',
            'supplier' => 'justanotherpanel', 'supplier_adapter' => 'justanotherpanel', 'supplier_product_id' => '2805',
            'status' => 'archived', 'is_active' => false,
        ]);

        Http::fake(['boostify.test/*' => Http::response([
            ['service' => 2805, 'name' => 'Facebook Page Followers [HQ]', 'category' => 'Facebook Followers', 'rate' => '800', 'min' => 100, 'max' => 100000, 'refill' => 0, 'type' => 'Default', 'currency' => 'XAF'],
            ['service' => 2900, 'name' => 'Instagram Likes', 'category' => 'Instagram Likes', 'rate' => '43.68', 'min' => 10, 'max' => 50000, 'refill' => 0, 'type' => 'Default', 'currency' => 'XAF'],
        ])]);

        $result = app(JustAnotherPanelCatalogImporter::class)->syncCurated([
            'brands' => ['instagram', 'facebook'], 'types' => 'Default', 'markup' => 100, 'status' => 'active', 'per_group' => 1000,
        ]);

        $this->assertSame(2, $result['selected']);
        $product = Product::where('supplier_adapter', 'boostify237')->where('supplier_product_id', '2805')->firstOrFail();
        $this->assertSame('boostify237', $product->supplier);
        $this->assertTrue($product->is_active);
        $this->assertSame('800.00', (string) $product->supplier_cost);
        $this->assertSame('1600.00', (string) $product->price);
        $this->assertFalse($jap->fresh()->is_active);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://boostify.test/api/v2') && $request->data()['key'] === 'b237-key');
    }

    public function test_boostify_places_order_and_reads_status(): void
    {
        $product = Product::create([
            'name' => 'Instagram Likes', 'type' => 'smm_service', 'price' => 100, 'currency' => 'XAF',
            'supplier' => 'boostify237', 'supplier_adapter' => 'boostify237', 'supplier_product_id' => '2900',
            'status' => 'active', 'is_active' => true,
        ]);
        $order = Order::create([
            'order_number' => 'TVS-TEST-'.Str::random(8), 'user_id' => User::factory()->create()->id, 'product_id' => $product->id,
            'type' => 'smm_service', 'product_name' => $product->name, 'status' => Order::STATUS_SUBMITTED, 'quantity' => 100,
            'unit_price' => 1, 'total_price' => 100, 'currency' => 'XAF', 'idempotency_key' => 'order-'.Str::random(12),
            'payload' => ['link' => 'https://instagram.com/example'], 'paid_at' => now(), 'submitted_at' => now(),
        ]);

        $this->assertInstanceOf(Boostify237SupplierAdapter::class, app(SupplierManager::class)->adapterFor($product));

        Http::fake(fn ($request) => match ($request->data()['action'] ?? null) {
            'add' => Http::response(['status' => 'success', 'order' => 100]),
            'status' => Http::response(['status' => 'Completed', 'charge' => '4.37', 'start_count' => 0, 'remains' => 0, 'currency' => 'XAF']),
            default => Http::response([], 404),
        });

        $result = app(Boostify237SupplierAdapter::class)->placeOrder($order->fresh('product'));
        $this->assertSame('success', $result->status);
        $this->assertSame('100', $result->reference);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://boostify.test/api/v2')
            && $request->data()['action'] === 'add' && (string) $request->data()['service'] === '2900' && $request->data()['key'] === 'b237-key');

        $order->forceFill(['supplier_reference' => '100', 'status' => Order::STATUS_SUBMITTED])->save();
        $status = app(Boostify237SupplierAdapter::class)->orderStatus($order->fresh('product'));
        $this->assertSame('completed', $status->data['status']);
    }
}
