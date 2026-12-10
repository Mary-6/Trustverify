<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use App\Services\SupplierFulfillmentService;
use App\Services\WalletService;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VerificationRefundTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_herosms_number_is_shown_to_customer(): void
    {
        $this->configureHeroSms();
        Http::fake(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/activations')
            ? Http::response(['data' => ['id' => 555, 'phone' => 14245793296, 'status' => 4, 'expiredAt' => now()->addMinutes(20)->toISOString()]])
            : Http::response(['title' => 'STATUS_WAIT_CODE'], 400));

        [$user, $order] = $this->placeOrder();

        $this->assertSame(Order::STATUS_SUBMITTED, $order->fresh()->status);
        $this->actingAs($user)->getJson(route('dashboard.verification.orders.status', $order))
            ->assertOk()
            ->assertJsonPath('number', '+14245793296')
            ->assertJsonPath('terminal', false);
        $this->assertEquals(500, (float) app(WalletService::class)->walletFor($user)->fresh()->balance);
    }

    public function test_customer_is_refunded_when_no_number_is_available(): void
    {
        $this->configureHeroSms();
        Http::fake(fn () => Http::response(['title' => 'NO_NUMBERS', 'details' => 'No numbers'], 409));

        [$user, $order] = $this->placeOrder();

        $this->assertSame(Order::STATUS_REFUNDED, $order->fresh()->status);
        $this->assertEquals(1000, (float) app(WalletService::class)->walletFor($user)->fresh()->balance);
        $this->assertSame(1, WalletTransaction::where('type', WalletTransaction::TYPE_REFUND)->count());
    }

    public function test_customer_is_refunded_and_number_cancelled_when_code_does_not_arrive(): void
    {
        $this->configureHeroSms();
        Http::fake(function ($request) {
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/activations')) {
                return Http::response(['data' => ['id' => 777, 'phone' => '+15550001111', 'expiredAt' => now()->addMinutes(20)->toISOString()]]);
            }
            if (str_contains($request->url(), 'handler_api.php')) {
                return Http::response('ACCESS_CANCEL');
            }

            return Http::response(['title' => 'STATUS_WAIT_CODE'], 400);
        });

        [$user, $order] = $this->placeOrder();
        $this->travel(21)->minutes();

        app(SupplierFulfillmentService::class)->syncStatus($order->fresh('product'));
        app(SupplierFulfillmentService::class)->syncStatus($order->fresh('product'));

        $this->assertSame(Order::STATUS_REFUNDED, $order->fresh()->status);
        $this->assertEquals(1000, (float) app(WalletService::class)->walletFor($user)->fresh()->balance);
        $this->assertSame(1, WalletTransaction::where('type', WalletTransaction::TYPE_REFUND)->count());
        Http::assertSent(fn ($request) => str_contains($request->url(), 'action=setStatus') && str_contains($request->url(), 'status=8'));
    }

    public function test_received_code_completes_order_without_refund(): void
    {
        $this->configureHeroSms();
        Http::fake(function ($request) {
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/activations')) {
                return Http::response(['data' => ['id' => 888, 'phone' => '+15550002222', 'expiredAt' => now()->addMinutes(20)->toISOString()]]);
            }
            if (str_ends_with($request->url(), '/otp/last')) {
                return Http::response(['data' => ['smsCode' => '123456', 'smsText' => 'Your code is 123456']]);
            }

            return Http::response(['data' => ['status' => 'FINISHED']]);
        });

        [$user, $order] = $this->placeOrder();
        $this->travel(21)->minutes();
        app(SupplierFulfillmentService::class)->syncStatus($order->fresh('product'));

        $this->assertSame(Order::STATUS_COMPLETED, $order->fresh()->status);
        $this->assertSame('123456', $order->fresh()->delivery_data['sms_code']);
        $this->assertEquals(500, (float) app(WalletService::class)->walletFor($user)->fresh()->balance);
    }

    private function placeOrder(): array
    {
        $user = User::factory()->create();
        app(WalletService::class)->credit($user, 1000, WalletTransaction::TYPE_DEPOSIT, ['idempotency_key' => 'deposit-'.$user->id]);

        $product = Product::create([
            'name' => 'Facebook SMS Verification – USA',
            'type' => 'virtual_number',
            'price' => 500,
            'supplier_cost' => 250,
            'currency' => 'XAF',
            'supplier' => 'herosms',
            'supplier_adapter' => 'herosms',
            'supplier_product_id' => 'fb:187',
            'meta' => ['app' => 'facebook', 'country' => 'US', 'herosms' => ['service' => 'fb', 'country_id' => '187']],
            'status' => 'active',
            'is_active' => true,
        ]);

        $order = app(OrderService::class)->place($user, $product, ['verification' => ['app' => 'facebook', 'country' => 'US']], 1, 'verify-'.$user->id);

        return [$user, $order];
    }

    private function configureHeroSms(): void
    {
        config()->set('herosms.enabled', true);
        config()->set('herosms.base_url', 'https://herosms.test/api/v1');
        config()->set('herosms.handler_url', 'https://herosms.test/stubs/handler_api.php');
        config()->set('herosms.api_key', 'hero-key');
    }
}
