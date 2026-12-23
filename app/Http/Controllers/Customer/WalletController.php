<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payments\FapshiGateway;
use App\Services\Payments\FapshiPaymentConfirmer;
use App\Services\SettingsService;
use App\Services\WalletService;
use App\Support\DepositFees;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class WalletController extends Controller
{
    public function index(Request $request, WalletService $wallets, FapshiPaymentConfirmer $confirmer)
    {
        $user = $request->user();
        $credited = $confirmer->syncPending($user, 7, 5)[FapshiPaymentConfirmer::CREDITED] ?? 0;
        $wallet = $wallets->walletFor($user)->refresh();

        if ($credited > 0) {
            session()->now('status', 'Your Fapshi deposit was confirmed and added to your balance.');
        }

        return view('customer.wallet.index', [
            'wallet' => $wallet,
            'transactions' => $user->walletTransactions()->latest()->paginate(20),
            'payments' => $user->payments()->latest()->paginate(10, ['*'], 'payments_page'),
            'paymentMethods' => $this->paymentMethodOptions(),
            'returnTo' => $this->safeReturnTo($request->query('return_to')),
            'depositKey' => (string) Str::uuid(),
            'minDeposit' => $this->minimumDeposit(),
            'maxDeposit' => $this->maximumDeposit(),
            'depositFees' => collect($this->enabledPaymentMethods())->mapWithKeys(fn ($method) => [$method => DepositFees::rule($method)])->all(),
        ]);
    }

    public function balance(Request $request, WalletService $wallets, FapshiPaymentConfirmer $confirmer)
    {
        $credited = 0;
        if (Cache::add('fapshi-sync-user-'.$request->user()->id, true, now()->addSeconds(8))) {
            $credited = (int) ($confirmer->syncPending($request->user(), 7, 5)[FapshiPaymentConfirmer::CREDITED] ?? 0);
        }

        if ($credited > 0) {
            $request->session()->flash('status', 'Payment confirmed by Fapshi. Your deposit has been added to your wallet.');
        }

        $wallet = $wallets->walletFor($request->user())->refresh();
        $amount = number_format((float) $wallet->balance, 0);
        $currency = $wallet->currency ?: 'XAF';

        return response()->json([
            'balance' => $wallet->balance,
            'currency' => $currency,
            'formatted' => $amount.' '.$currency,
            'credited' => $credited,
            'pending' => $request->user()->payments()->where('status', \App\Models\Payment::STATUS_PENDING)
                ->where('created_at', '>=', now()->subDay())->count(),
        ])->header('Cache-Control', 'no-store');
    }

    public function deposit(Request $request, FapshiGateway $fapshi)
    {
        $minDeposit = $this->minimumDeposit();
        $maxDeposit = $this->maximumDeposit();
        $minMessage = 'The minimum deposit amount is '.number_format($minDeposit).' XAF.';
        $maxMessage = 'The maximum deposit amount is '.number_format($maxDeposit).' XAF.';
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:'.$minDeposit, 'max:'.$maxDeposit],
            'method' => ['required', 'string', Rule::in($this->enabledPaymentMethods())],
            'return_to' => ['nullable', 'string', 'max:2048'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
        ], [
            'amount.min' => $minMessage,
            'amount.required' => $minMessage,
            'amount.max' => $maxMessage,
        ]);

        $user = $request->user();
        $wallet = app(WalletService::class)->walletFor($user);
        $amount = (int) $data['amount'];
        $method = $data['method'];
        $returnTo = $this->safeReturnTo($data['return_to'] ?? null);
        $useFapshi = $fapshi->isConfigured();
        $quote = DepositFees::quote($method, $amount);
        $idempotencyKey = 'deposit-'.$user->id.'-'.($data['idempotency_key'] ?: (string) Str::uuid());

        $existing = Payment::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            $link = $existing->payload['link'] ?? null;
            if ($useFapshi && $existing->status === Payment::STATUS_PENDING && is_string($link) && $link !== '') {
                return redirect()->away($link);
            }

            return back()->with('status', 'Deposit request already submitted.');
        }

        if (! $useFapshi) {
            return back()->with('error', 'Deposits are temporarily unavailable. Please try again later.')->withInput();
        }

        if ($useFapshi) {
            $externalId = 'FAP-'.strtoupper(Str::random(10));
            $fapshiUserId = 'u'.$user->id;

            try {
                $result = $fapshi->initiatePay(
                    $quote['total'],
                    $fapshiUserId,
                    $externalId,
                    $user->email,
                    $this->walletUrl($returnTo),
                    'Wallet deposit'
                );
            } catch (Throwable $exception) {
                return back()->with('error', 'Fapshi payment could not be started: '.$exception->getMessage())->withInput();
            }

            Payment::create([
                'user_id' => $user->id,
                'wallet_id' => $wallet->id,
                'amount' => $amount,
                'fee' => $quote['fee'],
                'total_amount' => $quote['total'],
                'currency' => $wallet->currency ?: 'XAF',
                'gateway' => 'fapshi',
                'method' => $method,
                'reference' => $result['transId'],
                'status' => Payment::STATUS_PENDING,
                'idempotency_key' => $idempotencyKey,
                'payload' => [
                    'external_id' => $externalId,
                    'fapshi_user_id' => $fapshiUserId,
                    'link' => $result['link'],
                    'return_to' => $returnTo,
                    'initiated_at' => $result['dateInitiated'] ?? null,
                    'fee_rule' => ['type' => $quote['type'], 'value' => $quote['value']],
                ],
            ]);

            return redirect()->away($result['link']);
        }

    }

    private function safeReturnTo(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '' || strlen($value) > 2048 || ! str_starts_with($value, '/') || str_starts_with($value, '//') || str_contains($value, '://') || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            return null;
        }

        return $value;
    }

    private function walletUrl(?string $returnTo): string
    {
        return $returnTo
            ? route('dashboard.wallet.index', ['return_to' => $returnTo])
            : route('dashboard.wallet.index');
    }

    public static function minimumDeposit(): int
    {
        return max(1, (int) app(SettingsService::class)->get('payments.min_deposit', 1000));
    }

    public static function maximumDeposit(): int
    {
        return max(self::minimumDeposit(), (int) app(SettingsService::class)->get('payments.max_deposit', 5000000));
    }

    private function enabledPaymentMethods(): array
    {
        return ['mtn_momo'];
    }

    private function paymentMethodOptions(): array
    {
        if (! app(FapshiGateway::class)->isConfigured()) {
            return [];
        }

        $labels = [
            'mtn_momo' => 'MTN Mobile Money',
            'orange_money' => 'Orange Money',
            'card' => 'International card',
            'bank_transfer' => 'Bank transfer',
            'crypto' => 'Crypto',
            'paypal' => 'PayPal',
            'other' => 'Other payment method',
        ];

        return collect($this->enabledPaymentMethods())
            ->map(fn (string $method) => ['value' => $method, 'label' => $labels[$method] ?? str_replace('_', ' ', $method)])
            ->values()
            ->all();
    }
}
