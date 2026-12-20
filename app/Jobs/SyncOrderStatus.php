<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\SupplierFulfillmentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncOrderStatus implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public int $orderId) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(SupplierFulfillmentService $fulfillment): void
    {
        $order = Order::with('product')->find($this->orderId);

        if ($order && ! $order->isTerminal() && $order->supplier_reference) {
            $fulfillment->syncStatus($order);
        }
    }
}
