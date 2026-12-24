<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\WalletTransaction;
use App\Services\SupplierFulfillmentService;
use App\Support\OrderStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

class SmmOrderController extends Controller
{
    public const VIEWS = ['pending', 'processing', 'in_progress', 'completed', 'partial', 'failed', 'cancelled', 'refunded', 'delayed', 'errors', 'retry'];

    public function index(Request $request)
    {
        $base = fn () => Order::query()->where('type', 'smm_service');
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : '';
        $search = trim((string) $request->query('q', ''));

        $stats = [
            'total' => $base()->count(),
            'pending' => $base()->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_SUBMITTED])->count(),
            'processing' => $base()->where('status', Order::STATUS_PROCESSING)->count(),
            'in_progress' => $base()->where('status', Order::STATUS_IN_PROGRESS)->count(),
            'completed' => $base()->where('status', Order::STATUS_COMPLETED)->count(),
            'partial' => $base()->where('status', Order::STATUS_PARTIAL)->count(),
            'failed' => $base()->where('status', Order::STATUS_FAILED)->count(),
            'cancelled' => $base()->where('status', Order::STATUS_CANCELLED)->count(),
            'refunded_orders' => $base()->where('status', Order::STATUS_REFUNDED)->count(),
            'delayed' => $base()->delayed()->count(),
            'errors' => $base()->whereIn('status', Order::OPEN_STATUSES)->whereNotNull('sync_error')->count(),
            'retry' => $base()->retryableSubmission()->count(),
            'revenue' => (float) $base()->whereIn('status', [Order::STATUS_COMPLETED, Order::STATUS_PARTIAL, ...Order::OPEN_STATUSES])->sum('total_price'),
            'refunded' => (float) WalletTransaction::where('type', WalletTransaction::TYPE_REFUND)
                ->whereIn('reference', $base()->select('order_number'))->sum('amount'),
        ];

        $orders = $base()->with(['user', 'product'])
            ->when($view === 'pending', fn ($q) => $q->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_SUBMITTED]))
            ->when(in_array($view, ['processing', 'in_progress', 'completed', 'partial', 'failed'], true), fn ($q) => $q->where('status', $view))
            ->when($view === 'cancelled', fn ($q) => $q->where('status', Order::STATUS_CANCELLED))
            ->when($view === 'refunded', fn ($q) => $q->where('status', Order::STATUS_REFUNDED))
            ->when($view === 'delayed', fn ($q) => $q->delayed())
            ->when($view === 'errors', fn ($q) => $q->whereIn('status', Order::OPEN_STATUSES)->whereNotNull('sync_error'))
            ->when($view === 'retry', fn ($q) => $q->retryableSubmission())
            ->when($search !== '', fn ($q) => $q->where(function ($inner) use ($search) {
                $inner->where('order_number', 'like', '%'.$search.'%')
                    ->orWhere('supplier_reference', 'like', '%'.$search.'%')
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%'));
            }))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $lastRun = Cache::get('orders-sync:last-run');

        return view('admin.smm-orders.index', [
            'stats' => $stats,
            'orders' => $orders,
            'view' => $view,
            'search' => $search,
            'lastRun' => $lastRun ? Carbon::parse($lastRun) : null,
            'lastSuccess' => ($success = $base()->whereNotNull('supplier_reference')->whereNull('sync_error')->max('last_synced_at')) ? Carbon::parse($success) : null,
        ]);
    }

    public function refresh(Order $order, SupplierFulfillmentService $fulfillment)
    {
        if (! $order->supplier_reference) {
            return back()->with('error', 'This order has no supplier order ID yet.');
        }
        if ($order->isTerminal()) {
            return back()->with('status', 'Order is already '.OrderStatus::label($order->status).'.');
        }

        $fulfillment->syncStatus($order);
        $order->refresh();

        return $order->sync_error
            ? back()->with('error', $order->order_number.': '.$order->sync_error)
            : back()->with('status', $order->order_number.' refreshed: '.OrderStatus::label($order->status).' (supplier: '.($order->supplier_status ?: 'n/a').').');
    }

    /** Re-send an order whose submission to the supplier did not produce a supplier order ID. */
    public function retry(Request $request, Order $order, SupplierFulfillmentService $fulfillment)
    {
        $retryable = Order::whereKey($order->id)->retryableSubmission()->exists();
        if (! $retryable) {
            return back()->with('error', $order->order_number.' cannot be resubmitted: it already has a supplier order ID or is closed.');
        }
        if (! $request->boolean('confirmed')) {
            return back()->with('error', 'Confirm that the order is not in the '.$this->panelLabel($order).' panel before resubmitting.');
        }

        $order->forceFill(['status' => Order::STATUS_PENDING, 'submitted_at' => null, 'sync_error' => null])->save();
        app(\App\Services\OrderService::class)->recordStatus($order, Order::STATUS_PENDING, 'Submission retried by administrator.', $request->user());
        $fulfillment->submit($order->refresh());
        $order->refresh();

        return $order->supplier_reference
            ? back()->with('status', $order->order_number.' resubmitted. '.$this->panelLabel($order).' order ID: '.$order->supplier_reference.'.')
            : back()->with('error', $order->order_number.' was not accepted: '.($order->sync_error ?: OrderStatus::label($order->status)));
    }

    public function syncAll()
    {
        Artisan::call('orders:sync-supplier-status', ['--limit' => 100]);

        return back()->with('status', trim(Artisan::output()) ?: 'Supplier statuses synced.');
    }

    private function panelLabel(Order $order): string
    {
        $order->loadMissing('product');

        return \App\Support\SmmPanel::label($order->product?->supplier_adapter ?: $order->product?->supplier ?: \App\Support\SmmPanel::active());
    }
}
