<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\SettingsService;
use App\Services\SupplierStatusService;
use App\Support\AdminMetrics;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(SupplierStatusService $suppliers)
    {
        $currency = strtoupper((string) app(SettingsService::class)->get('general.primary_currency', 'XAF'));
        $totals = AdminMetrics::totals(Order::where('currency', $currency));
        $month = AdminMetrics::totals(Order::where('currency', $currency)->where('created_at', '>=', now()->startOfMonth()));

        return view('admin.dashboard', [
            'stats' => [
                'currency' => $currency,
                'revenue' => $totals['revenue'],
                'profit' => $totals['profit'],
                'month_revenue' => $month['revenue'],
                'month_profit' => $month['profit'],
                'month_label' => now()->format('F Y'),
                'customer_balances' => (float) Wallet::where('currency', $currency)->sum('balance'),
                'orders' => Order::count(),
                'successful_orders' => Order::whereIn('status', AdminMetrics::SUCCESS_STATUSES)->count(),
                'pending_orders' => Order::whereIn('status', AdminMetrics::ACTIVE_STATUSES)->count(),
                'failed_orders' => Order::whereIn('status', AdminMetrics::FAILED_STATUSES)->count(),
                'customers' => User::where('role', User::ROLE_CUSTOMER)->count(),
                'active_products' => Product::active()->count(),
                'pending_payments' => Payment::where('status', Payment::STATUS_PENDING)->count(),
                'deposits_month' => (float) WalletTransaction::where('type', WalletTransaction::TYPE_DEPOSIT)->where('created_at', '>=', now()->startOfMonth())->sum('amount'),
                'open_tickets' => SupportTicket::whereIn('status', ['open', 'pending'])->count(),
                'new_messages' => ContactMessage::where('status', 'new')->count(),
            ],
            'social' => $this->socialStats(),
            'userStats' => \App\Support\UserStats::overview(),
            'providers' => $suppliers->providers(),
            'recentOrders' => Order::with('user')->latest('id')->limit(8)->get(),
            'recentTransactions' => WalletTransaction::with('user')->latest('id')->limit(8)->get(),
            'recentCustomers' => User::where('role', User::ROLE_CUSTOMER)->with('wallet')->latest('id')->limit(6)->get(),
            'performance' => AdminMetrics::productPerformance(Order::where('currency', $currency), 6),
        ]);
    }

    private function socialStats(): array
    {
        $smm = fn () => Order::where('type', 'smm_service');

        return [
            'orders' => $smm()->count(),
            'completed' => $smm()->where('status', Order::STATUS_COMPLETED)->count(),
            'processing' => $smm()->whereIn('status', Order::OPEN_STATUSES)->count(),
            'partial' => $smm()->where('status', Order::STATUS_PARTIAL)->count(),
            'failed' => $smm()->whereIn('status', [Order::STATUS_FAILED, Order::STATUS_CANCELLED, Order::STATUS_REFUNDED])->count(),
            'refunded' => (float) WalletTransaction::where('type', WalletTransaction::TYPE_REFUND)->sum('amount'),
        ];
    }

    public function toggleProvider(Request $request, string $provider, SettingsService $settings)
    {
        $providers = ['manual', 'textverified', 'herosms', 'boostify237', 'justanotherpanel'];
        abort_unless(in_array($provider, $providers, true), 404);

        $current = (bool) $settings->get('supplier.'.$provider.'_enabled', true);
        $settings->set('supplier.'.$provider.'_enabled', ! $current, 'boolean', 'supplier');

        $label = \App\Support\SmmPanel::isPanel($provider) ? \App\Support\SmmPanel::label($provider) : ucfirst($provider);

        return back()->with('status', $label.' '.($current ? 'switched off' : 'switched on').'.');
    }
}
