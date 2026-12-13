<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\WalletTransaction;
use App\Support\AdminMetrics;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class FinanceController extends Controller
{
    public function deposits(Request $request)
    {
        $deposits = $this->transactionQuery($request)
            ->where('type', WalletTransaction::TYPE_DEPOSIT)
            ->paginate(30)
            ->withQueryString();

        return view('admin.finance.deposits', [
            'deposits' => $deposits,
            'totals' => [
                'today' => (float) WalletTransaction::where('type', WalletTransaction::TYPE_DEPOSIT)->whereDate('created_at', today())->sum('amount'),
                'month' => (float) WalletTransaction::where('type', WalletTransaction::TYPE_DEPOSIT)->where('created_at', '>=', now()->startOfMonth())->sum('amount'),
                'all' => (float) WalletTransaction::where('type', WalletTransaction::TYPE_DEPOSIT)->sum('amount'),
                'pending' => Payment::where('status', Payment::STATUS_PENDING)->count(),
            ],
        ]);
    }

    public function transactions(Request $request)
    {
        $types = [
            WalletTransaction::TYPE_DEPOSIT => 'Deposit',
            WalletTransaction::TYPE_PURCHASE => 'Purchase',
            WalletTransaction::TYPE_REFUND => 'Refund',
            WalletTransaction::TYPE_ADJUSTMENT => 'Adjustment',
            WalletTransaction::TYPE_REFERRAL => 'Referral',
            WalletTransaction::TYPE_REVERSAL => 'Reversal to MoMo',
        ];

        $transactions = $this->transactionQuery($request)
            ->when(isset($types[$request->query('type')]), fn ($q) => $q->where('type', $request->query('type')))
            ->paginate(30)
            ->withQueryString();

        return view('admin.finance.transactions', compact('transactions', 'types'));
    }

    public function reports(Request $request)
    {
        $from = $this->date($request->query('from'), now()->subDays(29))->startOfDay();
        $to = $this->date($request->query('to'), now())->endOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $range = fn () => Order::whereBetween('created_at', [$from, $to]);
        $totals = AdminMetrics::totals($range());

        $daily = AdminMetrics::earning($range())
            ->selectRaw('DATE(created_at) as day, COUNT(*) as orders, COALESCE(SUM(total_price), 0) as revenue, '.AdminMetrics::PROFIT_SQL.' as profit')
            ->groupByRaw('DATE(created_at)')
            ->orderByRaw('DATE(created_at) desc')
            ->get();

        $byType = AdminMetrics::earning($range())
            ->selectRaw('type, COUNT(*) as orders, COALESCE(SUM(total_price), 0) as revenue, '.AdminMetrics::PROFIT_SQL.' as profit')
            ->groupBy('type')
            ->get();

        $statuses = $range()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.finance.reports', [
            'from' => $from,
            'to' => $to,
            'totals' => $totals,
            'deposits' => (float) WalletTransaction::where('type', WalletTransaction::TYPE_DEPOSIT)->whereBetween('created_at', [$from, $to])->sum('amount'),
            'refunds' => (float) WalletTransaction::where('type', WalletTransaction::TYPE_REFUND)->whereBetween('created_at', [$from, $to])->sum('amount'),
            'daily' => $daily,
            'byType' => $byType,
            'statuses' => $statuses,
            'performance' => AdminMetrics::productPerformance($range(), 15),
        ]);
    }

    private function transactionQuery(Request $request)
    {
        return WalletTransaction::with('user')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($nested) => $nested->where('reference', 'like', $term)
                    ->orWhereHas('user', fn ($user) => $user->where('email', 'like', $term)->orWhere('name', 'like', $term)));
            })
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $this->date($request->query('from'), now())->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', $this->date($request->query('to'), now())->endOfDay()))
            ->latest('id');
    }

    private function date(mixed $value, Carbon $fallback): Carbon
    {
        try {
            return $value ? Carbon::parse((string) $value) : $fallback->copy();
        } catch (\Throwable) {
            return $fallback->copy();
        }
    }
}
