<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentAutomationAndTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'fapshi.enabled' => true,
            'fapshi.base_url' => 'https://fapshi.test',
            'fapshi.api_user' => 'api-user',
            'fapshi.api_key' => 'api-key',
            'fapshi.webhook_secret' => 'webhook-secret',
            'boostify237.base_url' => 'https://panel.test',
            'boostify237.endpoint' => '/api/v2',
            'boostify237.api_key' => 'boostify-key',
        ]);
    }

    public function test_successful_payment_is_credited_once_even_with_duplicate_callbacks(): void
    {
        [$user, $payment] = $this->pendingPayment();
        $this->fakeFapshiStatus('SUCCESSFUL');

        foreach (range(1, 3) as $_) {
            $this->postJson('/api/webhooks/fapshi', ['transId' => 'TRX1', 'status' => 'SUCCESSFUL'], ['x-wh-secret' => 'webhook-secret'])->assertOk();
        }
        $this->artisan('payments:sync-fapshi')->assertSuccessful();

        $this->assertSame(Payment::STATUS_SUCCESS, $payment->fresh()->status);
        $this->assertSame('1000.00', (string) Wallet::where('user_id', $user->id)->value('balance'));
        $this->assertSame(1, WalletTransaction::where('user_id', $user->id)->where('type', 'deposit')->count());
    }

    public function test_webhook_body_alone_never_credits_without_fapshi_confirmation(): void
    {
        [$user, $payment] = $this->pendingPayment();
        $this->fakeFapshiStatus('PENDING');

        $this->postJson('/api/webhooks/fapshi', ['transId' => 'TRX1', 'status' => 'SUCCESSFUL', 'amount' => 1050], ['x-wh-secret' => 'webhook-secret'])->assertOk();
        $this->postJson('/api/webhooks/fapshi', ['transId' => 'TRX1', 'status' => 'SUCCESSFUL'], ['x-wh-secret' => 'wrong'])->assertForbidden();
        $this->actingAs($user)->get(route('dashboard.wallet.index'))->assertOk();

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame(0, WalletTransaction::count());
    }

    public function test_failed_and_expired_payments_are_closed_without_credit(): void
    {
        [, $failed] = $this->pendingPayment('TRX1');
        [, $expired] = $this->pendingPayment('TRX2');
        Http::fake([
            'https://fapshi.test/payment-status/TRX1' => Http::response($this->fapshiTx('TRX1', 'FAILED')),
            'https://fapshi.test/payment-status/TRX2' => Http::response($this->fapshiTx('TRX2', 'EXPIRED')),
        ]);

        $this->artisan('payments:sync-fapshi')->assertSuccessful();

        $this->assertSame(Payment::STATUS_FAILED, $failed->fresh()->status);
        $this->assertSame(Payment::STATUS_EXPIRED, $expired->fresh()->status);
        $this->assertSame(0, WalletTransaction::count());
    }

    public function test_unpaid_link_older_than_a_day_is_expired_at_fapshi(): void
    {
        [, $payment] = $this->pendingPayment('TRX1', now()->subHours(30));
        Http::fake([
            'https://fapshi.test/expire-pay' => Http::response(['transId' => 'TRX1', 'status' => 'EXPIRED']),
            'https://fapshi.test/payment-status/TRX1' => Http::sequence()
                ->push($this->fapshiTx('TRX1', 'CREATED'))
                ->push($this->fapshiTx('TRX1', 'EXPIRED')),
        ]);

        $this->artisan('payments:sync-fapshi')->assertSuccessful();

        $this->assertSame(Payment::STATUS_EXPIRED, $payment->fresh()->status);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/expire-pay') && $request['transId'] === 'TRX1');
    }

    public function test_payment_completed_just_before_expiry_is_still_credited(): void
    {
        [$user, $payment] = $this->pendingPayment('TRX1', now()->subHours(30));
        Http::fake([
            'https://fapshi.test/expire-pay' => Http::response(['message' => 'already paid'], 400),
            'https://fapshi.test/payment-status/TRX1' => Http::sequence()
                ->push($this->fapshiTx('TRX1', 'PENDING'))
                ->push($this->fapshiTx('TRX1', 'SUCCESSFUL')),
        ]);

        $this->artisan('payments:sync-fapshi')->assertSuccessful();
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status, 'Unavailable expiry leaves the payment pending, never failed.');

        $this->artisan('payments:sync-fapshi')->assertSuccessful();
        $this->assertSame(Payment::STATUS_SUCCESS, $payment->fresh()->status);
        $this->assertSame(1, WalletTransaction::where('user_id', $user->id)->where('type', 'deposit')->count());
    }

    public function test_wallet_page_waits_and_balance_endpoint_reports_confirmation(): void
    {
        [$user, $payment] = $this->pendingPayment();
        Http::fake(['https://fapshi.test/payment-status/*' => Http::sequence()
            ->push($this->fapshiTx('TRX1', 'PENDING'))
            ->push($this->fapshiTx('TRX1', 'SUCCESSFUL'))]);

        $this->actingAs($user)->get(route('dashboard.wallet.index'))->assertOk()->assertSee('Waiting for payment confirmation')->assertSee('Pending');
        cache()->flush();

        $this->actingAs($user)->getJson(route('dashboard.wallet.balance'))
            ->assertOk()->assertJson(['credited' => 1, 'pending' => 0])
            ->assertSessionHas('status');

        $this->actingAs($user)->get(route('dashboard.wallet.index'))->assertOk()->assertSee('Successful')->assertDontSee('Waiting for payment confirmation');
    }

    public function test_admin_payment_page_is_read_only(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        [, $payment] = $this->pendingPayment();

        $this->assertFalse(Route::has('admin.payments.verify'));
        $this->assertFalse(Route::has('admin.payments.reject'));
        $this->actingAs($admin)->get(route('admin.payments.index'))->assertOk()
            ->assertSee('Read-only')->assertSee('TRX1')->assertDontSee('Sync Fapshi')->assertDontSee('Reject');
        $this->actingAs($admin)->post('/admin/payments/'.$payment->id.'/verify')->assertNotFound();
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
    }

    public function test_customer_tracking_hides_supplier_details(): void
    {
        [$user, $order] = $this->smmOrder([
            'status' => Order::STATUS_IN_PROGRESS, 'supplier_status' => 'In progress', 'supplier_reference' => '987654321',
            'delivery_data' => ['start_count' => 120, 'remains' => 40, 'charge' => '1.234', 'raw' => ['provider' => 'boostify237']],
            'last_synced_at' => now(),
        ]);

        $json = $this->actingAs($user)->getJson(route('dashboard.orders.status', $order))->assertOk()
            ->assertJsonMissingPath('supplier_status')->assertJsonMissingPath('progress.charge')
            ->assertJsonPath('status_label', 'In progress')->assertJsonPath('progress.delivered', 60);
        $page = $this->actingAs($user)->get(route('dashboard.orders.show', $order))->assertOk();

        foreach ([$json->getContent(), $page->getContent()] as $content) {
            $this->assertStringNotContainsString('987654321', $content);
            $this->assertStringNotContainsStringIgnoringCase('boostify', $content);
            $this->assertStringNotContainsStringIgnoringCase('supplier', $content);
        }
        $page->assertSee('Live order tracking')->assertSee($order->order_number)->assertSee('https://www.tiktok.com/@example')
            ->assertSee('60%', false)->assertSee('Last updated');
        $this->assertStringContainsString('Live order tracking', $json->json('html'));
    }

    public function test_each_order_status_shows_customer_friendly_label(): void
    {
        $labels = [
            Order::STATUS_SUBMITTED => 'Pending', Order::STATUS_PROCESSING => 'Processing', Order::STATUS_IN_PROGRESS => 'In progress',
            Order::STATUS_PARTIAL => 'Partially completed', Order::STATUS_COMPLETED => 'Completed', Order::STATUS_FAILED => 'Failed',
            Order::STATUS_CANCELLED => 'Cancelled', Order::STATUS_REFUNDED => 'Refunded',
        ];

        foreach ($labels as $status => $label) {
            [$user, $order] = $this->smmOrder(['status' => $status, 'last_synced_at' => now()]);
            $this->actingAs($user)->get(route('dashboard.orders.show', $order))->assertOk()->assertSee($label);
        }
    }

    public function test_temporary_supplier_outage_never_refunds_or_changes_status(): void
    {
        [$user, $order] = $this->smmOrder(['status' => Order::STATUS_IN_PROGRESS, 'created_at' => now()->subDays(2)]);
        Http::fake(['panel.test/*' => Http::response('Server Error', 500)]);

        $this->artisan('orders:sync-supplier-status')->assertSuccessful();
        $this->artisan('orders:sync-supplier-status')->assertSuccessful();

        $order->refresh();
        $this->assertSame(Order::STATUS_IN_PROGRESS, $order->status);
        $this->assertNotNull($order->sync_error);
        $this->assertSame(0, WalletTransaction::where('user_id', $user->id)->where('type', WalletTransaction::TYPE_REFUND)->count());
        $this->actingAs($user)->get(route('dashboard.orders.show', $order))->assertOk()->assertSee('Tracking data is temporarily delayed');
    }

    public function test_admin_monitor_separates_refunded_and_shows_last_successful_sync(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $this->smmOrder(['status' => Order::STATUS_REFUNDED]);
        $this->smmOrder(['status' => Order::STATUS_CANCELLED]);
        [, $synced] = $this->smmOrder(['status' => Order::STATUS_PROCESSING, 'last_synced_at' => now()->subMinute()]);

        $this->actingAs($admin)->get(route('admin.smm-orders.index'))->assertOk()
            ->assertSee('Refunded')->assertSee('Cancelled')->assertDontSee('Cancelled / refunded')
            ->assertSee('Last successful supplier status update')->assertSee($synced->supplier_reference);
        $this->actingAs($admin)->get(route('admin.smm-orders.index', ['view' => 'refunded']))->assertOk();
    }

    private function pendingPayment(string $transId = 'TRX1', $createdAt = null): array
    {
        $user = User::factory()->create();
        $payment = Payment::create([
            'user_id' => $user->id, 'amount' => 1000, 'fee' => 50, 'total_amount' => 1050, 'currency' => 'XAF', 'gateway' => 'fapshi', 'method' => 'mtn_momo',
            'reference' => $transId, 'status' => Payment::STATUS_PENDING, 'idempotency_key' => 'pay-'.$transId,
            'payload' => ['external_id' => 'EXT-'.$transId],
        ]);
        if ($createdAt) {
            $payment->forceFill(['created_at' => $createdAt])->save();
        }

        return [$user, $payment];
    }

    private function fapshiTx(string $transId, string $status): array
    {
        return ['transId' => $transId, 'status' => $status, 'amount' => 1050, 'externalId' => 'EXT-'.$transId];
    }

    private function fakeFapshiStatus(string $status): void
    {
        Http::fake(['https://fapshi.test/payment-status/*' => Http::response($this->fapshiTx('TRX1', $status))]);
    }

    private function smmOrder(array $overrides = []): array
    {
        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Wallet::firstOrCreate(['user_id' => $user->id], ['balance' => 0, 'currency' => 'XAF']);
        $product = Product::create([
            'name' => 'TikTok Followers', 'type' => 'smm_service', 'price' => 10000, 'supplier_cost' => 6000,
            'currency' => 'XAF', 'supplier' => 'boostify237', 'supplier_adapter' => 'boostify237',
            'supplier_product_id' => '123', 'status' => 'active', 'is_active' => true,
        ]);
        $order = Order::create(array_merge([
            'order_number' => 'TVS-S-'.Str::upper(Str::random(8)), 'user_id' => $user->id, 'product_id' => $product->id,
            'type' => 'smm_service', 'product_name' => $product->name, 'quantity' => 100, 'unit_price' => 10000,
            'total_price' => 1000, 'supplier_cost' => 6000, 'currency' => 'XAF', 'status' => Order::STATUS_SUBMITTED,
            'supplier_reference' => (string) random_int(100000, 999999), 'idempotency_key' => 'order-'.Str::random(12),
            'payload' => ['link' => 'https://www.tiktok.com/@example'], 'delivery_data' => [], 'paid_at' => now(), 'submitted_at' => now(),
        ], array_diff_key($overrides, ['created_at' => true])));
        if (isset($overrides['created_at'])) {
            $order->forceFill(['created_at' => $overrides['created_at']])->save();
        }

        return [$user, $order];
    }
}
