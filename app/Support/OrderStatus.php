<?php

namespace App\Support;

use App\Models\Order;

class OrderStatus
{
    public const LABELS = [
        Order::STATUS_PENDING => 'Pending',
        Order::STATUS_SUBMITTED => 'Pending',
        Order::STATUS_PROCESSING => 'Processing',
        Order::STATUS_IN_PROGRESS => 'In progress',
        Order::STATUS_COMPLETED => 'Completed',
        Order::STATUS_PARTIAL => 'Partially completed',
        Order::STATUS_CANCELLED => 'Cancelled',
        Order::STATUS_FAILED => 'Failed',
        Order::STATUS_REFUNDED => 'Refunded',
    ];

    public const STYLES = [
        Order::STATUS_PENDING => 'bg-amber-100 text-amber-800',
        Order::STATUS_SUBMITTED => 'bg-amber-100 text-amber-800',
        Order::STATUS_PROCESSING => 'bg-blue-100 text-blue-800',
        Order::STATUS_IN_PROGRESS => 'bg-indigo-100 text-indigo-800',
        Order::STATUS_COMPLETED => 'bg-emerald-100 text-emerald-800',
        Order::STATUS_PARTIAL => 'bg-teal-100 text-teal-800',
        Order::STATUS_CANCELLED => 'bg-slate-200 text-slate-700',
        Order::STATUS_FAILED => 'bg-red-100 text-red-700',
        Order::STATUS_REFUNDED => 'bg-purple-100 text-purple-800',
    ];

    /** Statuses customers can filter by; "submitted" is shown as Pending. */
    public const CUSTOMER_FILTERS = [
        Order::STATUS_PENDING,
        Order::STATUS_PROCESSING,
        Order::STATUS_IN_PROGRESS,
        Order::STATUS_COMPLETED,
        Order::STATUS_PARTIAL,
        Order::STATUS_CANCELLED,
        Order::STATUS_FAILED,
        Order::STATUS_REFUNDED,
    ];

    public const ALL = [
        Order::STATUS_PENDING,
        Order::STATUS_SUBMITTED,
        Order::STATUS_PROCESSING,
        Order::STATUS_IN_PROGRESS,
        Order::STATUS_COMPLETED,
        Order::STATUS_PARTIAL,
        Order::STATUS_CANCELLED,
        Order::STATUS_FAILED,
        Order::STATUS_REFUNDED,
    ];

    public static function label(?string $status): string
    {
        return self::LABELS[$status] ?? ucfirst(str_replace('_', ' ', (string) $status));
    }

    public static function style(?string $status): string
    {
        return self::STYLES[$status] ?? 'bg-slate-100 text-slate-700';
    }

    /** Local statuses matched by a customer filter value. */
    public static function filterStatuses(string $filter): array
    {
        return $filter === Order::STATUS_PENDING ? [Order::STATUS_PENDING, Order::STATUS_SUBMITTED] : [$filter];
    }
}
