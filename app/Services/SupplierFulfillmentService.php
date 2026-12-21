<?php

namespace App\Services;

use App\Models\Order;
use App\Models\WalletTransaction;
use App\Notifications\MarketplaceNotification;
use App\Services\Suppliers\CancelsVerification;
use App\Services\Suppliers\SupplierManager;
use App\Services\Suppliers\SupplierResult;
use App\Support\SmmDeliveryEstimate;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SupplierFulfillmentService
{
    private const MISSING_ORDER_GRACE_MINUTES = 30;

    public function __construct(
        private SupplierManager $suppliers,
        private WalletService $wallets,
        private OrderService $orders,
        private AuditLogger $audit,
    ) {}

    public function submit(Order $order): void
    {
        $order->loadMissing('product');
        $product = $order->product;

        if (! $product || $order->isTerminal() || $order->supplier_reference) {
            return;
        }

        if ($order->submitted_at && $order->status === Order::STATUS_PROCESSING) {
            if ($order->type === 'virtual_number') {
                $this->refundUndeliveredVerification($order, 'No number was assigned.');
                return;
            }
            $this->orders->recordStatus($order, $order->status, 'Submission was already attempted without a reference; manual review is required to avoid duplicate orders.');
            return;
        }

        try {
            $adapter = $this->suppliers->adapterFor($product);
        } catch (Throwable $e) {
            if ($order->type === 'virtual_number') {
                $this->refundUndeliveredVerification($order, 'No number was available.');
                return;
            }
            $this->orders->recordStatus($order, $order->status, 'Fulfillment is temporarily unavailable.');
            return;
        }

        if (! $adapter->supports($product)) {
            if ($order->type === 'virtual_number') {
                $this->refundUndeliveredVerification($order, 'No number was available.');
                return;
            }
            $this->orders->recordStatus($order, $order->status, 'Awaiting manual fulfillment or endpoint configuration.');
            return;
        }

        // Atomically claim the order so a page refresh, queue retry or scheduler run can never submit it twice.
        $claimed = Order::whereKey($order->id)
            ->whereNull('submitted_at')
            ->where(fn ($query) => $query->whereNull('supplier_reference')->orWhere('supplier_reference', ''))
            ->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_PROCESSING])
            ->update(['status' => Order::STATUS_PROCESSING, 'submitted_at' => now(), 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        $order->refresh();
        $this->orders->recordStatus($order, Order::STATUS_PROCESSING, 'Submitted for fulfillment.');

        try {
            $result = $adapter->placeOrder($order->fresh('product'));
        } catch (Throwable $e) {
            if ($order->type === 'virtual_number') {
                $this->refundUndeliveredVerification($order, 'No number was assigned.');
                return;
            }
            $order->forceFill([
                'sync_error' => 'Submission got no reply ('.$this->describeException($e).'). Check the supplier panel before resubmitting.',
                'last_synced_at' => now(),
            ])->save();
            $this->orders->recordStatus($order, Order::STATUS_PROCESSING, 'Submission error. The order is being reviewed.');
            return;
        }

        if ($result->status === 'success') {
            $isSmm = $order->type === 'smm_service';
            $order->forceFill(array_merge([
                'status' => $result->reference ? Order::STATUS_SUBMITTED : Order::STATUS_PROCESSING,
                'supplier_reference' => $result->reference,
                'supplier_status' => $result->data['supplier_status'] ?? $result->data['state'] ?? $result->data['status'] ?? null,
                'delivery_data' => ! empty($result->data['delivery'])
                    ? array_merge($order->delivery_data ?? [], $result->data['delivery'])
                    : $order->delivery_data,
            ], $isSmm ? array_merge($this->expectedTimes($order, now()), [
                'supplier_response' => $result->data['raw'] ?? null,
                'last_synced_at' => now(),
                'sync_failures' => 0,
                'sync_error' => null,
            ]) : []))->save();
            $this->orders->recordStatus($order, $order->status, 'Order accepted for fulfillment.');
            $this->notifyStatus($order, $order->status);
            return;
        }

        if ($order->type === 'virtual_number') {
            $this->refundUndeliveredVerification($order, 'No number was available.');
            return;
        }

        if ($result->safeToRefund) {
            DB::transaction(function () use ($order, $result) {
                $order->forceFill(['status' => Order::STATUS_REFUNDED, 'admin_notes' => trim(($order->admin_notes ? $order->admin_notes."\n" : '').'Supplier failed before fulfillment; wallet refunded: '.$result->message)])->save();
                $this->orders->recordStatus($order, Order::STATUS_REFUNDED, 'Fulfillment failed before delivery; wallet refunded.');
                $this->wallets->credit($order->user, $order->total_price, WalletTransaction::TYPE_REFUND, [
                    'idempotency_key' => 'refund-'.$order->idempotency_key,
                    'reference' => $order->order_number,
                    'metadata' => ['order_id' => $order->id, 'reason' => 'Fulfillment failed before delivery'],
                ]);
            });
            $this->audit->log('order.refunded', $order, ['reason' => $result->message]);
            $this->notifyStatus($order, Order::STATUS_REFUNDED);
            return;
        }

        if ($order->type === 'smm_service') {
            $order->forceFill(['sync_error' => Str::limit('Submission rejected: '.$result->message, 490), 'last_synced_at' => now()])->save();
        }
        $this->orders->recordStatus($order, Order::STATUS_PROCESSING, 'Fulfillment is pending.');
    }

    public function syncStatus(Order $order): ?SupplierResult
    {
        $order->loadMissing('product');
        $product = $order->product;

        if (! $product || ! $order->supplier_reference || $order->isTerminal()) {
            return null;
        }

        $isSmm = $order->type === 'smm_service';
        $exception = null;

        try {
            $result = $this->suppliers->adapterFor($product)->orderStatus($order);
        } catch (Throwable $e) {
            $result = null;
            $exception = $this->describeException($e);
        }

        if ($isSmm) {
            $this->recordSync($order, $result, $exception);
        }

        if ($result && $result->status !== 'success' && $order->type !== 'virtual_number'
            && preg_match('/order(\s+id)?\s+is\s+invalid/i', (string) ($result->data['supplier_error'] ?? ''))) {
            $this->handleMissingSupplierOrder($order);
            return $result;
        }

        if (! $result || $result->status !== 'success') {
            $delivery = $order->delivery_data ?? [];
            if ($this->awaitingCode($order, $delivery) && $this->verificationExpired($order, $delivery)) {
                $this->refundUndeliveredVerification($order, 'No code arrived before the number expired.');
            }
            return $result;
        }

        if ($isSmm) {
            $remote = strtolower((string) ($result->data['supplier_status'] ?? $result->data['state'] ?? ''));
            $partial = str_contains($remote, 'partial');
            $status = $this->smmStatus($remote, $order->status);
        } else {
            $remote = strtolower((string) ($result->data['status'] ?? $result->data['state'] ?? ''));
            $partial = false;
            $status = match (true) {
                str_contains($remote, 'complete') || str_contains($remote, 'success') || str_contains($remote, 'finished') => Order::STATUS_COMPLETED,
                str_contains($remote, 'cancel') => Order::STATUS_CANCELLED,
                str_contains($remote, 'fail') || str_contains($remote, 'error') || str_contains($remote, 'reject') => Order::STATUS_FAILED,
                str_contains($remote, 'progress') || str_contains($remote, 'process') => Order::STATUS_PROCESSING,
                default => $order->status,
            };
        }

        $previousStatus = $order->status;
        $previousDelivery = $order->delivery_data ?? [];
        $supplierStatus = $result->data['supplier_status'] ?? $result->data['state'] ?? $result->data['status'] ?? $order->supplier_status;
        $deliveryData = ! empty($result->data['delivery'])
            ? array_merge($order->delivery_data ?? [], $result->data['delivery'])
            : $order->delivery_data;
        $deliveryData = $deliveryData ?? [];
        $smsReceived = $order->type === 'virtual_number'
            && ! empty($deliveryData['sms_code'])
            && empty($previousDelivery['sms_code']);

        if ($this->awaitingCode($order, $deliveryData)
            && (in_array($status, [Order::STATUS_FAILED, Order::STATUS_CANCELLED], true) || $this->verificationExpired($order, $deliveryData))) {
            $order->forceFill(['supplier_status' => $supplierStatus, 'delivery_data' => $deliveryData])->save();
            $this->refundUndeliveredVerification($order, 'No code arrived before the number expired.');
            return $result;
        }

        $timeline = $isSmm ? $this->smmTimeline($order, $status, $deliveryData) : [];

        $changed = $order->status !== $status
            || $order->supplier_status !== $supplierStatus
            || ($order->delivery_data ?? []) != $deliveryData
            || $timeline !== [];

        if (! $changed) {
            return $result;
        }

        $wasOpen = in_array($previousStatus, Order::OPEN_STATUSES, true);
        $refundCancelled = $wasOpen && $order->supplier_reference
            && ($status === Order::STATUS_CANCELLED || ($isSmm && $status === Order::STATUS_REFUNDED) || ($status === Order::STATUS_FAILED && $order->type !== 'virtual_number'));
        $partialRefund = $partial && $wasOpen ? $this->partialRefundAmount($order, $deliveryData) : null;
        $cancelRefund = null;
        if ($refundCancelled && $isSmm && $this->deliveredQuantity($order, $deliveryData) > 0) {
            // Some units were delivered before the supplier stopped: refund only the undelivered share.
            $partialRefund = $this->partialRefundAmount($order, $deliveryData);
            $refundCancelled = false;
        }
        if ($refundCancelled) {
            $cancelRefund = (string) $order->total_price;
            $deliveryData['refund_amount'] = $cancelRefund;
        }
        if ($partialRefund !== null) {
            $deliveryData['partial_refund'] = $partialRefund;
            $deliveryData['refund_amount'] = $partialRefund;
        }

        DB::transaction(function () use ($order, $status, $supplierStatus, $deliveryData, $refundCancelled, $partialRefund, $timeline, $previousStatus, $isSmm) {
            $note = 'Status updated: '.str_replace('_', ' ', $status);

            $order->forceFill(array_merge([
                'supplier_status' => $supplierStatus,
                'status' => $status,
                'delivery_data' => $deliveryData,
                'completed_at' => in_array($status, [Order::STATUS_COMPLETED, Order::STATUS_PARTIAL], true) ? ($order->completed_at ?? now()) : $order->completed_at,
                'cancelled_at' => $status === Order::STATUS_CANCELLED ? ($order->cancelled_at ?? now()) : $order->cancelled_at,
            ], $timeline))->save();

            if ($refundCancelled) {
                $this->wallets->credit($order->user, $order->total_price, WalletTransaction::TYPE_REFUND, [
                    'idempotency_key' => 'refund-'.$order->idempotency_key,
                    'reference' => $order->order_number,
                    'metadata' => ['order_id' => $order->id, 'reason' => $status === Order::STATUS_FAILED ? 'Order failed at supplier' : 'Order cancelled before fulfillment'],
                ]);
                $note .= $status === Order::STATUS_FAILED ? ' Wallet refunded after the order failed.' : ' Wallet refunded after cancellation.';
            }

            if ($partialRefund !== null) {
                $this->wallets->credit($order->user, $partialRefund, WalletTransaction::TYPE_REFUND, [
                    'idempotency_key' => 'partial-refund-'.$order->idempotency_key,
                    'reference' => $order->order_number,
                    'metadata' => ['order_id' => $order->id, 'reason' => 'Partially delivered', 'remains' => $deliveryData['remains'] ?? null],
                ]);
                $note = 'Partially delivered. '.number_format((float) $partialRefund, 2).' '.$order->currency.' refunded to wallet for the undelivered quantity.';
            }

            if (! $isSmm || $previousStatus !== $status || $partialRefund !== null || $refundCancelled) {
                $this->orders->recordStatus($order, $status, $note);
            }
        });

        if ($previousStatus !== $status) {
            $this->notifyStatus($order, $status);
        }

        if ($smsReceived) {
            $this->notifySms($order, $deliveryData);
        }

        return $result;
    }

    /** Maps the supplier's own status text (Pending, Processing, In progress, Completed, Partial, Canceled, Refunded, Failed). */
    private function smmStatus(string $remote, string $current): string
    {
        return match (true) {
            $remote === '' => $current,
            str_contains($remote, 'partial') => Order::STATUS_PARTIAL,
            str_contains($remote, 'complet') || str_contains($remote, 'finish') || str_contains($remote, 'deliver') => Order::STATUS_COMPLETED,
            str_contains($remote, 'refund') => Order::STATUS_REFUNDED,
            str_contains($remote, 'cancel') => Order::STATUS_CANCELLED,
            str_contains($remote, 'fail') || str_contains($remote, 'error') || str_contains($remote, 'reject') => Order::STATUS_FAILED,
            str_contains($remote, 'progress') || str_contains($remote, 'active') || str_contains($remote, 'running') => Order::STATUS_IN_PROGRESS,
            str_contains($remote, 'process') => Order::STATUS_PROCESSING,
            str_contains($remote, 'pending') || str_contains($remote, 'queue') || str_contains($remote, 'wait') => Order::STATUS_SUBMITTED,
            default => $current,
        };
    }

    /** Timestamps for when the supplier actually started work, measured from its status, not from checkout. */
    private function smmTimeline(Order $order, string $status, array $delivery): array
    {
        $remains = $delivery['remains'] ?? null;
        $delivered = is_numeric($remains) ? max(0, (int) $order->quantity - (int) $remains) : 0;
        $working = in_array($status, [Order::STATUS_PROCESSING, Order::STATUS_IN_PROGRESS, Order::STATUS_COMPLETED, Order::STATUS_PARTIAL], true) || $delivered > 0;
        $delivering = in_array($status, [Order::STATUS_IN_PROGRESS, Order::STATUS_COMPLETED, Order::STATUS_PARTIAL], true) || $delivered > 0;
        $changes = [];

        if ($working && ! $order->processing_started_at) {
            $changes['processing_started_at'] = now();
            $minutes = SmmDeliveryEstimate::deliveryMinutes(SmmDeliveryEstimate::forProduct($order->product), (int) $order->quantity);
            if ($minutes !== null) {
                $changes['expected_complete_by'] = now()->addMinutes($minutes);
            }
        }

        if ($delivering && ! $order->in_progress_at) {
            $changes['in_progress_at'] = now();
        }

        return $changes;
    }

    private function expectedTimes(Order $order, Carbon $acceptedAt): array
    {
        $estimate = SmmDeliveryEstimate::forProduct($order->product);
        $startMax = $estimate['start_max_minutes'] ?? null;
        $delivery = SmmDeliveryEstimate::deliveryMinutes($estimate, (int) $order->quantity);

        return [
            'expected_start_by' => $startMax !== null ? $acceptedAt->copy()->addMinutes($startMax) : null,
            'expected_complete_by' => $delivery !== null ? $acceptedAt->copy()->addMinutes(($startMax ?? 0) + $delivery) : null,
        ];
    }

    private function recordSync(Order $order, ?SupplierResult $result, ?string $exception): void
    {
        $ok = $result && $result->status === 'success';
        $order->forceFill([
            'last_synced_at' => now(),
            'sync_failures' => $ok ? 0 : min(65535, (int) $order->sync_failures + 1),
            'sync_error' => $ok ? null : Str::limit($exception ?? $result?->message ?? 'Status check failed.', 490),
            'supplier_response' => $result?->data['raw'] ?? $order->supplier_response,
        ])->save();
    }

    private function describeException(Throwable $e): string
    {
        return $e instanceof ConnectionException ? 'supplier timed out or could not be reached' : Str::limit($e->getMessage(), 200);
    }

    private function handleMissingSupplierOrder(Order $order): void
    {
        $delivery = $order->delivery_data ?? [];
        $missingSince = isset($delivery['supplier_missing_since']) ? Carbon::parse($delivery['supplier_missing_since']) : null;

        if (! $missingSince) {
            $order->forceFill(['delivery_data' => array_merge($delivery, ['supplier_missing_since' => now()->toIso8601String()])])->save();

            return;
        }

        if ($missingSince->gt(now()->subMinutes(self::MISSING_ORDER_GRACE_MINUTES))) {
            return;
        }

        DB::transaction(function () use ($order) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->isTerminal()) {
                return;
            }

            $order->forceFill([
                'status' => Order::STATUS_FAILED,
                'supplier_status' => 'Not found at supplier',
                'admin_notes' => trim(($order->admin_notes ? $order->admin_notes."\n" : '').'Supplier no longer recognises this order; wallet refunded.'),
            ])->save();
            $this->orders->recordStatus($order, Order::STATUS_FAILED, 'The supplier no longer recognises this order. Wallet refunded.');

            $this->wallets->credit($order->user, $order->total_price, WalletTransaction::TYPE_REFUND, [
                'idempotency_key' => 'refund-'.$order->idempotency_key,
                'reference' => $order->order_number,
                'metadata' => ['order_id' => $order->id, 'reason' => 'Order not found at supplier'],
            ]);
        });
    }

    private function deliveredQuantity(Order $order, array $delivery): int
    {
        $remains = $delivery['remains'] ?? null;
        $quantity = (int) $order->quantity;

        return is_numeric($remains) && $quantity > 0 ? max(0, $quantity - min($quantity, max(0, (int) $remains))) : 0;
    }

    private function partialRefundAmount(Order $order, array $delivery): ?string
    {
        $remains = $delivery['remains'] ?? null;
        $quantity = (int) $order->quantity;

        if (! is_numeric($remains) || $quantity <= 0) {
            return null;
        }

        $remains = min($quantity, max(0, (int) $remains));
        if ($remains === 0) {
            return null;
        }

        $amount = bcdiv(bcmul((string) $order->total_price, (string) $remains, 6), (string) $quantity, 2);

        return bccomp($amount, '0', 2) > 0 ? $amount : null;
    }

    public function refundUndeliveredVerification(Order $order, string $reason): bool
    {
        if ($order->type !== 'virtual_number') {
            return false;
        }

        if ($order->supplier_reference) {
            try {
                $adapter = $order->product ? $this->suppliers->adapterFor($order->product) : null;
                if ($adapter instanceof CancelsVerification) {
                    $adapter->cancelVerification($order);
                }
            } catch (Throwable) {
                // The customer refund does not depend on the supplier cancellation.
            }
        }

        $refunded = DB::transaction(function () use ($order, $reason) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $locked || $locked->isTerminal() || ! $this->awaitingCode($locked, $locked->delivery_data ?? [])) {
                return false;
            }

            $locked->forceFill([
                'status' => Order::STATUS_REFUNDED,
                'cancelled_at' => $locked->cancelled_at ?? now(),
            ])->save();

            $this->wallets->credit($locked->user, $locked->total_price, WalletTransaction::TYPE_REFUND, [
                'idempotency_key' => 'refund-'.$locked->idempotency_key,
                'reference' => $locked->order_number,
                'metadata' => ['order_id' => $locked->id, 'reason' => $reason],
            ]);
            $this->orders->recordStatus($locked, Order::STATUS_REFUNDED, $reason.' Refunded to wallet.');

            return true;
        });

        if ($refunded) {
            $order->refresh();
            $this->audit->log('order.refunded', $order, ['reason' => $reason]);
            $this->notifyStatus($order, Order::STATUS_REFUNDED);
        }

        return $refunded;
    }

    private function awaitingCode(Order $order, array $delivery): bool
    {
        return $order->type === 'virtual_number'
            && empty($delivery['sms_code'])
            && empty($delivery['sms_content']);
    }

    private function verificationExpired(Order $order, array $delivery): bool
    {
        $endsAt = $delivery['ends_at'] ?? $delivery['expired_at'] ?? null;
        if ($endsAt) {
            try {
                return Carbon::parse($endsAt)->addSeconds(30)->isPast();
            } catch (Throwable) {
                // Fall back to the submission time.
            }
        }

        $started = $order->submitted_at ?? $order->created_at;

        return $started !== null && $started->copy()->addMinutes(25)->isPast();
    }

    private function notifyStatus(Order $order, string $status): void
    {
        $delivery = $order->delivery_data ?? [];
        $refund = $delivery['refund_amount'] ?? null;
        $money = fn ($amount) => number_format((float) $amount, 2).' '.$order->currency;
        $quantity = (int) $order->quantity;
        $delivered = $this->deliveredQuantity($order, $delivery);

        [$title, $message] = match (true) {
            $status === Order::STATUS_COMPLETED => ['Order completed', 'Order '.$order->order_number.' has been fully delivered.'],
            $refund !== null && $delivered > 0 => ['Order partially delivered', 'Order '.$order->order_number.' was partially delivered: '.number_format($delivered).' of '.number_format($quantity).' units. '.$money($refund).' was refunded to your wallet for the '.number_format($quantity - $delivered).' undelivered units.'],
            $status === Order::STATUS_PARTIAL => ['Order partially delivered', 'Order '.$order->order_number.' was partially delivered.'],
            in_array($status, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED, Order::STATUS_FAILED], true) && $refund !== null => ['Order '.strtolower(\App\Support\OrderStatus::label($status)), 'Order '.$order->order_number.' was '.strtolower(\App\Support\OrderStatus::label($status)).'. '.$money($refund).' was refunded to your wallet.'],
            default => ['Order status updated', 'Order '.$order->order_number.' is now '.strtolower(\App\Support\OrderStatus::label($status)).'.'],
        };

        $order->user?->notify(new MarketplaceNotification(
            $title,
            $message,
            route('dashboard.orders.show', $order),
            ['order_id' => $order->id, 'order_number' => $order->order_number, 'status' => $status, 'refund_amount' => $refund],
        ));
    }

    private function notifySms(Order $order, array $delivery): void
    {
        $code = $delivery['sms_code'] ?? null;
        if (! $code) {
            return;
        }

        $order->user?->notify(new MarketplaceNotification(
            'SMS received',
            'A verification code arrived for '.$order->order_number.'.',
            route('dashboard.verification.orders.show', $order),
            ['order_id' => $order->id, 'order_number' => $order->order_number, 'sms_code' => $code],
        ));
    }
}
