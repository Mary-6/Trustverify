<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\SettingsService;
use App\Support\ServiceCatalogue;
use App\Services\Suppliers\JustAnotherPanelCatalogImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class JapCatalogueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(SettingsService::class)->set('smm.panel', 'justanotherpanel', 'string', 'supplier');
        app(SettingsService::class)->set('jap.catalogue_per_group', 2, 'integer', 'supplier');
    }

    public function test_curated_sync_selects_quality_pairs_and_archives_unselected_without_deleting_orders(): void
    {
        $this->configureJap();
        Http::fake(fn () => Http::response($this->services()));

        $legacyProduct = $this->product('999', 'Legacy JAP Service');
        $user = User::factory()->create();
        $order = Order::create([
            'order_number' => 'TVS-TEST-'.Str::random(8),
            'user_id' => $user->id,
            'product_id' => $legacyProduct->id,
            'type' => 'smm_service',
            'product_name' => $legacyProduct->name,
            'quantity' => 100,
            'unit_price' => 100,
            'total_price' => 100,
            'currency' => 'XAF',
            'status' => Order::STATUS_PENDING,
            'idempotency_key' => 'order-'.Str::random(12),
            'payload' => [],
            'paid_at' => now(),
        ]);
        $this->product('102', 'Instagram Followers Premium Stable');

        $result = app(JustAnotherPanelCatalogImporter::class)->syncCurated([
            'brands' => ['instagram'],
            'types' => 'Default',
            'markup' => 10,
            'usd_xaf_rate' => 600,
            'status' => 'active',
            'per_group' => 2,
        ]);

        $this->assertSame(3, $result['selected']);
        $this->assertSame(2, $result['archived']);
        $this->assertSame(3, Product::where('supplier_adapter', 'justanotherpanel')->where('is_active', true)->where('status', 'active')->count());
        $this->assertSame('archived', Product::where('supplier_product_id', '102')->value('status'));
        $this->assertSame('archived', Product::where('supplier_product_id', '999')->value('status'));
        $this->assertTrue(Product::whereKey($legacyProduct->id)->exists());
        $this->assertTrue(Order::whereKey($order->id)->exists());
    }

    public function test_admin_can_browse_import_and_reject_jap_services(): void
    {
        $this->configureJap();
        Http::fake(fn () => Http::response($this->services()));
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $this->actingAs($admin)
            ->get(route('admin.service-management.jap-catalogue.index', ['brand' => 'instagram']))
            ->assertOk()
            ->assertSee('Instagram Followers HQ No Drop')
            ->assertSee('Suggested XAF/1k');

        $this->actingAs($admin)->post(route('admin.service-management.jap-catalogue.actions'), [
            'action' => 'import',
            'service_ids' => ['104'],
        ])->assertRedirect();

        $this->assertTrue(Product::where('supplier_adapter', 'justanotherpanel')->where('supplier_product_id', '104')->where('is_active', true)->exists());

        $this->actingAs($admin)->post(route('admin.service-management.jap-catalogue.actions'), [
            'action' => 'reject',
            'service_ids' => ['104'],
        ])->assertRedirect();

        $this->assertSame('archived', Product::where('supplier_adapter', 'justanotherpanel')->where('supplier_product_id', '104')->value('status'));
    }

    public function test_whitelist_sync_imports_only_approved_and_deletes_unselected_without_orders(): void
    {
        $this->configureJap();
        Http::fake(fn () => Http::response($this->services()));

        $referenced = $this->product('999', 'Legacy JAP Service');
        $order = $this->orderFor($referenced);
        $this->product('103', 'Instagram Followers Cheap Random');

        $result = app(JustAnotherPanelCatalogImporter::class)->syncCurated([
            'brands' => ['instagram'],
            'types' => 'Default',
            'markup' => 10,
            'usd_xaf_rate' => 600,
            'status' => 'active',
            'approved_ids' => ['101', '102'],
            'whitelist_only' => true,
        ]);

        $this->assertSame(2, $result['selected']);
        $this->assertSame(1, $result['deleted']);
        $this->assertSame(1, $result['retained_with_orders']);
        $this->assertEqualsCanonicalizing(['101', '102', '999'], Product::pluck('supplier_product_id')->all());
        $this->assertFalse(Product::where('supplier_product_id', '104')->exists());
        $this->assertSame('archived', $referenced->fresh()->status);
        $this->assertTrue($referenced->fresh()->meta['removed_from_catalogue']);
        $this->assertSame($referenced->id, $order->fresh()->product_id);
    }

    public function test_whitelist_command_keeps_exact_ids_and_enables_whitelist_mode(): void
    {
        $category = Category::create(['name' => 'Instagram', 'slug' => 'instagram', 'type' => 'smm_service', 'is_active' => true]);
        foreach (['101' => 'Instagram Followers HQ No Drop', '102' => 'Instagram Followers Premium Stable', '103' => 'Instagram Followers Cheap Random', '104' => 'Instagram Likes HQ'] as $id => $name) {
            $this->product($id, $name)->update(['category_id' => $category->id]);
        }

        $this->artisan('suppliers:jap-whitelist', ['--ids' => '101,102,103', '--expect' => 2])->assertExitCode(1);
        $this->assertSame(4, Product::count());

        $this->artisan('suppliers:jap-whitelist', ['--ids' => '101,102,103', '--expect' => 3])->assertExitCode(0);

        $this->assertEqualsCanonicalizing(['101', '102', '103'], Product::pluck('supplier_product_id')->all());
        $settings = app(SettingsService::class);
        $this->assertTrue($settings->get('jap.whitelist_only'));
        $this->assertEqualsCanonicalizing(['101', '102', '103'], $settings->get('jap.approved_service_ids'));
        $this->assertCount(3, ServiceCatalogue::productsForGroup('instagram', 'followers'));
    }

    public function test_services_page_lists_every_active_service_in_a_category(): void
    {
        $category = Category::create(['name' => 'Instagram', 'slug' => 'instagram', 'type' => 'smm_service', 'is_active' => true]);
        foreach (['101' => 'Instagram Followers HQ No Drop', '102' => 'Instagram Followers Premium Stable', '103' => 'Instagram Followers Cheap Random'] as $id => $name) {
            $this->product($id, $name)->update(['category_id' => $category->id, 'is_active' => true, 'status' => 'active']);
        }

        $this->assertCount(3, ServiceCatalogue::productsForGroup('instagram', 'followers'));
        $this->assertSame(3, ServiceCatalogue::summaries('instagram')['followers']['count']);
    }

    public function test_jap_reprice_uses_saved_jap_markup_and_skips_admin_disabled(): void
    {
        app(SettingsService::class)->set('pricing.jap_markup_percent', '24', 'string', 'pricing');
        $active = $this->product('201', 'Instagram Followers HQ');
        $active->update(['meta' => ['admin_disabled' => false, 'supplier_rate_usd' => 1, 'usd_xaf_rate' => 600]]);
        $disabled = $this->product('202', 'Instagram Likes HQ');
        $disabled->update(['meta' => ['admin_disabled' => true, 'supplier_rate_usd' => 1, 'usd_xaf_rate' => 600]]);

        $this->artisan('suppliers:jap-reprice')->assertExitCode(0);

        $this->assertSame('744.00', (string) $active->fresh()->price);
        $this->assertSame('600.00', (string) $active->fresh()->supplier_cost);
        $this->assertSame('100.00', (string) $disabled->fresh()->price);
    }

    private function orderFor(Product $product): Order
    {
        return Order::create([
            'order_number' => 'TVS-TEST-'.Str::random(8),
            'user_id' => User::factory()->create()->id,
            'product_id' => $product->id,
            'type' => 'smm_service',
            'product_name' => $product->name,
            'quantity' => 100,
            'unit_price' => 100,
            'total_price' => 100,
            'currency' => 'XAF',
            'status' => Order::STATUS_COMPLETED,
            'idempotency_key' => 'order-'.Str::random(12),
            'payload' => [],
            'paid_at' => now(),
        ]);
    }

    private function configureJap(): void
    {
        config()->set('justanotherpanel.base_url', 'https://panel.test');
        config()->set('justanotherpanel.endpoint', '/api/v2');
        config()->set('justanotherpanel.api_key', 'jap-key');
    }

    private function services(): array
    {
        return [
            ['service' => 101, 'name' => 'Instagram Followers HQ No Drop', 'rate' => 1.0, 'category' => 'Instagram Followers', 'type' => 'Default', 'min' => 10, 'max' => 100000, 'start_time' => 5, 'dripfeed' => false, 'refill' => true, 'cancel' => true],
            ['service' => 102, 'name' => 'Instagram Followers Premium Stable', 'rate' => 1.2, 'category' => 'Instagram Followers', 'type' => 'Default', 'min' => 10, 'max' => 100000, 'start_time' => 10, 'dripfeed' => false, 'refill' => true, 'cancel' => true],
            ['service' => 103, 'name' => 'Instagram Followers Cheap Random', 'rate' => 0.4, 'category' => 'Instagram Followers', 'type' => 'Default', 'min' => 100, 'max' => 10000, 'start_time' => 1440, 'dripfeed' => true, 'refill' => false, 'cancel' => false],
            ['service' => 104, 'name' => 'Instagram Likes HQ', 'rate' => 0.8, 'category' => 'Instagram Likes', 'type' => 'Default', 'min' => 10, 'max' => 50000, 'start_time' => 15, 'dripfeed' => false, 'refill' => true, 'cancel' => false],
        ];
    }

    private function product(string $supplierId, string $name): Product
    {
        return Product::create([
            'name' => $name,
            'type' => 'smm_service',
            'price' => 100,
            'currency' => 'XAF',
            'supplier' => 'justanotherpanel',
            'supplier_adapter' => 'justanotherpanel',
            'supplier_product_id' => $supplierId,
            'status' => 'active',
            'is_active' => true,
            'meta' => ['admin_disabled' => false],
        ]);
    }
}
