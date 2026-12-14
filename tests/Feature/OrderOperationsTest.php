<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\SupplierLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_request_refill_for_eligible_completed_smm_order(): void
    {
        $this->configureBoostify();
        $user = User::factory()->create();
        $order = $this->order($this->product(), $user, Order::STATUS_COMPLETED);

        Http::fake(function ($request) {
            $data = $request->data();

            if (($data['action'] ?? null) === 'refill') {
                return Http::response(['order' => 23501, 'refill' => 777]);
            }

            return Http::response([], 404);
        });

        $this->actingAs($user)
            ->post(route('dashboard.orders.refill', $order))
            ->assertRedirect();

        $order->refresh();
        $this->assertSame('777', (string) ($order->delivery_data['refill_id'] ?? ''));
        $this->assertNotEmpty($order->delivery_data['refill_requested_at'] ?? null);
        $this->assertTrue(SupplierLog::where('action', 'order.refill')->exists());
        $this->assertGreaterThan(0, $user->notifications()->count());
    }

    public function test_boostify237_orders_are_never_sent_a_cancel_request(): void
    {
        $this->configureBoostify();
        $user = User::factory()->create();
        $order = $this->order($this->product(), $user, Order::STATUS_PROCESSING);

        Http::fake();

        $this->actingAs($user)
            ->post(route('dashboard.orders.cancel', $order))
            ->assertRedirect();

        Http::assertNotSent(fn ($request) => ($request->data()['action'] ?? null) === 'cancel');
        $this->assertEmpty($order->refresh()->delivery_data['cancel_requested_at'] ?? null);
    }

    public function test_order_detail_shows_progress_back_button_and_eligible_actions(): void
    {
        $this->configureBoostify();
        $user = User::factory()->create();
        $order = $this->order($this->product(), $user, Order::STATUS_COMPLETED);
        $order->forceFill([
            'quantity' => 100,
            'delivery_data' => [
                'start_count' => '5000',
                'remains' => '40',
                'charge' => '0.5',
                'currency' => 'USD',
            ],
        ])->save();

        $this->actingAs($user)
            ->get(route('dashboard.orders.show', $order))
            ->assertOk()
            ->assertSee('←', false)
            ->assertSee('My Orders')
            ->assertSee('Delivery progress')
            ->assertSee('Start count')
            ->assertSee('Remaining')
            ->assertSee('60%', false)
            ->assertSee('Request refill')
            ->assertDontSee('Request cancellation');
    }

    public function test_order_actions_are_owner_only(): void
    {
        $this->configureBoostify();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $order = $this->order($this->product(), $owner, Order::STATUS_COMPLETED);

        Http::fake();

        $this->actingAs($other)
            ->post(route('dashboard.orders.refill', $order))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_order_tracker_ticks_finished_steps_and_marks_current_step(): void
    {
        $this->configureBoostify();
        $user = User::factory()->create();
        $order = $this->order($this->product(), $user, Order::STATUS_SUBMITTED);

        Http::fake(['*' => Http::response(['status' => 'In progress', 'remains' => '60', 'start_count' => '10'])]);

        $this->actingAs($user)
            ->get(route('dashboard.orders.show', $order))
            ->assertOk()
            ->assertSee('Order tracking')
            ->assertSee('data-step="placed" data-state="done"', false)
            ->assertSee('data-step="pending" data-state="done"', false)
            ->assertSee('data-step="processing" data-state="done"', false)
            ->assertSee('data-step="in_progress" data-state="current"', false)
            ->assertSee('data-step="completed" data-state="upcoming"', false)
            ->assertSee('40 of 100 delivered.')
            ->assertSee('Updates automatically');
    }

    public function test_order_tracker_shows_failed_step_and_refund(): void
    {
        $user = User::factory()->create();
        $order = $this->order($this->product(), $user, Order::STATUS_FAILED);
        app(\App\Services\WalletService::class)->credit($user, 1000, \App\Models\WalletTransaction::TYPE_REFUND, [
            'idempotency_key' => 'refund-'.$order->idempotency_key,
            'reference' => $order->order_number,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard.orders.show', $order))
            ->assertOk()
            ->assertSee('data-step="processing" data-state="done"', false)
            ->assertSee('data-step="in_progress" data-state="failed"', false)
            ->assertSee('Failed')
            ->assertSee('data-step="refunded" data-state="done"', false)
            ->assertSee('1,000 XAF returned to your wallet.')
            ->assertDontSee('data-step="completed"', false)
            ->assertDontSee('Updates automatically');
    }

    public function test_order_tracker_follows_supplier_pending_and_processing_steps(): void
    {
        $user = User::factory()->create();
        $order = $this->order($this->product(), $user, Order::STATUS_SUBMITTED);
        $operations = app(\App\Services\OrderOperationsService::class);

        $order->forceFill(['supplier_status' => 'Pending'])->save();
        $this->assertSame(['done', 'current', 'upcoming', 'upcoming', 'upcoming'], array_column($operations->tracker($order), 'state'));
        $this->assertSame(['Placed', 'Pending', 'Processing', 'In progress', 'Completed'], array_column($operations->tracker($order), 'label'));

        $order->forceFill(['supplier_status' => 'Processing'])->save();
        $this->assertSame(['done', 'done', 'current', 'upcoming', 'upcoming'], array_column($operations->tracker($order), 'state'));

        $order->forceFill(['status' => Order::STATUS_COMPLETED, 'supplier_status' => 'Completed', 'completed_at' => now()])->save();
        $this->assertSame(['done', 'done', 'done', 'done', 'done'], array_column($operations->tracker($order), 'state'));
    }

    private function configureBoostify(): void
    {
        config()->set('boostify237.base_url', 'https://panel.test');
        config()->set('boostify237.endpoint', '/api/v2');
        config()->set('boostify237.api_key', 'boostify-key');
    }

    private function product(): Product
    {
        return Product::create([
            'name' => 'Instagram Followers Operations Test',
            'type' => 'smm_service',
            'summary' => 'General Instagram followers.',
            'price' => 100,
            'currency' => 'XAF',
            'supplier' => 'boostify237',
            'supplier_adapter' => 'boostify237',
            'supplier_product_id' => '123',
            'meta' => [
                'supplier_category' => 'Instagram Services [WORLD]',
                'refill' => true,
                'cancel' => true,
            ],
            'status' => 'active',
            'is_active' => true,
        ]);
    }

    private function order(Product $product, User $user, string $status): Order
    {
        return Order::create([
            'order_number' => 'TVS-OPS-'.Str::random(8),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'type' => 'smm_service',
            'product_name' => $product->name,
            'quantity' => 100,
            'unit_price' => 10,
            'total_price' => 1000,
            'currency' => 'XAF',
            'status' => $status,
            'supplier_reference' => '23501',
            'supplier_status' => 'In progress',
            'idempotency_key' => 'order-'.Str::random(12),
            'payload' => ['link' => 'https://instagram.com/example'],
            'delivery_data' => [],
            'paid_at' => now(),
            'submitted_at' => now(),
        ]);
    }
}
