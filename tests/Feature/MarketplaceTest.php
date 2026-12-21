<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_render(): void
    {
        $this->get('/')->assertOk();
        $this->get('/services')->assertOk();
        $this->get('/pricing')->assertOk();
        $this->get('/api')->assertOk();
        $this->get('/support')->assertOk();
    }

    public function test_homepage_features_at_least_one_product_per_brand(): void
    {
        $instagram = Category::create([
            'name' => 'Instagram',
            'slug' => 'instagram',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $whatsapp = Category::create([
            'name' => 'WhatsApp',
            'slug' => 'whatsapp',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $instagramProduct = Product::create([
            'name' => 'Instagram Homepage Diversity Followers',
            'type' => 'smm_service',
            'category_id' => $instagram->id,
            'price' => 10,
            'currency' => 'XAF',
            'supplier_adapter' => 'manual',
            'status' => 'active',
            'is_active' => true,
        ]);
        $instagramProduct->created_at = now()->subDay();
        $instagramProduct->save();

        for ($i = 1; $i <= 8; $i++) {
            Product::create([
                'name' => 'WhatsApp Channel Followers Showcase '.$i,
                'type' => 'smm_service',
                'category_id' => $whatsapp->id,
                'price' => 10,
                'currency' => 'XAF',
                'supplier_adapter' => 'manual',
                'status' => 'active',
                'is_active' => true,
            ]);
        }

        $this->get('/')
            ->assertOk()
            ->assertSee('Instagram Homepage Diversity Followers')
            ->assertSee('WhatsApp Channel Followers Showcase');
    }

    public function test_services_page_hides_unavailable_services(): void
    {
        $instagram = Category::create([
            'name' => 'Instagram',
            'slug' => 'instagram',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Product::create([
            'name' => 'Instagram Followers Test',
            'type' => 'smm_service',
            'category_id' => $instagram->id,
            'price' => 10,
            'currency' => 'XAF',
            'supplier_adapter' => 'manual',
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->get('/services?service=smm_service')
            ->assertOk()
            ->assertSee('Choose a platform')
            ->assertDontSee('Instagram Followers Test');

        $this->get('/services?service=smm_service&brand=instagram')
            ->assertOk()
            ->assertSee('Choose a category')
            ->assertSee('Instagram services')
            ->assertSee('Followers')
            ->assertDontSee('Instagram Followers Test');

        $this->get('/services?service=smm_service&brand=instagram&group=followers')
            ->assertOk()
            ->assertSee('Instagram Followers Test');

        $this->getJson('/services/smm-products?brand=instagram&group=followers')
            ->assertOk()
            ->assertJsonPath('products.0.name', 'Instagram Followers Test')
            ->assertJsonPath('products.0.requires_link', true);

        $this->get('/services?service=smm_service&brand=snapchat')
            ->assertOk()
            ->assertSee('Choose a platform');

        $this->get('/services?service=seo_service')
            ->assertOk()
            ->assertSee('Social Media Services')
            ->assertDontSee('SEO Services');

        $this->get('/services?service=virtual_number')
            ->assertOk()
            ->assertSee('Social Media Services')
            ->assertSee('Choose a platform')
            ->assertDontSee('This service is not available yet')
            ->assertDontSee('Coming soon');

        $this->get('/services?type=esim')
            ->assertOk()
            ->assertSee('Choose a platform')
            ->assertDontSee('eSIM Marketplace');

        $this->get('/services')
            ->assertOk()
            ->assertSee('Social Media Services')
            ->assertDontSee('value="virtual_number"', false)
            ->assertDontSee('SEO Services')
            ->assertDontSee('Social Media Accounts')
            ->assertDontSee('Advertising Accounts')
            ->assertDontSee('Long-term Numbers')
            ->assertDontSee('eSIM Marketplace')
            ->assertDontSee('Other Digital Products');
    }

    public function test_smm_group_returns_high_and_low_quality_options(): void
    {
        $instagram = Category::create([
            'name' => 'Instagram',
            'slug' => 'instagram',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Product::create([
            'name' => 'Instagram Followers HQ Real',
            'type' => 'smm_service',
            'category_id' => $instagram->id,
            'price' => 100,
            'currency' => 'XAF',
            'supplier_adapter' => 'manual',
            'status' => 'active',
            'is_active' => true,
        ]);
        Product::create([
            'name' => 'Instagram Followers Random Cheap',
            'type' => 'smm_service',
            'category_id' => $instagram->id,
            'price' => 10,
            'currency' => 'XAF',
            'supplier_adapter' => 'manual',
            'status' => 'active',
            'is_active' => true,
        ]);
        Product::create([
            'name' => 'Instagram Followers [Thailand] HQ',
            'type' => 'smm_service',
            'category_id' => $instagram->id,
            'price' => 5,
            'currency' => 'XAF',
            'supplier_adapter' => 'manual',
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->getJson('/services/smm-products?brand=instagram&group=followers')
            ->assertOk()
            ->assertJsonCount(2, 'products')
            ->assertJsonPath('products.0.name', 'Instagram Followers HQ Real')
            ->assertJsonPath('products.0.quality', 'high')
            ->assertJsonPath('products.1.name', 'Instagram Followers Random Cheap')
            ->assertJsonPath('products.1.quality', 'low');

        $this->get('/services?service=smm_service&brand=instagram&group=followers')
            ->assertOk()
            ->assertSee('Instagram Followers HQ Real')
            ->assertSee('Instagram Followers Random Cheap')
            ->assertSee('High quality')
            ->assertSee('Low quality')
            ->assertDontSee('Thailand');
    }

    public function test_country_specific_smm_metadata_is_hidden_and_not_purchasable(): void
    {
        $instagram = Category::create([
            'name' => 'Instagram',
            'slug' => 'instagram',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $product = Product::create([
            'name' => 'Instagram Followers Clean Global',
            'type' => 'smm_service',
            'category_id' => $instagram->id,
            'summary' => 'Clean global Instagram followers.',
            'description' => 'Supplier category: Instagram Services [EGYPT / ARABS].',
            'meta' => [
                'supplier_service_name' => 'Instagram Followers Clean Global',
                'supplier_category' => 'Instagram Services [EGYPT / ARABS]',
            ],
            'price' => 100,
            'currency' => 'XAF',
            'supplier_adapter' => 'boostify237',
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->assertTrue($product->isCountrySpecificSmm());
        $this->assertFalse($product->isActiveForPurchase());

        $this->getJson('/services/smm-products?brand=instagram&group=followers')
            ->assertOk()
            ->assertJsonCount(0, 'products');

        $this->get(route('services.show', $product))->assertNotFound();

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard.orders.create', $product))->assertNotFound();
        $this->actingAs($user)->post(route('dashboard.orders.store', $product), [
            'quantity' => 10,
            'idempotency_key' => 'country-specific-order',
        ])->assertNotFound();

        $this->assertSame(0, Order::count());
    }

    public function test_product_page_hides_supplier_internals_and_prefills_amount(): void
    {
        $instagram = Category::create([
            'name' => 'Instagram',
            'slug' => 'instagram',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $product = Product::create([
            'name' => 'Instagram Followers Privacy Test',
            'type' => 'smm_service',
            'category_id' => $instagram->id,
            'summary' => 'Clean Instagram followers.',
            'description' => "Imported from JustAnotherPanel service 5793.\nBrand: Instagram.\nSupplier category: Instagram Services [WORLD].\nSupplier rate: 0.1140 USD per 1,000.\nRetail basis: +30.00% over supplier rate at 597.85 XAF/USD.\nMinimum order: 50.\nMaximum order: 1000.\nCustomer-safe Instagram follower service.",
            'terms' => 'Delivery time, refill eligibility and cancellation rules are controlled by the JustAnotherPanel service configuration.',
            'meta' => ['pricing_unit' => 'per_1000', 'supplier_category' => 'Instagram Services [WORLD]'],
            'price' => 1000,
            'currency' => 'XAF',
            'supplier_adapter' => 'boostify237',
            'status' => 'active',
            'is_active' => true,
            'min_order' => 50,
            'max_order' => 1000,
        ]);

        $this->assertSame('Customer-safe Instagram follower service.', $product->customerDescription());
        $this->assertNull($product->customerTerms());

        $this->get(route('services.show', $product))
            ->assertOk()
            ->assertSee('Customer-safe Instagram follower service.')
            ->assertSee('Enter Amount')
            ->assertSee('product-quantity')
            ->assertSee('Estimated total')
            ->assertDontSee('Supplier rate')
            ->assertDontSee('Retail basis')
            ->assertDontSee('Supplier category')
            ->assertDontSee('Imported from')
            ->assertDontSee('JustAnotherPanel')
            ->assertDontSee('Supplier mode');

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard.orders.create', $product).'?quantity=250')
            ->assertOk()
            ->assertSee('value="250"', false)
            ->assertSee('Wallet balance')
            ->assertSee('Deposit');
    }

    public function test_customer_can_purchase_with_wallet_and_idempotency_key(): void
    {
        $user = User::factory()->create();
        $wallet = app(WalletService::class)->walletFor($user);
        app(WalletService::class)->credit($user, 1000, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'seed-deposit']);

        $product = Product::create([
            'name' => 'Test SMM Service',
            'type' => 'smm_service',
            'summary' => 'A safe test product.',
            'price' => 100,
            'currency' => 'XAF',
            'supplier_adapter' => 'manual',
            'status' => 'active',
            'is_active' => true,
        ]);

        $payload = [
            'quantity' => 2,
            'link' => 'https://www.instagram.com/example',
            'idempotency_key' => 'test-order-key',
        ];

        $this->actingAs($user)->post(route('dashboard.orders.store', $product), $payload)
            ->assertRedirect();

        $this->actingAs($user)->post(route('dashboard.orders.store', $product), $payload)
            ->assertRedirect();

        $this->assertSame(1, Order::count());
        $this->assertSame(800, (int) $wallet->fresh()->balance);
        $this->assertSame(1, WalletTransaction::where('type', WalletTransaction::TYPE_PURCHASE)->count());
    }

    public function test_api_requires_token_and_returns_wallet(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        app(WalletService::class)->credit($user, 500, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'api-seed']);

        $plain = 'tvsk_'.\Illuminate\Support\Str::random(48);
        $user->apiKeys()->create([
            'name' => 'Test key',
            'token_hash' => hash('sha256', $plain),
            'prefix' => substr($plain, 0, 12),
            'abilities' => ['wallet:read', 'products:read', 'orders:read'],
        ]);

        $this->getJson('/api/v1/wallet')->assertUnauthorized();
        $this->withHeader('Authorization', 'Bearer '.$plain)->getJson('/api/v1/wallet')
            ->assertOk()
            ->assertJsonPath('data.balance', 500);
    }

    public function test_api_key_abilities_are_enforced(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $plain = 'tvsk_'.\Illuminate\Support\Str::random(48);
        $user->apiKeys()->create([
            'name' => 'Products only',
            'token_hash' => hash('sha256', $plain),
            'prefix' => substr($plain, 0, 12),
            'abilities' => ['products:read'],
        ]);

        $this->withHeader('Authorization', 'Bearer '.$plain)->getJson('/api/v1/wallet')
            ->assertForbidden();
        $this->withHeader('Authorization', 'Bearer '.$plain)->getJson('/api/v1/products')
            ->assertOk();
    }

    public function test_admin_refund_is_idempotent(): void
    {
        $customer = User::factory()->create();
        app(WalletService::class)->credit($customer, 1000, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'refund-test-deposit']);

        $product = Product::create([
            'name' => 'Refundable Product',
            'type' => 'smm_service',
            'price' => 200,
            'currency' => 'XAF',
            'supplier_adapter' => 'manual',
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->actingAs($customer)->post(route('dashboard.orders.store', $product), [
            'quantity' => 1,
            'link' => 'https://www.instagram.com/example',
            'idempotency_key' => 'refund-order-key',
        ])->assertRedirect();

        $order = Order::firstOrFail();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);

        $this->actingAs($admin)->patch(route('admin.orders.update', $order), ['action' => 'refund'])
            ->assertRedirect();

        $this->assertSame(Order::STATUS_REFUNDED, $order->fresh()->status);
        $this->assertSame(1000, (int) app(WalletService::class)->walletFor($customer)->fresh()->balance);
        $this->assertSame(1, WalletTransaction::where('type', WalletTransaction::TYPE_REFUND)->count());

        $this->actingAs($admin)->patch(route('admin.orders.update', $order), ['action' => 'refund'])
            ->assertRedirect();

        $this->assertSame(1, WalletTransaction::where('type', WalletTransaction::TYPE_REFUND)->count());
        $this->assertSame(1000, (int) app(WalletService::class)->walletFor($customer)->fresh()->balance);
    }

    public function test_per_1000_product_quotes_by_quantity(): void
    {
        $user = User::factory()->create();
        app(WalletService::class)->credit($user, 1000, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'per1000-deposit']);

        $product = Product::create([
            'name' => 'Per 1000 SMM Service',
            'type' => 'smm_service',
            'price' => 6,
            'currency' => 'XAF',
            'supplier_adapter' => 'manual',
            'meta' => ['pricing_unit' => 'per_1000'],
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->actingAs($user)->post(route('dashboard.orders.store', $product), [
            'quantity' => 500,
            'link' => 'https://www.instagram.com/example',
            'idempotency_key' => 'per1000-order',
        ])->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame(3.0, (float) $order->total_price);
        $this->assertSame(6.0, (float) $order->unit_price);
        $this->assertSame(997, (int) app(WalletService::class)->walletFor($user)->fresh()->balance);
    }

    public function test_product_currency_must_match_wallet_currency(): void
    {
        $user = User::factory()->create();
        app(WalletService::class)->credit($user, 1000, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'currency-deposit']);

        $product = Product::create([
            'name' => 'USD Product',
            'type' => 'smm_service',
            'price' => 100,
            'currency' => 'USD',
            'supplier_adapter' => 'manual',
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->actingAs($user)->post(route('dashboard.orders.store', $product), [
            'quantity' => 1,
            'link' => 'https://www.instagram.com/example',
            'idempotency_key' => 'currency-order',
        ])->assertSessionHasErrors('order');

        $this->assertSame(0, Order::count());
        $this->assertSame(1000, (int) app(WalletService::class)->walletFor($user)->fresh()->balance);
    }

    public function test_insufficient_balance_redirects_to_deposit_with_return_path(): void
    {
        $user = User::factory()->create();
        app(WalletService::class)->credit($user, 100, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'insufficient-smm-deposit']);

        $product = Product::create([
            'name' => 'Expensive SMM Service',
            'type' => 'smm_service',
            'price' => 1000,
            'currency' => 'XAF',
            'supplier_adapter' => 'manual',
            'status' => 'active',
            'is_active' => true,
        ]);

        $returnTo = route('dashboard.orders.create', $product, false).'?quantity=1';

        $this->actingAs($user)->post(route('dashboard.orders.store', $product), [
            'quantity' => 1,
            'link' => 'https://www.instagram.com/example',
            'idempotency_key' => 'insufficient-smm-order',
        ])->assertRedirect(route('dashboard.wallet.index', ['return_to' => $returnTo]))
            ->assertSessionHas('error');

        $this->assertSame(0, Order::count());
        $this->assertSame(100, (int) app(WalletService::class)->walletFor($user)->fresh()->balance);

        $this->get(route('dashboard.wallet.index', ['return_to' => $returnTo]))
            ->assertOk()
            ->assertSee('Return to your order')
            ->assertSee($returnTo, false);
    }

    public function test_admin_dashboard_and_product_filters_render(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);

        $activeProduct = Product::create([
            'name' => 'Active Admin Product',
            'type' => 'smm_service',
            'price' => 10,
            'currency' => 'XAF',
            'supplier_adapter' => 'manual',
            'status' => 'active',
            'is_active' => true,
        ]);

        Product::create([
            'name' => 'Archived Admin Product',
            'type' => 'smm_service',
            'price' => 20,
            'currency' => 'XAF',
            'supplier_adapter' => 'manual',
            'status' => 'archived',
            'is_active' => false,
        ]);

        $customer = User::factory()->create();
        Order::create([
            'order_number' => 'TVS-ADMIN-MONTH',
            'user_id' => $customer->id,
            'product_id' => $activeProduct->id,
            'type' => 'smm_service',
            'product_name' => 'Active Admin Product',
            'quantity' => 1,
            'unit_price' => 1234,
            'total_price' => 1234,
            'currency' => 'XAF',
            'status' => Order::STATUS_COMPLETED,
            'idempotency_key' => 'admin-dashboard-month',
            'payload' => [],
            'paid_at' => now(),
            'completed_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Total revenue')->assertSee('1,234');
        $this->actingAs($admin)->get(route('admin.products.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.products.index', ['status' => 'active']))->assertOk();
        $this->actingAs($admin)->get(route('admin.products.index', ['status' => 'archived']))->assertOk();
    }

    public function test_customer_header_shows_persistent_wallet_balance_and_menu(): void
    {
        $user = User::factory()->create(['name' => 'Bih Mary']);
        app(WalletService::class)->credit($user, 1000, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'header-deposit']);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('1,000 XAF')
            ->assertSee('data-wallet-balance-url', false)
            ->assertSee('Verification History')
            ->assertSee('Settings')
            ->assertSee('Logout')
            ->assertDontSee('>Account</a>', false);

        $this->actingAs($user)->get(route('dashboard.wallet.index'))
            ->assertOk()
            ->assertSee('data-wallet-balance-value', false);

        $this->actingAs($user)->get(route('dashboard.wallet.balance'))
            ->assertOk()
            ->assertJsonPath('formatted', '1,000 XAF');

        app(WalletService::class)->credit($user, 500, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'header-deposit-2']);

        $this->actingAs($user)->get(route('dashboard.wallet.balance'))
            ->assertOk()
            ->assertJsonPath('formatted', '1,500 XAF');
    }

    public function test_account_header_has_new_order_nav_without_notifications_or_header_logo(): void
    {
        $user = User::factory()->create(['name' => 'Bih Mary']);
        app(WalletService::class)->credit($user, 2500, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'account-header-deposit']);

        $this->actingAs($user)->get(route('dashboard.orders.index'))
            ->assertOk()
            ->assertSee('New Order')
            ->assertSee('href="'.route('services.index').'"', false)
            ->assertSee('Dashboard')
            ->assertSee('Transactions')
            ->assertSee('Settings')
            ->assertSee('2,500 XAF')
            ->assertSee('data-account-mobile-menu', false)
            ->assertDontSee('aria-label="Notifications"', false)
            ->assertDontSee('logo-horizontal.svg', false);

        $this->actingAs($user)->get(route('services.index'))
            ->assertOk()
            ->assertSee('data-account-mobile-menu', false)
            ->assertSee('New Order')
            ->assertSee('Transactions')
            ->assertDontSee('>Blogs</a>', false);

        $this->get(route('services.index'))->assertOk();

        $this->actingAs($user)->get(route('profile'))
            ->assertOk()
            ->assertSee('/images/logo-icon.svg', false)
            ->assertSee('Branding &amp; appearance', false);
    }
}
