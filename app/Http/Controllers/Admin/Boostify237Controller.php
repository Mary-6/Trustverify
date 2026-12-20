<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\SupplierLog;
use App\Services\SupplierFulfillmentService;
use App\Services\SupplierStatusService;
use Illuminate\Support\Facades\Cache;
use Throwable;

class Boostify237Controller extends Controller
{
    private const KEY = 'boostify237';

    public function show(SupplierStatusService $suppliers)
    {
        $provider = collect($suppliers->providers())->firstWhere('key', self::KEY);
        $products = Product::where(fn ($query) => $query->where('supplier_adapter', self::KEY)->orWhere('supplier', self::KEY));
        $orders = Order::whereHas('product', fn ($query) => $query->where('supplier_adapter', self::KEY)->orWhere('supplier', self::KEY));

        $billable = (clone $orders)->whereNotIn('status', [Order::STATUS_FAILED, Order::STATUS_CANCELLED, Order::STATUS_REFUNDED])->get(['quantity', 'total_price', 'supplier_cost', 'delivery_data']);
        $expenses = $billable->sum(fn (Order $order) => (float) $order->supplier_cost * $order->quantity / 1000);
        $revenue = $billable->sum(fn (Order $order) => (float) $order->total_price - (float) (($order->delivery_data ?? [])['partial_refund'] ?? 0));

        return view('admin.suppliers.boostify237', [
            'provider' => $provider,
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
            'supplierErrors' => SupplierLog::where(fn ($query) => $query->where('supplier', self::KEY)->orWhere('adapter', self::KEY))
                ->where('status', 'failed')->latest()->limit(10)->get(),
        ]);
    }

    public function syncOrders(SupplierFulfillmentService $fulfillment)
    {
        $checked = 0;
        $failed = 0;

        Order::with('product')
            ->whereHas('product', fn ($query) => $query->where('supplier_adapter', self::KEY)->orWhere('supplier', self::KEY))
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

        Cache::forget('supplier-status:balance:'.self::KEY);

        return back()->with('status', 'Checked '.$checked.' open Boostify237 orders'.($failed ? ', '.$failed.' could not be checked' : '').'.');
    }
}
