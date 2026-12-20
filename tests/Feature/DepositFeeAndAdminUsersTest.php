<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\SettingsService;
use App\Support\DepositFees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DepositFeeAndAdminUsersTest extends TestCase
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
        ]);
    }

    public function test_default_fee_is_50_xaf_per_1000(): void
    {
        $this->assertSame(['amount' => 1000, 'fee' => 50, 'total' => 1050], array_slice(DepositFees::quote('mtn_momo', 1000), 0, 3));
        $this->assertSame(['amount' => 25000, 'fee' => 1250, 'total' => 26250], array_slice(DepositFees::quote('orange_money', 25000), 0, 3));
        $this->assertSame('5% of the deposit (50 XAF per 1,000)', DepositFees::describe(DepositFees::rule('mtn_momo')));
    }

    public function test_fee_quote_supports_percent_and_fixed(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('payments.fees', ['mtn_momo' => ['type' => 'percent', 'value' => 2.5], 'orange_money' => ['type' => 'fixed', 'value' => 150]], 'json', 'payments');

        $this->assertSame(['amount' => 1001, 'fee' => 26, 'total' => 1027], array_slice(DepositFees::quote('mtn_momo', 1001), 0, 3));
        $this->assertSame(['amount' => 5000, 'fee' => 150, 'total' => 5150], array_slice(DepositFees::quote('orange_money', 5000), 0, 3));
        $this->assertSame(0, DepositFees::quote('unknown', 5000)['fee']);
    }

    public function test_customer_pays_deposit_plus_fee_and_wallet_gets_deposit_once(): void
    {
        app(SettingsService::class)->set('payments.fees', ['mtn_momo' => ['type' => 'percent', 'value' => 2]], 'json', 'payments');
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard.wallet.index'))->assertOk()->assertSee('Transaction fee')->assertSee('Total to pay');

        Http::fake(['https://fapshi.test/initiate-pay' => Http::response(['link' => 'https://fapshi.test/pay/x', 'transId' => 'TRXFEE', 'dateInitiated' => '2026-12-17'])]);
        $this->actingAs($user)->post(route('dashboard.wallet.deposit'), ['amount' => 1000, 'method' => 'mtn_momo', 'idempotency_key' => 'fee-1'])
            ->assertRedirect('https://fapshi.test/pay/x');
        $this->actingAs($user)->post(route('dashboard.wallet.deposit'), ['amount' => 1000, 'method' => 'mtn_momo', 'idempotency_key' => 'fee-1'])
            ->assertRedirect('https://fapshi.test/pay/x');

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/initiate-pay') && $request['amount'] === 1020);
        $this->assertSame(1, Payment::count());
        $payment = Payment::first();
        $this->assertSame(['1000.00', '20.00', '1020.00', 'mtn_momo'], [(string) $payment->amount, (string) $payment->fee, (string) $payment->total_amount, $payment->method]);

        $verified = ['transId' => 'TRXFEE', 'status' => 'SUCCESSFUL', 'amount' => 1020, 'externalId' => $payment->payload['external_id'], 'userId' => 'u'.$user->id];
        Http::fake(['https://fapshi.test/payment-status/TRXFEE' => Http::response($verified)]);
        $this->postJson('/api/webhooks/fapshi', $verified, ['x-wh-secret' => 'webhook-secret'])->assertOk();
        $this->postJson('/api/webhooks/fapshi', $verified, ['x-wh-secret' => 'webhook-secret'])->assertOk();

        $this->assertSame(1000.0, (float) Wallet::where('user_id', $user->id)->first()->balance);
        $deposit = WalletTransaction::where('user_id', $user->id)->where('type', 'deposit')->sole();
        $this->assertSame(20.0, (float) $deposit->metadata['fee']);
        $this->assertSame(1020.0, (float) $deposit->metadata['total_paid']);

        $this->actingAs($user)->get(route('dashboard.wallet.index'))->assertOk()->assertSee('Fee paid')->assertSee('1,020');
    }

    public function test_payment_for_deposit_without_fee_is_not_credited(): void
    {
        $user = User::factory()->create();
        $payment = Payment::create([
            'user_id' => $user->id, 'amount' => 1000, 'fee' => 20, 'total_amount' => 1020, 'currency' => 'XAF', 'gateway' => 'fapshi', 'method' => 'mtn_momo',
            'reference' => 'TRXLOW', 'status' => Payment::STATUS_PENDING, 'idempotency_key' => 'fee-low', 'payload' => ['external_id' => 'FAP-LOW'],
        ]);
        $verified = ['transId' => 'TRXLOW', 'status' => 'SUCCESSFUL', 'amount' => 1000, 'externalId' => 'FAP-LOW'];
        Http::fake(['https://fapshi.test/payment-status/TRXLOW' => Http::response($verified)]);

        $this->postJson('/api/webhooks/fapshi', $verified, ['x-wh-secret' => 'webhook-secret']);

        $this->assertSame(Payment::STATUS_PENDING, $payment->refresh()->status);
        $this->assertSame(0, WalletTransaction::where('type', 'deposit')->count());
    }

    public function test_admin_can_configure_fees(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('Deposit transaction fees');

        $this->actingAs($admin)->patch(route('admin.settings.update'), [
            'site_name' => 'TrustVerifySMS', 'primary_currency' => 'XAF', 'min_deposit' => 1000, 'max_deposit' => 5000000,
            'fees' => ['mtn_momo' => ['type' => 'fixed', 'value' => 100], 'orange_money' => ['type' => 'percent', 'value' => 1.5]],
        ])->assertRedirect();

        $this->assertSame(['type' => 'fixed', 'value' => 100.0], DepositFees::rule('mtn_momo'));
        $this->assertSame(['type' => 'percent', 'value' => 1.5], DepositFees::rule('orange_money'));
    }

    public function test_admin_user_overview_counts_and_profile(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $active = User::factory()->create(['role' => User::ROLE_CUSTOMER, 'status' => 'active', 'last_login_at' => now(), 'name' => 'Active Ada']);
        $old = User::factory()->create(['role' => User::ROLE_CUSTOMER, 'status' => 'active', 'name' => 'Old Olu']);
        $old->forceFill(['created_at' => now()->subMonths(3)])->save();
        Wallet::create(['user_id' => $active->id, 'balance' => 4321, 'currency' => 'XAF']);

        $this->actingAs($active)->getJson(route('admin.customers.stats'))->assertForbidden();
        $stats = $this->actingAs($admin)->getJson(route('admin.customers.stats'))->assertOk()->json();
        $this->assertSame([2, 1, 1, 1], [$stats['total'], $stats['active'], $stats['inactive'], $stats['today']]);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Users overview')->assertSee('New this month');
        $this->actingAs($admin)->get(route('admin.customers.index', ['filter' => 'inactive']))->assertOk()->assertSee('Old Olu')->assertDontSee('Active Ada');
        $this->actingAs($admin)->get(route('admin.customers.index', ['q' => 'Ada']))->assertOk()->assertSee('Active Ada')->assertDontSee('Old Olu');
        $this->actingAs($admin)->get(route('admin.customers.show', $active))->assertOk()->assertSee('Active Ada')->assertSee('4,321')->assertSee('Order history');
        $this->actingAs($admin)->get(route('admin.customers.show', $admin))->assertNotFound();
    }

    public function test_login_records_last_login(): void
    {
        $user = User::factory()->create(['last_login_at' => null]);
        \Illuminate\Support\Facades\Auth::login($user);
        $this->assertNotNull($user->refresh()->last_login_at);
    }
}
