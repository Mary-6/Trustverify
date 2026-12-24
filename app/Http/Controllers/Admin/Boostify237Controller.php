<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\SupplierLog;
use App\Services\SupplierFulfillmentService;
use App\Services\SupplierStatusService;
use App\Support\SmmPanel;
use Illuminate\Support\Facades\Cache;
use Throwable;

class Boostify237Controller extends Controller
{
    public function show(SupplierStatusService $suppliers, ?string $panel = null)
    {
        $key = SmmPanel::normalize($panel);
        $provider = collect($suppliers->providers())->firstWhere('key', $key);
        $products = Product::where(fn ($query) => $query->where('supplier_adapter', $key)->orWhere('supplier', $key));
        $orders = Order::whereHas('product', fn ($query) => $query->where('supplier_adapter', $key)->orWhere('supplier', $key));

        $billable = (clone $orders)->whereNotIn('status', [Order::STATUS_FAILED, Order::STATUS_CANCELLED, Order::STATUS_REFUNDED])->get(['quantity', 'total_price', 'supplier_cost', 'delivery_data']);
        $expenses = $billable->sum(fn (Order $order) => (float) $order->supplier_cost * $order->quantity / 1000);
        $revenue = $billable->sum(fn (Order $order) => (float) $order->total_price - (float) (($order->delivery_data ?? [])['partial_refund'] ?? 0));

        return view('admin.suppliers.boostify237', [
            'provider' => $provider,
            'panel' => $key,
            'panelLabel' => SmmPanel::label($key),
            'stats' => [
                'imported' => (clone $products)->count(),
                'active' => (clone $products)->where('is_active', true)->count(),
                'orders' => (clone $orders)->count(),
                'pending' => (clone $orders)->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_PROCESSING, Order::STATUS_SUBMITTED])->count(),
                'in_progress' => (clone $orders)->where('status', Order::STATUS_IN_PROGRESS)->count(),
                'completed' => (clone $orders)->where('status', Order::STATUS_COMPLETED)->count(),
                'partial' => (clone $orders)->where('status', Order::STATUS_PARTIAL)->count(),
                'failed' => (clone $orders)->whereIn('status', [Order::STATUS_FAILED, Order::STATUS_CANCELLED, Order::STATUS_REFUNDED])->count(),
                'expenses' => $expenses,
                'revenue' => $revenue,
                'profit' => $revenue - $expenses,
            ],
            'recentOrders' => (clone $orders)->with('user')->latest()->limit(10)->get(),
            'supplierErrors' => SupplierLog::where(fn ($query) => $query->where('supplier', $key)->orWhere('adapter', $key))
                ->where('status', 'failed')->latest()->limit(10)->get(),
        ]);
    }

    public function syncOrders(SupplierFulfillmentService $fulfillment, ?string $panel = null)
    {
        $key = SmmPanel::normalize($panel);
        $checked = 0;
        $failed = 0;

        Order::with('product')
            ->whereHas('product', fn ($query) => $query->where('supplier_adapter', $key)->orWhere('supplier', $key))
            ->whereNotNull('supplier_reference')
            ->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_PROCESSING, Order::STATUS_SUBMITTED])
            ->oldest('updated_at')
            ->limit(100)
            ->get()
            ->each(function (Order $order) use ($fulfillment, &$checked, &$failed) {
                try {
                    $fulfillment->syncStatus($order);
                    $checked++;
                } catch (Throwable) {
                    $failed++;
                }
            });

        Cache::forget('supplier-status:balance:'.$key);

        return back()->with('status', 'Checked '.$checked.' open '.SmmPanel::label($key).' orders'.($failed ? ', '.$failed.' could not be checked' : '').'.');
    }
}
