<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use App\Notifications\MarketplaceNotification;
use App\Services\Suppliers\SupplierAdapter;
use App\Services\Suppliers\SupplierManager;
use App\Services\Suppliers\SupportsOrderActions;
use Illuminate\Support\Facades\Cache;
use Throwable;

class OrderOperationsService
{
    public function __construct(
        private SupplierManager $suppliers,
        private SupplierFulfillmentService $fulfillment,
        private OrderService $orders,
        private AuditLogger $audit,
    ) {}

    public function refresh(Order $order): void
    {
        $order->loadMissing('product');

        if ($order->supplier_reference && ! $order->isTerminal()) {
            try {
                $this->fulfillment->syncStatus($order);
            } catch (Throwable) {
                // Status refresh is best-effort; the page still renders stored state.
            }
        }
    }

    /** Backup for the scheduler: re-checks a customer's stale open SMM orders after the page has been sent. */
    public function refreshStaleFor(User $user, int $limit = 3): void
    {
        if (! Cache::add('orders-refresh:user:'.$user->id, 1, 60)) {
            return;
        }

        $ids = $user->orders()
            ->where('type', 'smm_service')
            ->whereIn('status', Order::OPEN_STATUSES)
            ->whereNotNull('supplier_reference')
            ->where('supplier_reference', '!=', '')
            ->where(fn ($query) => $query->whereNull('last_synced_at')->orWhere('last_synced_at', '<', now()->subMinutes(2)))
            ->orderBy('last_synced_at')
            ->limit($limit)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        app()->terminating(function () use ($ids) {
            foreach (Order::with('product')->whereIn('id', $ids)->get() as $order) {
                $this->refresh($order);
            }
        });
    }

