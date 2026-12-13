<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WalletReversalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'fapshi.enabled' => true,
            'fapshi.base_url' => 'https://fapshi.test',
            'fapshi.api_user' => 'collect-user',
            'fapshi.api_key' => 'collect-key',
            'fapshi.payout_api_user' => 'payout-user',
            'fapshi.payout_api_key' => 'payout-key',
        ]);
    }

    private function customerWithBalance(int $balance): User
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Wallet::create(['user_id' => $customer->id, 'balance' => $balance, 'currency' => 'XAF']);

        return $customer;
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
    }

    private function reverse(User $admin, User $customer, array $overrides = [])
    {
        return $this->actingAs($admin)->post(route('admin.reversals.store', $customer), array_merge([
            'amount' => 3000,
            'phone' => '+237 670 000 000',
            'medium' => 'mobile money',
            'confirm' => '1',
        ], $overrides));
    }

    public function test_customer_cannot_reverse_wallet_money(): void
    {
        Http::fake();
        $customer = $this->customerWithBalance(5000);

        $this->actingAs($customer)->get(route('admin.reversals.create', $customer))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.reversals.store', $customer), ['amount' => 1000, 'phone' => '670000000', 'medium' => 'mobile money', 'confirm' => '1'])->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame(5000.0, (float) $customer->wallet->fresh()->balance);
    }

    public function test_admin_reversal_debits_wallet_and_sends_payout_then_confirms(): void
    {
        Http::fake([
            'https://fapshi.test/payout' => Http::response(['message' => 'Accepted', 'transId' => 'PAYOUT1', 'dateInitiated' => '2026-12-12'], 200),
            'https://fapshi.test/payment-status/PAYOUT1' => Http::response(['transId' => 'PAYOUT1', 'status' => 'SUCCESSFUL', 'amount' => 3000], 200),
        ]);
        $customer = $this->customerWithBalance(5000);

        $this->reverse($this->admin(), $customer)->assertRedirect(route('admin.reversals.index'));

        Http::assertSent(fn ($request) => $request->url() === 'https://fapshi.test/payout'
            && $request['amount'] === 3000
            && $request['phone'] === '670000000'
            && $request['medium'] === 'mobile money'
            && $request->header('apiuser')[0] === 'payout-user');

        $this->assertSame(2000.0, (float) $customer->wallet->fresh()->balance);
        $tx = WalletTransaction::where('type', WalletTransaction::TYPE_REVERSAL)->sole();
        $this->assertSame('processing', $tx->status);
        $this->assertSame('PAYOUT1', $tx->metadata['trans_id']);

        $this->artisan('payments:sync-fapshi')->assertSuccessful();
        $this->assertSame('completed', $tx->fresh()->status);
        $this->assertSame(2000.0, (float) $customer->wallet->fresh()->balance);
    }

    public function test_rejected_payout_returns_money_to_wallet(): void
    {
        Http::fake(['https://fapshi.test/payout' => Http::response(['message' => 'Insufficient payout balance'], 400)]);
        $customer = $this->customerWithBalance(5000);

        $this->reverse($this->admin(), $customer)->assertSessionHas('error');

        $this->assertSame(5000.0, (float) $customer->wallet->fresh()->balance);
        $this->assertSame('failed', WalletTransaction::where('type', WalletTransaction::TYPE_REVERSAL)->sole()->status);
    }

    public function test_failed_payout_status_returns_money_only_once(): void
    {
        Http::fake([
            'https://fapshi.test/payout' => Http::response(['transId' => 'PAYOUT2'], 200),
            'https://fapshi.test/payment-status/PAYOUT2' => Http::response(['transId' => 'PAYOUT2', 'status' => 'FAILED'], 200),
        ]);
        $customer = $this->customerWithBalance(5000);
        $this->reverse($this->admin(), $customer);

        $this->artisan('payments:sync-fapshi')->assertSuccessful();
        $this->artisan('payments:sync-fapshi')->assertSuccessful();

        $this->assertSame(5000.0, (float) $customer->wallet->fresh()->balance);
        $this->assertSame(1, WalletTransaction::where('type', WalletTransaction::TYPE_REFUND)->count());
    }

    public function test_amount_above_wallet_balance_is_rejected_before_payout(): void
    {
        Http::fake();
        $customer = $this->customerWithBalance(2000);

        $this->reverse($this->admin(), $customer, ['amount' => 2500])->assertSessionHasErrors('amount');

        Http::assertNothingSent();
        $this->assertSame(2000.0, (float) $customer->wallet->fresh()->balance);
    }

    public function test_unanswered_payout_waits_for_admin_and_can_be_returned(): void
    {
        Http::fake(['https://fapshi.test/payout' => fn () => throw new ConnectionException('timeout')]);
        $customer = $this->customerWithBalance(5000);
        $admin = $this->admin();

        $this->reverse($admin, $customer);
        $tx = WalletTransaction::where('type', WalletTransaction::TYPE_REVERSAL)->sole();
        $this->assertSame('unconfirmed', $tx->status);
        $this->assertSame(2000.0, (float) $customer->wallet->fresh()->balance);

        $this->actingAs($admin)->post(route('admin.reversals.resolve', $tx), ['outcome' => 'return'])->assertSessionHas('status');

        $this->assertSame('failed', $tx->fresh()->status);
        $this->assertSame(5000.0, (float) $customer->wallet->fresh()->balance);
    }

    public function test_admin_pages_render(): void
    {
        $customer = $this->customerWithBalance(5000);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.reversals.create', $customer))->assertOk()->assertSee('Send to MoMo');
        $this->actingAs($admin)->get(route('admin.reversals.index'))->assertOk()->assertSee('Reversals');
        $this->actingAs($admin)->get(route('admin.customers.index'))->assertOk()->assertSee('Reverse to MoMo');
    }
}
