<?php

namespace App\Services\Payments;

use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\AuditLogger;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class WalletReversalService
{
    public const MIN_AMOUNT = 100;
    public const MAX_AMOUNT = 500000;

    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_UNCONFIRMED = 'unconfirmed';

    public const MEDIUMS = [
        'mobile money' => 'MTN Mobile Money',
        'orange money' => 'Orange Money',
    ];

    public function __construct(
        private readonly FapshiGateway $fapshi,
        private readonly WalletService $wallets,
        private readonly AuditLogger $audit,
    ) {
    }

    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return str_starts_with($digits, '237') && strlen($digits) === 12 ? substr($digits, 3) : $digits;
    }

    public function reverse(User $customer, int $amount, string $phone, string $medium, User $admin, ?string $reason = null): WalletTransaction
    {
        if (! $this->fapshi->payoutConfigured()) {
            throw new RuntimeException('Fapshi payouts are not configured.');
        }

        $externalId = 'REV-'.strtoupper(Str::random(12));
        $phone = self::normalizePhone($phone);

        $transaction = $this->wallets->debit($customer, $amount, WalletTransaction::TYPE_REVERSAL, [
            'status' => self::STATUS_PROCESSING,
            'reference' => $externalId,
            'gateway' => 'fapshi',
            'idempotency_key' => 'reversal-'.$externalId,
            'created_by' => $admin->id,
            'metadata' => [
                'phone' => $phone,
                'medium' => $medium,
                'reason' => $reason,
                'admin_id' => $admin->id,
                'admin_name' => $admin->name,
            ],
        ]);

        try {
            $result = $this->fapshi->payout(array_filter([
                'amount' => $amount,
                'phone' => $phone,
                'medium' => $medium,
                'name' => $customer->name,
                'email' => $customer->email,
                'userId' => 'u'.$customer->id,
                'externalId' => $externalId,
                'message' => 'Wallet reversal',
            ], fn ($value) => $value !== null && $value !== ''));
        } catch (FapshiRequestRejected $exception) {
            $this->returnToWallet($transaction, $exception->getMessage());
            $this->audit->log('wallet.reversal.rejected', $transaction, ['error' => $exception->getMessage()], $admin);

            return $transaction->refresh();
        } catch (Throwable $exception) {
            $this->updateMetadata($transaction, ['error' => Str::limit($exception->getMessage(), 250)], self::STATUS_UNCONFIRMED);
            $this->audit->log('wallet.reversal.unconfirmed', $transaction, ['error' => $exception->getMessage()], $admin);

            return $transaction->refresh();
        }

        $this->updateMetadata($transaction, ['trans_id' => $result['transId'], 'initiated_at' => $result['dateInitiated'] ?? null]);
        $this->audit->log('wallet.reversal.sent', $transaction, ['amount' => $amount, 'trans_id' => $result['transId']], $admin);

        return $transaction->refresh();
    }

    public function checkStatus(WalletTransaction $transaction): string
    {
        $transId = $transaction->metadata['trans_id'] ?? null;

        if ($transaction->status !== self::STATUS_PROCESSING || ! $transId) {
            return $transaction->status;
        }

        $status = strtoupper((string) ($this->fapshi->payoutStatus($transId)['status'] ?? ''));

        if ($status === 'SUCCESSFUL') {
            $this->updateMetadata($transaction, ['confirmed_at' => now()->toIso8601String()], self::STATUS_COMPLETED);
        } elseif (in_array($status, ['FAILED', 'EXPIRED'], true)) {
            $this->returnToWallet($transaction, 'Fapshi reported the payout as '.strtolower($status).'.');
        }

        return $transaction->refresh()->status;
    }

    public function syncProcessing(int $limit = 50): array
    {
        $results = [];

        if (! $this->fapshi->payoutConfigured()) {
            return $results;
        }

        WalletTransaction::where('type', WalletTransaction::TYPE_REVERSAL)
            ->where('status', self::STATUS_PROCESSING)
            ->oldest()
            ->limit($limit)
            ->get()
            ->each(function (WalletTransaction $transaction) use (&$results) {
                try {
                    $result = $this->checkStatus($transaction);
                } catch (Throwable) {
                    $result = 'error';
                }
                $results[$result] = ($results[$result] ?? 0) + 1;
            });

        return $results;
    }

    public function resolveUnconfirmed(WalletTransaction $transaction, bool $sent, User $admin): void
    {
        if ($transaction->type !== WalletTransaction::TYPE_REVERSAL || $transaction->status !== self::STATUS_UNCONFIRMED) {
            throw new RuntimeException('Only unconfirmed reversals can be resolved.');
        }

        if ($sent) {
            $this->updateMetadata($transaction, ['confirmed_by' => $admin->id, 'confirmed_at' => now()->toIso8601String()], self::STATUS_COMPLETED);
        } else {
            $this->returnToWallet($transaction, 'Returned to wallet by admin after checking Fapshi.');
        }

        $this->audit->log('wallet.reversal.resolved', $transaction, ['sent' => $sent], $admin);
    }

    private function returnToWallet(WalletTransaction $transaction, string $error): void
    {
        DB::transaction(function () use ($transaction, $error) {
            $locked = WalletTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [self::STATUS_PROCESSING, self::STATUS_UNCONFIRMED], true)) {
                return;
            }

            $this->wallets->credit($locked->user, $locked->amount, WalletTransaction::TYPE_REFUND, [
                'reference' => $locked->reference,
                'gateway' => 'fapshi',
                'idempotency_key' => 'reversal-return-'.$locked->id,
                'metadata' => ['reversal_transaction_id' => $locked->id],
            ]);

            $locked->forceFill([
                'status' => self::STATUS_FAILED,
                'metadata' => array_merge($locked->metadata ?? [], ['error' => Str::limit($error, 250), 'returned_at' => now()->toIso8601String()]),
            ])->save();
        });
    }

    private function updateMetadata(WalletTransaction $transaction, array $metadata, ?string $status = null): void
    {
        $transaction->forceFill(array_filter([
            'status' => $status,
            'metadata' => array_merge($transaction->metadata ?? [], $metadata),
        ], fn ($value) => $value !== null))->save();
    }
}
