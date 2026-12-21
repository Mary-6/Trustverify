<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\SupplierFulfillmentService;
use App\Support\SmmDeliveryEstimate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class SmmOrderSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('boostify237.base_url', 'https://panel.test');
        config()->set('boostify237.endpoint', '/api/v2');
        config()->set('boostify237.api_key', 'boostify-key');
    }

    public function test_each_supplier_status_maps_to_its_own_local_status(): void
    {
        [$user, $order] = $this->openOrder();
        $sync = app(SupplierFulfillmentService::class);

        $this->fakeStatus(['status' => 'Pending', 'remains' => '100', 'start_count' => '0']);
        $sync->syncStatus($order);
        $this->assertSame(Order::STATUS_SUBMITTED, $order->refresh()->status);
        $this->assertNull($order->processing_started_at);

        $this->fakeStatus(['status' => 'Processing', 'remains' => '100', 'start_count' => '250']);
        $sync->syncStatus($order);
        $order->refresh();
        $this->assertSame(Order::STATUS_PROCESSING, $order->status);
        $this->assertNotNull($order->processing_started_at);
        $this->assertNull($order->in_progress_at);

        $this->fakeStatus(['status' => 'In progress', 'remains' => '60', 'start_count' => '250']);
        $sync->syncStatus($order);
        $order->refresh();
        $this->assertSame(Order::STATUS_IN_PROGRESS, $order->status);
        $this->assertNotNull($order->in_progress_at);
        $this->assertSame('250', (string) $order->delivery_data['start_count']);
        $this->assertSame('60', (string) $order->delivery_data['remains']);
        $this->assertSame(40.0, (float) app(\App\Services\OrderOperationsService::class)->progress($order)['delivered']);

        $this->fakeStatus(['status' => 'Completed', 'remains' => '0', 'start_count' => '250']);
        $sync->syncStatus($order);
        $order->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertNotNull($order->completed_at);
        $this->assertSame(0.0, $this->refunded($user));
        $this->assertSame(['status' => 'Completed', 'remains' => '0', 'start_count' => '250', 'charge' => '1', 'currency' => 'XAF'], $order->supplier_response);
        $this->assertNotNull($order->last_synced_at);
        $this->assertNull($order->sync_error);
    }

    public function test_canceled_supplier_order_is_fully_refunded_once(): void
    {
        [$user, $order] = $this->openOrder();
        $this->fakeStatus(['status' => 'Canceled', 'remains' => '100']);

        app(SupplierFulfillmentService::class)->syncStatus($order);
        app(SupplierFulfillmentService::class)->syncStatus($order->refresh());

        $this->assertSame(Order::STATUS_CANCELLED, $order->refresh()->status);
        $this->assertSame(1000.0, $this->refunded($user));
    }

    public function test_scheduler_syncs_smm_orders_without_a_queue_worker(): void
    {
        Queue::fake();
        [, $order] = $this->openOrder();
        $this->fakeStatus(['status' => 'Completed', 'remains' => '0']);

        $this->artisan('orders:sync-supplier-status')->assertSuccessful();

        $this->assertSame(Order::STATUS_COMPLETED, $order->refresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_rate_limit_is_recorded_and_stops_the_run(): void
    {
        [, $first] = $this->openOrder();
        [, $second] = $this->openOrder();
        $first->forceFill(['last_synced_at' => now()->subHour()])->save();
        $second->forceFill(['last_synced_at' => now()])->save();
        Http::fake(['panel.test/*' => Http::response('Too Many Requests', 429)]);

        $this->artisan('orders:sync-supplier-status')->assertSuccessful();

        $first->refresh();
        $this->assertSame(Order::STATUS_SUBMITTED, $first->status);
        $this->assertStringContainsString('rate limit', $first->sync_error);
        $this->assertSame(1, $first->sync_failures);
        Http::assertSentCount(1);
    }

    public function test_waiting_order_is_submitted_once_by_scheduler_and_stores_supplier_id(): void
    {
        [, $order] = $this->openOrder(['status' => Order::STATUS_PENDING, 'supplier_reference' => null, 'submitted_at' => null, 'created_at' => now()->subMinutes(5)]);
        Http::fake(['panel.test/*' => Http::response(['order' => 98765])]);

        $this->artisan('orders:sync-supplier-status')->assertSuccessful();
        app(SupplierFulfillmentService::class)->submit($order->refresh());
        $this->artisan('orders:sync-supplier-status')->assertSuccessful();

        $order->refresh();
        $this->assertSame('98765', $order->supplier_reference);
        Http::assertSentCount(3); // one add, then two status checks
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($pair) => ($pair[0]->data()['action'] ?? null) === 'add')->count());
        $this->assertNotNull($order->expected_start_by);
        $this->assertEqualsWithDelta(180, abs($order->submitted_at->diffInMinutes($order->expected_start_by)), 1);
        $this->assertTrue($order->expected_complete_by->gt($order->expected_start_by));
    }

    public function test_order_past_supplier_estimate_is_flagged_as_delayed(): void
    {
        [, $order] = $this->openOrder(['expected_start_by' => now()->subHours(2)]);
        [, $onTime] = $this->openOrder(['expected_start_by' => now()->addHour()]);

        $ids = Order::delayed()->pluck('id')->all();
        $this->assertContains($order->id, $ids);
        $this->assertNotContains($onTime->id, $ids);
        $this->assertNotNull($order->delayReason());
        $this->assertNull($onTime->delayReason());
    }

    public function test_delivery_estimate_is_read_from_the_supplier_service_name(): void
    {
        $estimate = SmmDeliveryEstimate::parse('TikTok Followers [Start Time: 0 - 3 Hrs] [Speed: Up to 5K/D]');
        $this->assertSame(180, $estimate['start_max_minutes']);
        $this->assertSame(5000, $estimate['speed_per_day']);
        $this->assertSame(288, SmmDeliveryEstimate::deliveryMinutes($estimate, 1000));
        $this->assertStringContainsString('not guaranteed', SmmDeliveryEstimate::summary($estimate, 1000));
        $this->assertNull(SmmDeliveryEstimate::parse('Instagram Likes'));
    }

    public function test_admin_monitor_shows_orders_and_refreshes_one(): void
    {
        [$customer, $order] = $this->openOrder(['sync_error' => 'Boostify237 status request failed (HTTP 500).']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);

        $this->actingAs($customer)->get(route('admin.smm-orders.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.smm-orders.index', ['view' => 'errors']))
            ->assertOk()
            ->assertSee('SMM order monitor')
            ->assertSee($order->order_number)
            ->assertSee('555')
            ->assertSee('HTTP 500');

        $this->fakeStatus(['status' => 'In progress', 'remains' => '50', 'start_count' => '5']);
        $this->actingAs($admin)->post(route('admin.smm-orders.refresh', $order))->assertRedirect()->assertSessionHas('status');
        $order->refresh();
        $this->assertSame(Order::STATUS_IN_PROGRESS, $order->status);
        $this->assertNull($order->sync_error);

        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Supplier tracking')
            ->assertSee('Latest supplier response')
            ->assertSee('In progress');
    }

    public function test_customer_sees_in_progress_label_and_partial_status(): void
    {
        [$user, $order] = $this->openOrder(['status' => Order::STATUS_PARTIAL, 'supplier_status' => 'Partial', 'completed_at' => now()]);

        $this->actingAs($user)->get(route('dashboard.orders.index'))->assertOk()->assertSee('Partial');
        $this->actingAs($user)->get(route('dashboard.orders.index', ['status' => 'partial']))->assertOk()->assertSee($order->order_number);
        $this->actingAs($user)->get(route('dashboard.orders.show', $order))->assertOk()->assertSee('Partially completed');
    }

    public function test_cancelled_order_with_partial_delivery_refunds_only_undelivered_share(): void
    {
        [$user, $order] = $this->openOrder();
        $this->fakeStatus(['status' => 'Canceled', 'remains' => '40', 'start_count' => '10']);

        app(SupplierFulfillmentService::class)->syncStatus($order);
        app(SupplierFulfillmentService::class)->syncStatus($order->refresh());

        $order->refresh();
        $this->assertSame(Order::STATUS_CANCELLED, $order->status);
        $this->assertSame(400.0, $this->refunded($user));
        $this->assertSame('400.00', (string) $order->delivery_data['refund_amount']);
        $notification = $user->notifications()->latest()->first();
        $this->assertSame('Order partially delivered', $notification->data['title']);
        $this->assertStringContainsString('60 of 100 units', $notification->data['message']);
    }

    public function test_partial_order_refunds_undelivered_value_once_and_never_more_than_paid(): void
    {
        [$user, $order] = $this->openOrder();
        $this->fakeStatus(['status' => 'Partial', 'remains' => '250', 'start_count' => '10']);

        app(SupplierFulfillmentService::class)->syncStatus($order);
        app(SupplierFulfillmentService::class)->syncStatus($order->refresh());

        $this->assertSame(Order::STATUS_PARTIAL, $order->refresh()->status);
        $this->assertSame(1000.0, $this->refunded($user));
    }

    public function test_refunded_supplier_status_maps_to_refunded_and_refunds_full_amount(): void
    {
        [$user, $order] = $this->openOrder();
        $this->fakeStatus(['status' => 'Refunded', 'remains' => '100']);

        app(SupplierFulfillmentService::class)->syncStatus($order);

        $this->assertSame(Order::STATUS_REFUNDED, $order->refresh()->status);
        $this->assertSame(1000.0, $this->refunded($user));
        $this->assertSame('Order refunded', $user->notifications()->latest()->first()->data['title']);
    }

    public function test_completed_order_is_never_refunded(): void
    {
        [$user, $order] = $this->openOrder();
        $this->fakeStatus(['status' => 'Completed', 'remains' => '0']);

        app(SupplierFulfillmentService::class)->syncStatus($order);

        $this->assertSame(Order::STATUS_COMPLETED, $order->refresh()->status);
        $this->assertSame(0.0, $this->refunded($user));
        $this->assertSame('Order completed', $user->notifications()->latest()->first()->data['title']);
    }

    private function openOrder(array $overrides = []): array
    {
        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Wallet::create(['user_id' => $user->id, 'balance' => 0, 'currency' => 'XAF']);
        $product = Product::create([
            'name' => 'TikTok Followers [Start Time: 0 - 3 Hrs] [Speed: Up to 5K/D]', 'type' => 'smm_service', 'price' => 10000, 'supplier_cost' => 6000,
            'currency' => 'XAF', 'supplier' => 'boostify237', 'supplier_adapter' => 'boostify237',
            'supplier_product_id' => '123', 'status' => 'active', 'is_active' => true,
        ]);
        $order = Order::create(array_merge([
            'order_number' => 'TVS-S-'.Str::random(8), 'user_id' => $user->id, 'product_id' => $product->id,
            'type' => 'smm_service', 'product_name' => $product->name, 'quantity' => 100, 'unit_price' => 10000,
            'total_price' => 1000, 'supplier_cost' => 6000, 'currency' => 'XAF', 'status' => Order::STATUS_SUBMITTED,
            'supplier_reference' => '555', 'idempotency_key' => 'order-'.Str::random(12),
            'payload' => ['link' => 'https://www.tiktok.com/@example'], 'delivery_data' => [], 'paid_at' => now(), 'submitted_at' => now(),
        ], array_diff_key($overrides, ['created_at' => true])));
        if (isset($overrides['created_at'])) {
            $order->forceFill(['created_at' => $overrides['created_at']])->save();
        }

        return [$user, $order];
    }

    private array $statusResponse = [];

    private bool $statusFaked = false;

    private function fakeStatus(array $response): void
    {
        $this->statusResponse = $response + ['charge' => '1', 'currency' => 'XAF'];
        if (! $this->statusFaked) {
            $this->statusFaked = true;
            Http::fake(fn () => Http::response($this->statusResponse));
        }
    }

    private function refunded(User $user): float
    {
        return (float) WalletTransaction::where('user_id', $user->id)->where('type', WalletTransaction::TYPE_REFUND)->sum('amount');
    }
}
