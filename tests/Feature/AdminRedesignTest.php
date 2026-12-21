<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\SettingsService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminRedesignTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
    }

    private function heroProduct(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'name' => 'WhatsApp SMS Verification – Cameroon',
            'type' => 'virtual_number',
            'price' => 129.73,
            'supplier_cost' => 104.62,
            'currency' => 'XAF',
            'supplier' => 'herosms',
            'supplier_adapter' => 'herosms',
            'supplier_product_id' => 'wa:37',
            'status' => 'active',
            'is_active' => true,
            'meta' => ['app' => 'whatsapp', 'country' => 'CM', 'country_name' => 'Cameroon', 'markup_percent' => 24, 'herosms' => ['service' => 'wa', 'country_id' => 37]],
        ], $overrides));
    }

    public function test_admin_pages_render_with_metrics(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create();
        app(WalletService::class)->credit($customer, 5000, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'seed']);
        $product = $this->heroProduct();

        Order::create([
            'order_number' => 'TVS-PROFIT', 'user_id' => $customer->id, 'product_id' => $product->id, 'type' => 'virtual_number',
            'product_name' => $product->name, 'quantity' => 1, 'unit_price' => 200, 'supplier_cost' => 150, 'total_price' => 200,
            'currency' => 'XAF', 'status' => Order::STATUS_COMPLETED, 'idempotency_key' => 'profit', 'payload' => [],
        ]);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Customer balances')->assertSee('5,000 XAF')->assertSee('Total profit')->assertSee('50 XAF')
            ->assertSee('Recent transactions')->assertSee('New customers')->assertSee('Product performance');

        foreach (['admin.suppliers.index', 'admin.deposits.index', 'admin.transactions.index', 'admin.reports.index'] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk()->assertSee('Reports');
        }

        $this->actingAs($admin)->get(route('admin.products.index', ['q' => 'Cameroon', 'group' => 'country']))
            ->assertOk()->assertSee('Cameroon')->assertSee('25.11');
    }

    public function test_admin_can_edit_reset_toggle_and_bulk_markup_products(): void
    {
        $admin = $this->admin();
        $product = $this->heroProduct();

        $this->actingAs($admin)->patch(route('admin.products.price', $product), ['price' => 150])->assertRedirect();
        $product->refresh();
        $this->assertSame('150.00', (string) $product->price);
        $this->assertTrue($product->meta['price_locked']);

        $this->actingAs($admin)->patch(route('admin.products.price', $product), ['reset' => 1])->assertRedirect();
        $product->refresh();
        $this->assertSame('129.73', (string) $product->price);
        $this->assertFalse($product->meta['price_locked'] ?? false);

        $this->actingAs($admin)->post(route('admin.products.toggle', $product))->assertRedirect();
        $product->refresh();
        $this->assertFalse($product->is_active);
        $this->assertTrue($product->meta['admin_disabled']);

        $this->actingAs($admin)->post(route('admin.products.toggle', $product))->assertRedirect();
        $this->assertTrue($product->fresh()->is_active);

        $this->actingAs($admin)->post(route('admin.products.bulk'), ['action' => 'markup', 'markup' => 50, 'ids' => [$product->id]])->assertRedirect();
        $this->assertSame('156.93', (string) $product->fresh()->price);
    }

    public function test_smm_is_coming_soon_when_disabled(): void
    {
        app(SettingsService::class)->set('features.smm_enabled', false, 'boolean', 'features');
        $user = User::factory()->create();
        app(WalletService::class)->credit($user, 1000, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'seed']);
        $product = Product::create([
            'name' => 'Hidden SMM Followers', 'type' => 'smm_service', 'price' => 100, 'currency' => 'XAF',
            'supplier_adapter' => 'manual', 'status' => 'active', 'is_active' => true,
        ]);

        $this->get(route('services.index', ['service' => 'smm_service']))->assertOk()
            ->assertSee('Social Media Services are coming soon')->assertDontSee('Hidden SMM Followers');
        $this->get(route('home'))->assertOk()->assertSee('coming soon')->assertDontSee('Hidden SMM Followers');
        $this->get(route('services.show', $product))->assertRedirect(route('services.index', ['service' => 'smm_service']));

        $this->actingAs($user)->post(route('dashboard.orders.store', $product), ['quantity' => 1])->assertNotFound();
        $this->assertSame(0, Order::count());
        $this->assertSame(1000, (int) $user->wallet->fresh()->balance);
    }

    public function test_admin_setting_reenables_smm(): void
    {
        $admin = $this->admin();
        app(SettingsService::class)->set('features.smm_enabled', false, 'boolean', 'features');

        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('Sell SMM services');
        $this->assertFalse((bool) app(SettingsService::class)->get('features.smm_enabled'));

        app(SettingsService::class)->set('features.smm_enabled', true, 'boolean', 'features');
        $this->assertTrue((bool) app(SettingsService::class)->get('features.smm_enabled'));
    }

    public function test_customer_dashboard_shows_order_status_counts(): void
    {
        $user = User::factory()->create();
        foreach ([Order::STATUS_PENDING, Order::STATUS_PROCESSING, Order::STATUS_COMPLETED, Order::STATUS_COMPLETED, Order::STATUS_FAILED] as $i => $status) {
            Order::create([
                'order_number' => 'TVS-C'.$i, 'user_id' => $user->id, 'type' => 'virtual_number', 'product_name' => 'Number',
                'quantity' => 1, 'unit_price' => 100, 'total_price' => 100, 'currency' => 'XAF', 'status' => $status,
                'idempotency_key' => 'c'.$i, 'payload' => [],
            ]);
        }

        $this->actingAs($user)->get(route('dashboard.overview'))->assertOk()
            ->assertSee('Active orders')->assertSee('Completed orders')->assertSee('Pending orders')->assertSee('Failed orders')
            ->assertSee('Recent transactions');
    }
}
