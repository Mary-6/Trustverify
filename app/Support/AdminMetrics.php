<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;

class AdminMetrics
{
    public const SUCCESS_STATUSES = [Order::STATUS_COMPLETED, Order::STATUS_PARTIAL];

    public const ACTIVE_STATUSES = [Order::STATUS_PENDING, Order::STATUS_PROCESSING, Order::STATUS_SUBMITTED, Order::STATUS_IN_PROGRESS];

    public const FAILED_STATUSES = [Order::STATUS_FAILED, Order::STATUS_CANCELLED, Order::STATUS_REFUNDED];

    public const PROFIT_SQL = 'COALESCE(SUM(CASE WHEN unit_price > 0 AND supplier_cost IS NOT NULL THEN total_price - (total_price * supplier_cost / unit_price) ELSE 0 END), 0)';

    public static function earning(Builder $orders): Builder
    {
        return $orders->whereNotIn('status', self::FAILED_STATUSES);
    }

    public static function totals(Builder $orders): array
    {
        $row = self::earning($orders)
            ->selectRaw('COUNT(*) as orders, COALESCE(SUM(total_price), 0) as revenue, '.self::PROFIT_SQL.' as profit')
            ->first();

        return [
            'orders' => (int) ($row->orders ?? 0),
            'revenue' => (float) ($row->revenue ?? 0),
            'profit' => (float) ($row->profit ?? 0),
        ];
    }

    public static function productPerformance(Builder $orders, int $limit = 8)
    {
        return self::earning($orders)
            ->selectRaw('product_name, type, COUNT(*) as orders, COALESCE(SUM(total_price), 0) as revenue, '.self::PROFIT_SQL.' as profit')
            ->groupBy('product_name', 'type')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->get();
    }
}
