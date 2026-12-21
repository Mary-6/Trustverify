<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'order_number',
        'user_id',
        'product_id',
        'type',
        'product_name',
        'quantity',
        'unit_price',
        'total_price',
        'currency',
        'supplier_cost',
        'status',
        'supplier_reference',
        'supplier_status',
        'idempotency_key',
        'payload',
        'delivery_data',
        'customer_notes',
        'admin_notes',
        'paid_at',
        'submitted_at',
        'completed_at',
        'cancelled_at',
        'processing_started_at',
        'in_progress_at',
        'expected_start_by',
        'expected_complete_by',
        'last_synced_at',
        'sync_failures',
        'sync_error',
        'supplier_response',
    ];

    public const OPEN_STATUSES = [self::STATUS_PENDING, self::STATUS_SUBMITTED, self::STATUS_PROCESSING, self::STATUS_IN_PROGRESS];

    public const TERMINAL_STATUSES = [self::STATUS_COMPLETED, self::STATUS_PARTIAL, self::STATUS_FAILED, self::STATUS_CANCELLED, self::STATUS_REFUNDED];

    /** Extra time allowed past the supplier's own estimate before an order is flagged as delayed. */
    public const START_GRACE_MINUTES = 30;
    public const COMPLETE_GRACE_MINUTES = 60;
    public const STUCK_HOURS_WITHOUT_ESTIMATE = 48;

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'delivery_data' => 'encrypted:array',
            'unit_price' => 'decimal:2',
            'total_price' => 'decimal:2',
            'supplier_cost' => 'decimal:2',
            'paid_at' => 'datetime',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'processing_started_at' => 'datetime',
            'in_progress_at' => 'datetime',
            'expected_start_by' => 'datetime',
            'expected_complete_by' => 'datetime',
            'last_synced_at' => 'datetime',
            'sync_failures' => 'integer',
            'supplier_response' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest();
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    public function scopeDelayed(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES)
            ->whereNotNull('supplier_reference')
            ->where(function (Builder $q) {
                $q->where(fn (Builder $q) => $q->whereNull('processing_started_at')->where('expected_start_by', '<', now()->subMinutes(self::START_GRACE_MINUTES)))
                    ->orWhere('expected_complete_by', '<', now()->subMinutes(self::COMPLETE_GRACE_MINUTES))
                    ->orWhere(fn (Builder $q) => $q->whereNull('expected_complete_by')->whereNull('expected_start_by')->where('submitted_at', '<', now()->subHours(self::STUCK_HOURS_WITHOUT_ESTIMATE)));
            });
    }

    public function delayReason(): ?string
    {
        if ($this->isTerminal() || ! $this->supplier_reference) {
            return null;
        }

        if (! $this->processing_started_at && $this->expected_start_by && $this->expected_start_by->lt(now()->subMinutes(self::START_GRACE_MINUTES))) {
            return 'Not started; supplier estimate was '.$this->expected_start_by->format('M j, H:i');
        }

        if ($this->expected_complete_by && $this->expected_complete_by->lt(now()->subMinutes(self::COMPLETE_GRACE_MINUTES))) {
            return 'Past estimated completion ('.$this->expected_complete_by->format('M j, H:i').')';
        }

        if (! $this->expected_start_by && ! $this->expected_complete_by && $this->submitted_at && $this->submitted_at->lt(now()->subHours(self::STUCK_HOURS_WITHOUT_ESTIMATE))) {
            return 'Open for more than '.self::STUCK_HOURS_WITHOUT_ESTIMATE.' hours';
        }

        return null;
    }

    /** SMM orders that were paid but never received a supplier order ID. */
    public function scopeRetryableSubmission(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('type', 'smm_service')
            ->whereIn('status', [self::STATUS_PENDING, self::STATUS_PROCESSING])
            ->where(fn ($q) => $q->whereNull('supplier_reference')->orWhere('supplier_reference', ''))
            ->whereNotNull('submitted_at')
            ->whereNotNull('sync_error');
    }
}
