<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\SupplierFulfillmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class Boostify237FulfillmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('boostify237.base_url', 'https://panel.test');
        config()->set('boostify237.endpoint', '/api/v2');
        config()->set('boostify237.api_key', 'boostify-key');
    }

    public function test_order_failed_at_supplier_is_refunded_once(): void
    {
        [$user, $order] = $this->openOrder();
        $this->fakeStatus(['status' => 'Failed', 'remains' => '100']);

        app(SupplierFulfillmentService::class)->syncStatus($order);
        app(SupplierFulfillmentService::class)->syncStatus($order->refresh());

        $this->assertSame(Order::STATUS_FAILED, $order->refresh()->status);
        $this->assertSame(1000.0, $this->refunded($user));
        $this->assertSame(1000.0, (float) $user->wallet->refresh()->balance);
    }

    public function test_partial_order_refunds_only_the_undelivered_quantity(): void
    {
        [$user, $order] = $this->openOrder();
        $this->fakeStatus(['status' => 'Partial', 'remains' => '40', 'start_count' => '10']);

        app(SupplierFulfillmentService::class)->syncStatus($order);
        app(SupplierFulfillmentService::class)->syncStatus($order->refresh());

        $order->refresh();
        $this->assertSame(Order::STATUS_PARTIAL, $order->status);
        $this->assertNotNull($order->completed_at);
        $this->assertSame('400.00', (string) $order->delivery_data['partial_refund']);
        $this->assertSame(400.0, $this->refunded($user));
    }

    public function test_order_dropped_by_supplier_is_refunded_after_grace_period(): void
    {
        [$user, $order] = $this->openOrder();
        Http::fake(['panel.test/*' => Http::response(['error' => 'The selected order id is invalid.'])]);

        app(SupplierFulfillmentService::class)->syncStatus($order);
        $this->assertSame(Order::STATUS_SUBMITTED, $order->refresh()->status);
        $this->assertSame(0.0, $this->refunded($user));

        $this->travel(31)->minutes();
        app(SupplierFulfillmentService::class)->syncStatus($order->refresh());
        app(SupplierFulfillmentService::class)->syncStatus($order->refresh());

        $this->assertSame(Order::STATUS_FAILED, $order->refresh()->status);
        $this->assertSame(1000.0, $this->refunded($user));
    }

    public function test_completed_order_is_not_refunded(): void
    {
        [$user, $order] = $this->openOrder();
        $this->fakeStatus(['status' => 'Completed', 'remains' => '0']);

        app(SupplierFulfillmentService::class)->syncStatus($order);

        $this->assertSame(Order::STATUS_COMPLETED, $order->refresh()->status);
        $this->assertSame(0.0, $this->refunded($user));
    }

    public function test_admin_dashboard_and_order_sync(): void
    {
        [$user, $order] = $this->openOrder();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        Http::fake(fn ($request) => match ($request->data()['action'] ?? null) {
            'balance' => Http::response(['balance' => '3048.24', 'currency' => 'XAF']),
            'status' => Http::response(['status' => 'Completed', 'remains' => '0']),
            default => Http::response([]),
        });

        $this->actingAs($user)->get(route('admin.suppliers.boostify237'))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.suppliers.boostify237'))
            ->assertOk()
            ->assertSee('Boostify237')
            ->assertSee('Estimated profit')
            ->assertSee($order->order_number);

        $this->actingAs($admin)->post(route('admin.suppliers.boostify237.sync-orders'))->assertRedirect();
        $this->assertSame(Order::STATUS_COMPLETED, $order->refresh()->status);
        Http::assertNotSent(fn ($request) => ! str_starts_with((string) $request->url(), 'https://panel.test'));
    }

    private function openOrder(): array
    {
        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Wallet::create(['user_id' => $user->id, 'balance' => 0, 'currency' => 'XAF']);
        $product = Product::create([
            'name' => 'Instagram Followers', 'type' => 'smm_service', 'price' => 10000, 'supplier_cost' => 6000,
            'currency' => 'XAF', 'supplier' => 'boostify237', 'supplier_adapter' => 'boostify237',
            'supplier_product_id' => '123', 'status' => 'active', 'is_active' => true,
        ]);
        $order = Order::create([
            'order_number' => 'TVS-B-'.Str::random(8), 'user_id' => $user->id, 'product_id' => $product->id,
            'type' => 'smm_service', 'product_name' => $product->name, 'quantity' => 100, 'unit_price' => 10000,
            'total_price' => 1000, 'supplier_cost' => 6000, 'currency' => 'XAF', 'status' => Order::STATUS_SUBMITTED,
            'supplier_reference' => '555', 'idempotency_key' => 'order-'.Str::random(12),
            'payload' => ['link' => 'https://instagram.com/example'], 'delivery_data' => [], 'paid_at' => now(), 'submitted_at' => now(),
        ]);

        return [$user, $order];
    }

    private function fakeStatus(array $response): void
    {
        Http::fake(['panel.test/*' => Http::response($response + ['charge' => '1', 'currency' => 'XAF'])]);
    }

    private function refunded(User $user): float
    {
        return (float) WalletTransaction::where('user_id', $user->id)->where('type', WalletTransaction::TYPE_REFUND)->sum('amount');
    }
}
