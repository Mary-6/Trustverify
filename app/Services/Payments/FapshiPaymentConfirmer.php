<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\User;
use App\Services\ReferralService;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Throwable;

class FapshiPaymentConfirmer
{
    public const CREDITED = 'credited';
    public const ALREADY_CREDITED = 'already_credited';
    public const FAILED = 'failed';
    public const PENDING = 'pending';
    public const MISMATCH = 'mismatch';
    public const UNAVAILABLE = 'unavailable';
    public const EXPIRED = 'expired';

    /** Unpaid Fapshi links older than this are closed so a late payment can never arrive unnoticed. */
    public const EXPIRE_AFTER_HOURS = 24;

    public function __construct(
        private FapshiGateway $fapshi,
        private WalletService $wallets,
        private ReferralService $referrals,
        private DepositAlert $depositAlert,
    ) {}

    public function confirm(Payment $payment, ?array $verified = null, ?int $actorId = null, bool $allowExpire = true): string
    {
        if ($payment->gateway !== 'fapshi' || ! $payment->reference) {
            return self::UNAVAILABLE;
        }

        if ($payment->status === Payment::STATUS_SUCCESS) {
            return self::ALREADY_CREDITED;
        }

        if ($payment->status !== Payment::STATUS_PENDING) {
            return self::FAILED;
        }

        if ($verified === null) {
            try {
                $verified = $this->fapshi->paymentStatus($payment->reference);
            } catch (Throwable) {
                return self::UNAVAILABLE;
            }
        }

        $status = strtoupper((string) ($verified['status'] ?? ''));

        if ($status === 'EXPIRED') {
            $this->close($payment, Payment::STATUS_EXPIRED, $verified);

            return self::EXPIRED;
        }

        if ($status === 'FAILED') {
            $this->close($payment, Payment::STATUS_FAILED, $verified);

            return self::FAILED;
        }

        if ($status !== 'SUCCESSFUL') {
            if ($allowExpire && $payment->created_at?->lt(now()->subHours(self::EXPIRE_AFTER_HOURS))) {
                try {
                    $this->fapshi->expirePay($payment->reference);
                    $recheck = $this->fapshi->paymentStatus($payment->reference);
                } catch (Throwable) {
                    return self::PENDING;
                }

                return $this->confirm($payment, $recheck, $actorId, false);
            }

            return self::PENDING;
        }

        $paymentExternalId = (string) ($payment->payload['external_id'] ?? '');
        $verifiedExternalId = (string) ($verified['externalId'] ?? '');

        if ((int) ($verified['amount'] ?? 0) !== (int) round($payment->totalPaid())
            || ($paymentExternalId !== '' && $verifiedExternalId !== $paymentExternalId)) {
            return self::MISMATCH;
        }

        $result = DB::transaction(function () use ($payment, $verified, $actorId) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== Payment::STATUS_PENDING) {
                return self::ALREADY_CREDITED;
            }

            $locked->forceFill([
                'status' => Payment::STATUS_SUCCESS,
                'verified_at' => now(),
                'payload' => array_merge($locked->payload ?? [], ['verified_transaction' => $verified]),
            ])->save();

            $this->wallets->credit($locked->user, $locked->amount, 'deposit', array_filter([
                'idempotency_key' => 'payment-'.$locked->id,
                'reference' => $locked->reference,
                'gateway' => 'fapshi',
                'metadata' => array_filter(['payment_id' => $locked->id, 'trans_id' => $locked->reference, 'method' => $locked->method, 'fee' => (float) $locked->fee > 0 ? (float) $locked->fee : null, 'total_paid' => (float) $locked->fee > 0 ? $locked->totalPaid() : null], fn ($value) => $value !== null),
                'created_by' => $actorId,
            ], fn ($value) => $value !== null));

            $this->referrals->rewardFirstDeposit($locked->user);
            $payment->refresh();

            return self::CREDITED;
        });

        if ($result === self::CREDITED) {
            $this->depositAlert->send($payment->fresh());
        }

        return $result;
    }

    private function close(Payment $payment, string $status, array $verified): void
    {
        Payment::whereKey($payment->id)->where('status', Payment::STATUS_PENDING)->update([
            'status' => $status,
            'payload' => json_encode(array_merge($payment->payload ?? [], ['verified_transaction' => $verified])),
            'updated_at' => now(),
        ]);
        $payment->refresh();
    }

    public function syncPending(?User $user = null, int $days = 7, int $limit = 50): array
    {
        $results = [];

        if (! $this->fapshi->isConfigured()) {
            return $results;
        }

        Payment::where('gateway', 'fapshi')
            ->where('status', Payment::STATUS_PENDING)
            ->whereNotNull('reference')
            ->where('created_at', '>=', now()->subDays($days))
            ->when($user, fn ($query) => $query->where('user_id', $user->id))
            ->oldest()
            ->limit($limit)
            ->get()
            ->each(function (Payment $payment) use (&$results) {
                $result = $this->confirm($payment);
                $results[$result] = ($results[$result] ?? 0) + 1;
            });

        return $results;
    }
}
