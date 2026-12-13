<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Payments\FapshiGateway;
use App\Services\Payments\WalletReversalService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class WalletReversalController extends Controller
{
    public function index(FapshiGateway $fapshi)
    {
        return view('admin.reversals.index', [
            'reversals' => WalletTransaction::with('user')
                ->where('type', WalletTransaction::TYPE_REVERSAL)
                ->latest()
                ->paginate(30),
            'payoutReady' => $fapshi->payoutConfigured(),
        ]);
    }

    public function create(User $user, WalletService $wallets, FapshiGateway $fapshi)
    {
        abort_unless($user->role === User::ROLE_CUSTOMER, 404);

        $lastPhone = Payment::where('user_id', $user->id)->where('gateway', 'fapshi')->latest()->get()
            ->map(fn (Payment $payment) => $payment->payload['phone'] ?? null)
            ->first(fn ($phone) => filled($phone));

        return view('admin.reversals.create', [
            'customer' => $user,
            'wallet' => $wallets->walletFor($user),
            'defaultPhone' => $lastPhone ?: $user->phone,
            'mediums' => WalletReversalService::MEDIUMS,
            'payoutReady' => $fapshi->payoutConfigured(),
            'minAmount' => WalletReversalService::MIN_AMOUNT,
            'maxAmount' => WalletReversalService::MAX_AMOUNT,
        ]);
    }

    public function store(Request $request, User $user, WalletService $wallets, WalletReversalService $reversals)
    {
        abort_unless($user->role === User::ROLE_CUSTOMER, 404);

        $balance = (int) floor((float) $wallets->walletFor($user)->balance);
        $max = min(WalletReversalService::MAX_AMOUNT, $balance);

        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:'.WalletReversalService::MIN_AMOUNT, 'max:'.$max],
            'phone' => ['required', 'string', function ($attribute, $value, $fail) {
                if (! preg_match('/^6\d{8}$/', WalletReversalService::normalizePhone((string) $value))) {
                    $fail('Enter a valid Cameroon MoMo number, e.g. 670000000.');
                }
            }],
            'medium' => ['required', Rule::in(array_keys(WalletReversalService::MEDIUMS))],
            'reason' => ['nullable', 'string', 'max:255'],
            'confirm' => ['accepted'],
        ], [
            'amount.max' => $balance < WalletReversalService::MIN_AMOUNT
                ? 'The customer wallet balance is too low to reverse.'
                : 'The amount cannot be more than '.number_format($max).' XAF.',
            'confirm.accepted' => 'Confirm that you want to send this money to the customer.',
        ]);

        try {
            $transaction = $reversals->reverse($user, (int) $data['amount'], $data['phone'], $data['medium'], $request->user(), $data['reason'] ?? null);
        } catch (Throwable $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $message = match ($transaction->status) {
            WalletReversalService::STATUS_FAILED => ['error', 'Fapshi rejected the payout: '.($transaction->metadata['error'] ?? 'unknown error').' The money was returned to the customer wallet.'],
            WalletReversalService::STATUS_UNCONFIRMED => ['error', 'Fapshi did not answer. Check the Fapshi dashboard, then mark this reversal as sent or return it to the wallet.'],
            default => ['status', number_format((int) $data['amount']).' XAF is being sent to '.$transaction->metadata['phone'].'.'],
        };

        return redirect()->route('admin.reversals.index')->with($message[0], $message[1]);
    }

    public function check(WalletTransaction $transaction, WalletReversalService $reversals)
    {
        abort_unless($transaction->type === WalletTransaction::TYPE_REVERSAL, 404);

        try {
            $status = $reversals->checkStatus($transaction);
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('status', 'Reversal status: '.$status.'.');
    }

    public function resolve(Request $request, WalletTransaction $transaction, WalletReversalService $reversals)
    {
        abort_unless($transaction->type === WalletTransaction::TYPE_REVERSAL, 404);
        $data = $request->validate(['outcome' => ['required', Rule::in(['sent', 'return'])]]);

        try {
            $reversals->resolveUnconfirmed($transaction, $data['outcome'] === 'sent', $request->user());
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('status', $data['outcome'] === 'sent' ? 'Reversal marked as sent.' : 'Money returned to the customer wallet.');
    }
}
