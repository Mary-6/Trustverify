<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_HIDDEN = 'hidden';

    public const STATUSES = [self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_REJECTED, self::STATUS_HIDDEN];

    /** Orders a customer can review: delivered in full or in part. */
    public const REVIEWABLE_ORDER_STATUSES = [Order::STATUS_COMPLETED, Order::STATUS_PARTIAL];

    protected $fillable = ['user_id', 'order_id', 'display_name', 'rating', 'body', 'service_label', 'status', 'moderated_by', 'moderated_at', 'is_sample'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'moderated_at' => 'datetime', 'is_sample' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function scopeGenuine(Builder $query): Builder
    {
        return $query->where('is_sample', false);
    }

    public static function displayNameFor(User $user): string
    {
        $parts = preg_split('/\s+/', trim((string) $user->name)) ?: [];
        $first = $parts[0] ?? 'Customer';
        $last = count($parts) > 1 ? mb_strtoupper(mb_substr(end($parts), 0, 1)).'.' : '';

        return trim($first.' '.$last);
    }
}
