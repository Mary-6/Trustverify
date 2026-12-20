<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class UserStats
{
    public const ACTIVE_DAYS = 30;

    public static function customers(): Builder
    {
        return User::query()->where('role', User::ROLE_CUSTOMER);
    }

    /** Active = account not suspended and signed in, ordered or used the wallet in the last 30 days. */
    public static function active(Builder $query): Builder
    {
        $since = now()->subDays(self::ACTIVE_DAYS);

        return $query->where('status', 'active')->where(function (Builder $q) use ($since) {
            $q->where('last_login_at', '>=', $since)
                ->orWhereHas('orders', fn (Builder $o) => $o->where('created_at', '>=', $since))
                ->orWhereHas('walletTransactions', fn (Builder $t) => $t->where('created_at', '>=', $since));
        });
    }

    public static function overview(): array
    {
        $total = self::customers()->count();
        $active = self::active(self::customers())->count();

        return [
            'total' => $total,
            'active' => $active,
            'inactive' => max(0, $total - $active),
            'suspended' => self::customers()->where('status', '!=', 'active')->count(),
            'today' => self::customers()->where('created_at', '>=', today())->count(),
            'week' => self::customers()->where('created_at', '>=', now()->startOfWeek())->count(),
            'month' => self::customers()->where('created_at', '>=', now()->startOfMonth())->count(),
            'updated_at' => now()->format('H:i:s'),
        ];
    }
}