    public function progress(Order $order): ?array
    {
        if ($order->type !== 'smm_service') {
            return null;
        }

        $delivery = $order->delivery_data ?? [];
        $start = $this->number($delivery['start_count'] ?? null);
        $remains = $this->number($delivery['remains'] ?? null);
        $quantity = (float) $order->quantity;

        $delivered = $remains !== null ? max(0, $quantity - $remains) : null;
        $percent = ($delivered !== null && $quantity > 0) ? min(100, round(($delivered / $quantity) * 100, 1)) : null;

        return array_filter([
            'start_count' => $start,
            'remains' => $remains,
            'delivered' => $delivered,
            'percent' => $percent,
            'charge' => $this->number($delivery['charge'] ?? null),
            'currency' => $delivery['currency'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    public function tracker(Order $order): ?array
    {
        if ($order->type !== 'smm_service') {
            return null;
        }

        $order->loadMissing('histories');
        $progress = $this->progress($order) ?? [];
        $delivery = $order->delivery_data ?? [];
        $status = $order->status;
        $remote = strtolower((string) $order->supplier_status);
        $completed = in_array($status, [Order::STATUS_COMPLETED, Order::STATUS_PARTIAL], true);
        $stopped = in_array($status, [Order::STATUS_FAILED, Order::STATUS_CANCELLED, Order::STATUS_REFUNDED], true);
        $partialRefund = isset($delivery['partial_refund']) ? (float) $delivery['partial_refund'] : null;
        $partial = $status === Order::STATUS_PARTIAL || $partialRefund !== null;
        $quantity = number_format((float) $order->quantity);
        $accepted = ! empty($order->supplier_reference);

        $rank = match (true) {
            $completed => 4,
            $status === Order::STATUS_IN_PROGRESS || $order->in_progress_at !== null
                || str_contains($remote, 'progress') || (float) ($progress['delivered'] ?? 0) > 0 => 3,
            ($accepted && $status === Order::STATUS_PROCESSING) || $order->processing_started_at !== null || str_contains($remote, 'process') => 2,
            default => 1,
        };

        $pendingDetail = match (true) {
            $rank > 1 => 'The supplier accepted your order.',
            $order->expected_start_by !== null => 'Waiting for the supplier to start. Expected to start by '.$order->expected_start_by->format('M j, H:i').' (estimate).',
            default => 'Your order is in the queue.',
        };

        $steps = [
            ['key' => 'placed', 'label' => 'Placed', 'at' => $order->created_at,
                'detail' => number_format((float) $order->total_price, 0).' '.$order->currency.' paid from your wallet.'],
            ['key' => 'pending', 'label' => 'Pending', 'at' => $order->submitted_at,
                'detail' => $pendingDetail],
            ['key' => 'processing', 'label' => 'Processing', 'at' => $order->processing_started_at,
                'detail' => $rank > 2 ? 'The supplier started working on your order.' : 'The supplier is preparing your order.'],
            ['key' => 'in_progress', 'label' => 'In progress', 'at' => $order->in_progress_at,
                'detail' => isset($progress['delivered'])
                    ? number_format((float) $progress['delivered']).' of '.$quantity.' delivered.'
                    : 'Delivery to your link.'],
            ['key' => 'completed', 'label' => $partial ? 'Partially completed' : 'Completed', 'at' => $order->completed_at,
                'detail' => match (true) {
                    $partialRefund !== null => number_format($partialRefund, 0).' '.$order->currency.' refunded to your wallet for the part not delivered.',
                    $partial => 'The supplier delivered part of this order.',
                    $completed => $quantity.' delivered.',
                    $order->expected_complete_by !== null => 'Estimated by '.$order->expected_complete_by->format('M j, H:i').' (supplier estimate, not guaranteed).',
                    default => 'Marked complete once the supplier confirms delivery.',
                }],
        ];

        foreach ($steps as $index => &$step) {
            $step['state'] = match (true) {
                $index === 0, $index < $rank, $completed => 'done',
                $index === $rank => 'current',
                default => 'upcoming',
            };
        }
        unset($step);

        if ($stopped) {
            $steps = array_slice($steps, 0, $rank + 1);
            $steps[$rank] = array_merge($steps[$rank], [
                'state' => 'failed',
                'label' => $status === Order::STATUS_CANCELLED ? 'Cancelled' : 'Failed',
                'detail' => 'The order could not be delivered and stopped at this step.',
                'at' => $order->cancelled_at ?? $order->histories->firstWhere('status', $status)?->created_at ?? $order->updated_at,
            ]);

            $refunded = (float) \App\Models\WalletTransaction::query()
                ->where('user_id', $order->user_id)
                ->where('type', \App\Models\WalletTransaction::TYPE_REFUND)
                ->where('reference', $order->order_number)
                ->sum('amount');

            $steps[] = $refunded > 0
                ? ['key' => 'refunded', 'label' => 'Refunded', 'state' => 'done', 'at' => $steps[$rank]['at'],
                    'detail' => number_format($refunded, 0).' '.$order->currency.' returned to your wallet.']
                : ['key' => 'refunded', 'label' => 'Refund pending', 'state' => 'current', 'at' => null,
                    'detail' => 'Our team is reviewing this order. Contact support if it is not refunded soon.'];
        }

        return $steps;
    }

    public function canRequestRefill(Order $order): bool
    {
        return $order->type === 'smm_service'
            && in_array($order->status, [Order::STATUS_COMPLETED, Order::STATUS_PARTIAL], true)
            && ! empty($order->supplier_reference)
            && empty(($order->delivery_data ?? [])['refill_requested_at'])
            && $this->adapterSupports($order, 'canRefill');
    }

    public function canRequestCancel(Order $order): bool
    {
        return $order->type === 'smm_service'
            && in_array($order->status, [Order::STATUS_PROCESSING, Order::STATUS_SUBMITTED, Order::STATUS_IN_PROGRESS], true)
            && ! empty($order->supplier_reference)
            && empty(($order->delivery_data ?? [])['cancel_requested_at'])
            && $this->adapterSupports($order, 'canCancel');
    }

    public function requestRefill(Order $order, User $actor): array
    {
        $this->refresh($order);
        $order->refresh();

        if (! $this->canRequestRefill($order)) {
            return ['ok' => false, 'message' => 'This order is not eligible for a refill right now.'];
        }

        $adapter = $this->adapterFor($order);
        if (! $adapter instanceof SupportsOrderActions || ! $adapter->canRefill($order->product)) {
            return ['ok' => false, 'message' => 'Refill is not available for this service.'];
        }

        try {
            $result = $adapter->requestRefill($order);
        } catch (Throwable) {
            return ['ok' => false, 'message' => 'Unable to request a refill right now. Please try again later.'];
        }

        if ($result->status !== 'success') {
            return ['ok' => false, 'message' => $result->message ?: 'The refill request could not be accepted.'];
        }

        $delivery = array_merge($order->delivery_data ?? [], [
            'refill_id' => $result->reference,
            'refill_status' => $result->data['status'] ?? 'requested',
            'refill_requested_at' => now()->toISOString(),
        ]);

        $order->forceFill(['delivery_data' => $delivery])->save();
        $this->orders->recordStatus($order, $order->status, 'Refill requested.');
        $this->audit->log('order.refill_requested', $order, ['refill_id' => $result->reference], $actor);
        $this->notify($order, 'Refill requested', 'Your refill request for '.$order->order_number.' was submitted for review.');

        return ['ok' => true, 'message' => 'Refill requested. We will update the order once it is confirmed.'];
    }

    public function requestCancel(Order $order, User $actor): array
    {
        $this->refresh($order);
        $order->refresh();

        if (! $this->canRequestCancel($order)) {
            return ['ok' => false, 'message' => 'This order is not eligible for cancellation right now.'];
        }

        $adapter = $this->adapterFor($order);
        if (! $adapter instanceof SupportsOrderActions || ! $adapter->canCancel($order->product)) {
            return ['ok' => false, 'message' => 'Cancellation is not available for this service.'];
        }

        try {
            $result = $adapter->cancelOrder($order);
        } catch (Throwable) {
            return ['ok' => false, 'message' => 'Unable to request cancellation right now. Please try again later.'];
        }

        if ($result->status !== 'success') {
            return ['ok' => false, 'message' => $result->message ?: 'The cancellation request could not be accepted.'];
        }

        $delivery = array_merge($order->delivery_data ?? [], [
            'cancel_status' => $result->data['status'] ?? 'requested',
            'cancel_result' => $result->data['cancel_result'] ?? null,
            'cancel_requested_at' => now()->toISOString(),
        ]);

        $order->forceFill(['delivery_data' => $delivery])->save();
        $this->orders->recordStatus($order, $order->status, 'Cancellation requested.');
        $this->audit->log('order.cancel_requested', $order, ['result' => $result->data['cancel_result'] ?? null], $actor);
        $this->notify($order, 'Cancellation requested', 'Your cancellation request for '.$order->order_number.' was submitted for review.');

        return ['ok' => true, 'message' => 'Cancellation requested. If confirmed before delivery starts, the order will be cancelled and refunded automatically.'];
    }

    private function adapterFor(Order $order): ?SupplierAdapter
    {
        $order->loadMissing('product');

        try {
            return $this->suppliers->adapterFor($order->product);
        } catch (Throwable) {
            return null;
        }
    }

    private function adapterSupports(Order $order, string $method): bool
    {
        $adapter = $this->adapterFor($order);
        $order->loadMissing('product');

        return $adapter instanceof SupportsOrderActions && $adapter->{$method}($order->product);
    }

    private function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private function notify(Order $order, string $title, string $message): void
    {
        $order->user?->notify(new MarketplaceNotification(
            $title,
            $message,
            route('dashboard.orders.show', $order),
            ['order_id' => $order->id, 'order_number' => $order->order_number, 'status' => $order->status],
        ));
    }
}
