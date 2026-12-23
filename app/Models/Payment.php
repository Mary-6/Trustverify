<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';

    public const LABELS = [
        self::STATUS_PENDING => 'Pending',
        self::STATUS_SUCCESS => 'Successful',
        self::STATUS_FAILED => 'Failed',
        self::STATUS_EXPIRED => 'Expired',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    public const STYLES = [
        self::STATUS_PENDING => 'bg-amber-100 text-amber-800',
        self::STATUS_SUCCESS => 'bg-emerald-100 text-emerald-800',
        self::STATUS_FAILED => 'bg-red-100 text-red-700',
        self::STATUS_EXPIRED => 'bg-slate-200 text-slate-700',
        self::STATUS_CANCELLED => 'bg-slate-200 text-slate-700',
    ];

    public static function statusLabel(?string $status): string
    {
        return self::LABELS[$status] ?? ucfirst((string) $status);
    }

    public static function statusStyle(?string $status): string
    {
        return self::STYLES[$status] ?? 'bg-slate-100 text-slate-700';
    }

    protected $fillable = [
        'user_id',
        'wallet_id',
        'amount',
        'currency',
        'gateway',
        'method',
        'fee',
        'total_amount',
        'reference',
        'status',
        'idempotency_key',
        'payload',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'payload' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function totalPaid(): float
    {
        return (float) ($this->total_amount ?? $this->amount);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }
}
