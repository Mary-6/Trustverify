<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\SupplierOperationsService;
use App\Services\Suppliers\JustAnotherPanelSupplierAdapter;
use App\Services\Suppliers\SupplierManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class JustAnotherPanelSupplierTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('justanotherpanel.base_url', 'https://jap.test');
        config()->set('justanotherpanel.endpoint', '/api/v2');
        config()->set('justanotherpanel.api_key', 'jap-key');
        config()->set('boostify237.base_url', 'https://boostify.test');
        config()->set('boostify237.api_key', 'b237-key');
    }

    public function test_jap_order_is_sent_to_jap_and_status_is_read(): void
    {
        $product = $this->product('2805', true);
        $order = $this->order($product);

        $this->assertInstanceOf(JustAnotherPanelSupplierAdapter::class, app(SupplierManager::class)->adapterFor($product));

        Http::fake(fn ($request) => match ($request->data()['action'] ?? null) {
            'add' => Http::response(['order' => 555]),
            'status' => Http::response(['status' => 'In progress', 'charge' => '0.12', 'start_count' => 10, 'remains' => 40, 'currency' => 'USD']),
            default => Http::response([], 404),
        });

        $result = app(JustAnotherPanelSupplierAdapter::class)->placeOrder($order->fresh('product'));
        $this->assertSame('success', $result->status);
        $this->assertSame('555', $result->reference);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://jap.test/api/v2')
            && $request->data()['key'] === 'jap-key' && (string) $request->data()['service'] === '2805');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'boostify.test'));

        $order->forceFill(['supplier_reference' => '555'])->save();
        $status = app(JustAnotherPanelSupplierAdapter::class)->orderStatus($order->fresh('product'));
        $this->assertSame('in_progress', $status->data['status']);
    }

    public function test_admin_imports_chosen_jap_services_in_xaf_without_touching_boostify_choices(): void
    {
        Http::fake(['jap.test/*' => Http::response([
            ['service' => 101, 'name' => 'Instagram Followers HQ No Drop', 'rate' => '1.00', 'category' => 'Instagram Followers', 'type' => 'Default', 'min' => 10, 'max' => 100000, 'refill' => true, 'cancel' => true],
            ['service' => 102, 'name' => 'Instagram Likes HQ', 'rate' => '0.50', 'category' => 'Instagram Likes', 'type' => 'Default', 'min' => 10, 'max' => 50000, 'refill' => false, 'cancel' => false],
        ])]);
        app(SettingsService::class)->set('smm.approved_service_ids', ['900'], 'json', 'supplier');
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $this->actingAs($admin)
            ->get(route('admin.service-management.smm-catalogue.index', ['panel' => 'justanotherpanel']))
            ->assertOk()
            ->assertSee('JustAnotherPanel')
            ->assertSee('Instagram Followers HQ No Drop');

        $this->actingAs($admin)->post(route('admin.service-management.smm-catalogue.actions'), [
            'panel' => 'justanotherpanel', 'action' => 'import', 'service_ids' => ['101'],
        ])->assertRedirect();

        $product = Product::where('supplier_adapter', 'justanotherpanel')->where('supplier_product_id', '101')->firstOrFail();
        $this->assertTrue($product->is_active);
        $this->assertSame('justanotherpanel', $product->supplier);
        $this->assertEqualsWithDelta(597.85, (float) $product->supplier_cost, 0.01);
        $this->assertFalse(Product::where('supplier_product_id', '102')->exists());
        $this->assertSame(['900'], app(SettingsService::class)->get('smm.approved_service_ids'));
        $this->assertContains('101', app(SettingsService::class)->get('smm.justanotherpanel.approved_service_ids'));
        $this->assertContains('6682', app(SettingsService::class)->get('smm.justanotherpanel.approved_service_ids'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'boostify.test'));
    }

    public function test_jap_sync_imports_only_approved_services_and_keeps_old_products_archived(): void
    {
        $old = $this->product('777', false);
        Http::fake(['jap.test/*' => Http::response([
            ['service' => 777, 'name' => 'Instagram Followers Old', 'rate' => '1.00', 'category' => 'Instagram Followers', 'type' => 'Default', 'min' => 10, 'max' => 1000],
            ['service' => 101, 'name' => 'Instagram Followers HQ No Drop', 'rate' => '1.00', 'category' => 'Instagram Followers', 'type' => 'Default', 'min' => 10, 'max' => 1000],
        ])]);

        $result = app(SupplierOperationsService::class)->sync('justanotherpanel');
        $this->assertSame('success', $result['status']);
        $this->assertSame(0, $result['imported']);
        $this->assertFalse($old->fresh()->is_active);
        $this->assertSame(1, Product::count());

        app(SettingsService::class)->set('smm.justanotherpanel.approved_service_ids', ['101'], 'json', 'supplier');
        $result = app(SupplierOperationsService::class)->sync('justanotherpanel');
        $this->assertSame(1, $result['imported']);
        $this->assertTrue(Product::where('supplier_adapter', 'justanotherpanel')->where('supplier_product_id', '101')->value('is_active'));
        $this->assertFalse($old->fresh()->is_active);
    }

    public function test_admin_sees_jap_on_monitor_but_customer_never_does(): void
    {
        $product = $this->product('2805', true);
        $order = $this->order($product);
        $order->forceFill(['supplier_reference' => '555', 'supplier_status' => 'In progress', 'status' => Order::STATUS_IN_PROGRESS])->save();
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $this->actingAs($admin)->get(route('admin.smm-orders.index'))->assertOk()->assertSee('JustAnotherPanel')->assertSee('555');
        $this->actingAs($admin)->get(route('admin.suppliers.panel', 'justanotherpanel'))->assertOk()->assertSee('JustAnotherPanel');

        $this->actingAs($order->user)->get(route('dashboard.orders.show', $order))->assertOk()
            ->assertDontSee('JustAnotherPanel')->assertDontSee('justanotherpanel')->assertDontSee('555');
    }

    public function test_disabling_jap_in_settings_stops_new_jap_orders(): void
    {
        $product = $this->product('2805', true);
        $this->assertTrue(app(JustAnotherPanelSupplierAdapter::class)->supports($product));

        app(SettingsService::class)->set('supplier.justanotherpanel_enabled', false, 'boolean', 'supplier');
        $this->assertFalse(app(JustAnotherPanelSupplierAdapter::class)->supports($product));
    }

    public function test_switching_off_a_supplier_hides_its_services_but_keeps_the_other_on_sale(): void
    {
        $jap = $this->product('2805', true);
        $boostify = $this->product('900', true);
        $boostify->forceFill(['supplier' => 'boostify237', 'supplier_adapter' => 'boostify237', 'name' => 'Instagram Likes'])->save();
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $this->actingAs($admin)->get(route('admin.suppliers.panel', 'boostify237'))->assertOk()->assertSee('On · switch off');
        $this->actingAs($admin)->post(route('admin.providers.toggle', 'boostify237'))->assertRedirect()->assertSessionHas('status', 'Boostify237 switched off.');

        $this->assertSame(['boostify237'], \App\Support\SmmPanel::disabled());
        $this->assertFalse($boostify->fresh()->isActiveForPurchase());
        $this->assertTrue($jap->fresh()->isActiveForPurchase());
        $this->assertEqualsCanonicalizing([$jap->id], Product::forSale()->pluck('id')->all());
        $this->assertSame(2, Product::active()->count());
        $this->get(route('services.show', $boostify))->assertNotFound();

        $this->actingAs($admin)->get(route('admin.suppliers.panel', 'boostify237'))->assertSee('Off · switch on');
        $this->actingAs($admin)->post(route('admin.providers.toggle', 'boostify237'));
        $this->assertTrue($boostify->fresh()->isActiveForPurchase());
    }

    public function test_legacy_disabled_jap_youtube_products_go_back_on_sale_after_migration_and_sync(): void
    {
        $legacy = $this->product('6682', false);
        $legacy->forceFill(['status' => 'inactive', 'meta' => ['admin_disabled' => true, 'price_locked' => true]])->save();
        app(SettingsService::class)->set('smm.justanotherpanel.approved_service_ids', ['101'], 'json', 'supplier');
        app(SettingsService::class)->set('smm.justanotherpanel.rejected_service_ids', ['8620', '999'], 'json', 'supplier');

        (include database_path('migrations/2026_12_24_000200_reactivate_justanotherpanel_youtube_services.php'))->up();

        $approved = app(SettingsService::class)->get('smm.justanotherpanel.approved_service_ids');
        $this->assertCount(32, $approved);
        foreach (['101', '6682', '10484', '8236', '10232', '8620', '3389', '9351', '10429'] as $id) {
            $this->assertContains($id, $approved);
        }
        $this->assertSame(['999'], app(SettingsService::class)->get('smm.justanotherpanel.rejected_service_ids'));

        $youtube = fn (int $id, string $name) => ['service' => $id, 'name' => $name, 'rate' => '0.50', 'category' => 'YouTube', 'type' => 'Default', 'min' => 10, 'max' => 10000];
        Http::fake(['jap.test/*' => Http::response([
            $youtube(6682, 'Youtube Views [Refill: 90 Days]'), $youtube(10484, 'Youtube Likes [Refill: 30D]'),
            $youtube(8236, 'Youtube HQ Subscribers [Refill: 30D]'), $youtube(10232, 'Youtube Comments [Refill: 30D]'),
            $youtube(8620, 'YouTube Social Shares'), $youtube(3389, 'Youtube Watch Time [60+ Mins Video]'),
        ])]);

        $result = app(SupplierOperationsService::class)->sync('justanotherpanel');
        $this->assertSame(6, $result['imported']);
        $this->assertTrue($legacy->fresh()->isActiveForPurchase());
        $this->assertSame(6, Product::forSale()->where('supplier_adapter', 'justanotherpanel')->count());
    }

    private function product(string $serviceId, bool $active): Product
    {
        return Product::create([
            'name' => 'Instagram Followers', 'type' => 'smm_service', 'price' => 100, 'currency' => 'XAF',
            'supplier' => 'justanotherpanel', 'supplier_adapter' => 'justanotherpanel', 'supplier_product_id' => $serviceId,
            'status' => $active ? 'active' : 'archived', 'is_active' => $active,
        ]);
    }

    private function order(Product $product): Order
    {
        return Order::create([
            'order_number' => 'TVS-TEST-'.Str::random(8), 'user_id' => User::factory()->create()->id, 'product_id' => $product->id,
            'type' => 'smm_service', 'product_name' => $product->name, 'status' => Order::STATUS_SUBMITTED, 'quantity' => 100,
            'unit_price' => 1, 'total_price' => 100, 'currency' => 'XAF', 'idempotency_key' => 'order-'.Str::random(12),
            'payload' => ['link' => 'https://instagram.com/example'], 'paid_at' => now(), 'submitted_at' => now(),
        ]);
    }
}
