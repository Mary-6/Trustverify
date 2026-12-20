<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\UserStats;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $filter = (string) $request->query('filter', '');

        $query = UserStats::customers()
            ->with('wallet')
            ->withCount('orders')
            ->when($search !== '', fn ($q) => $q->where(function ($inner) use ($search) {
                $inner->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%');
                if (ctype_digit($search)) {
                    $inner->orWhere('id', (int) $search);
                }
            }));

        match ($filter) {
            'active' => UserStats::active($query),
            'inactive' => $query->whereNotIn('id', UserStats::active(UserStats::customers())->select('id')),
            'suspended' => $query->where('status', '!=', 'active'),
            'today' => $query->where('created_at', '>=', today()),
            'week' => $query->where('created_at', '>=', now()->startOfWeek()),
            'month' => $query->where('created_at', '>=', now()->startOfMonth()),
            default => null,
        };

        return view('admin.customers.index', [
            'customers' => $query->latest()->paginate(25)->withQueryString(),
            'userStats' => UserStats::overview(),
            'filter' => $filter,
        ]);
    }

    public function stats()
    {
        return response()->json(UserStats::overview())->header('Cache-Control', 'no-store');
    }

    public function show(User $user)
    {
        abort_unless($user->role === User::ROLE_CUSTOMER, 404);

        $user->load('wallet');

        return view('admin.customers.show', [
            'customer' => $user,
            'orders' => $user->orders()->with('product')->latest()->paginate(15, ['*'], 'orders_page'),
            'transactions' => $user->walletTransactions()->latest('id')->limit(15)->get(),
            'payments' => $user->payments()->latest()->limit(10)->get(),
            'summary' => [
                'orders' => $user->orders()->count(),
                'spent' => (float) $user->orders()->whereNotIn('status', ['refunded', 'failed', 'cancelled'])->sum('total_price'),
                'deposited' => (float) $user->walletTransactions()->where('type', 'deposit')->sum('amount'),
                'open_orders' => $user->orders()->whereIn('status', \App\Models\Order::OPEN_STATUSES)->count(),
            ],
        ]);
    }
}
