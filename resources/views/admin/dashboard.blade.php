@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
@php
    $cur = $stats['currency'];
    $money = fn ($value) => number_format((float) $value, 0).' '.$cur;
    $statusStyles = [
        'pending' => 'bg-amber-100 text-amber-800', 'processing' => 'bg-blue-100 text-blue-800', 'submitted' => 'bg-indigo-100 text-indigo-800',
        'completed' => 'bg-emerald-100 text-emerald-800', 'failed' => 'bg-red-100 text-red-700', 'cancelled' => 'bg-slate-200 text-slate-700', 'refunded' => 'bg-purple-100 text-purple-800',
    ] + \App\Support\OrderStatus::STYLES;
    $txStyles = ['deposit' => 'text-emerald-700', 'refund' => 'text-emerald-700', 'referral' => 'text-emerald-700', 'purchase' => 'text-red-600', 'reversal' => 'text-red-600', 'adjustment' => 'text-brand-navy'];
    $connectionStyles = ['connected' => 'bg-emerald-100 text-emerald-700', 'balance_unavailable' => 'bg-sky-100 text-sky-700', 'connection_failed' => 'bg-red-100 text-red-700', 'not_configured' => 'bg-red-100 text-red-700', 'disabled' => 'bg-amber-100 text-amber-700', 'not_tested' => 'bg-slate-100 text-slate-700'];
    $connectionLabels = ['connected' => 'Connected', 'balance_unavailable' => 'Balance unavailable', 'connection_failed' => 'Connection failed', 'not_configured' => 'Not configured', 'disabled' => 'Disabled', 'not_tested' => 'Not tested'];
@endphp

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.2em] text-brand-teal">{{ now()->format('l, j F Y') }}</p>
            <h1 class="mt-1 text-2xl font-extrabold text-brand-navy sm:text-3xl">Dashboard</h1>
            <p class="mt-1 text-sm text-brand-muted">Revenue, orders, customers and suppliers at a glance.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.reports.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-brand-navy shadow-sm hover:border-brand-teal">Reports</a>
            <a href="{{ route('admin.products.index') }}" class="rounded-xl bg-brand-navy px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-navy-light">Manage products</a>
        </div>
    </div>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @include('admin.partials.stat', ['label' => 'Total revenue', 'value' => $money($stats['revenue']), 'hint' => $money($stats['month_revenue']).' in '.$stats['month_label'], 'href' => route('admin.reports.index')])
        @include('admin.partials.stat', ['label' => 'Total profit', 'value' => $money($stats['profit']), 'hint' => $money($stats['month_profit']).' this month', 'tone' => 'text-emerald-700', 'href' => route('admin.reports.index')])
        @include('admin.partials.stat', ['label' => 'Customer balances', 'value' => $money($stats['customer_balances']), 'hint' => number_format($stats['customers']).' customers', 'href' => route('admin.customers.index')])
        @include('admin.partials.stat', ['label' => 'Deposits this month', 'value' => $money($stats['deposits_month']), 'hint' => $stats['pending_payments'].' pending payments', 'href' => route('admin.deposits.index')])
        @include('admin.partials.stat', ['label' => 'Total orders', 'value' => number_format($stats['orders']), 'hint' => number_format($stats['active_products']).' active products', 'href' => route('admin.orders.index')])
        @include('admin.partials.stat', ['label' => 'Successful orders', 'value' => number_format($stats['successful_orders']), 'tone' => 'text-emerald-700', 'href' => route('admin.orders.index', ['status' => 'completed'])])
        @include('admin.partials.stat', ['label' => 'Pending orders', 'value' => number_format($stats['pending_orders']), 'hint' => 'Pending, processing or in progress', 'tone' => 'text-amber-700', 'href' => route('admin.orders.index', ['status' => 'pending'])])
        @include('admin.partials.stat', ['label' => 'Failed orders', 'value' => number_format($stats['failed_orders']), 'hint' => 'Failed, cancelled or refunded', 'tone' => 'text-red-600', 'href' => route('admin.orders.index', ['status' => 'failed'])])
    </section>

    <section class="space-y-3" aria-label="Social media orders">
        <div class="flex items-center justify-between gap-3">
            <h2 class="text-lg font-extrabold text-brand-navy">Social media orders</h2>
            <a href="{{ route('admin.smm-orders.index') }}" class="text-sm font-bold text-brand-teal">Open monitor →</a>
        </div>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @include('admin.partials.stat', ['label' => 'Total', 'value' => number_format($social['orders']), 'href' => route('admin.smm-orders.index')])
            @include('admin.partials.stat', ['label' => 'Completed', 'value' => number_format($social['completed']), 'tone' => 'text-emerald-700', 'href' => route('admin.smm-orders.index', ['view' => 'completed'])])
            @include('admin.partials.stat', ['label' => 'Processing', 'value' => number_format($social['processing']), 'hint' => 'Pending to in progress', 'tone' => 'text-blue-700', 'href' => route('admin.smm-orders.index', ['view' => 'processing'])])
            @include('admin.partials.stat', ['label' => 'Partially completed', 'value' => number_format($social['partial']), 'tone' => 'text-teal-700', 'href' => route('admin.smm-orders.index', ['view' => 'partial'])])
            @include('admin.partials.stat', ['label' => 'Failed / cancelled', 'value' => number_format($social['failed']), 'tone' => 'text-red-600', 'href' => route('admin.smm-orders.index', ['view' => 'failed'])])
            @include('admin.partials.stat', ['label' => 'Total refunded', 'value' => $money($social['refunded']), 'hint' => 'All order refunds to wallets', 'tone' => 'text-purple-700', 'href' => route('admin.transactions.index')])
        </div>
    </section>

    @include('admin.partials.user-stats')

    <section class="min-w-0 rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <h2 class="text-lg font-extrabold text-brand-navy">Suppliers</h2>
            <a href="{{ route('admin.suppliers.index') }}" class="text-sm font-bold text-brand-teal">Manage →</a>
        </div>
        <div class="grid divide-y divide-slate-100 sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4">
            @foreach($providers as $provider)
                <div class="p-5 sm:border-r sm:border-slate-100 last:border-r-0">
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-extrabold text-brand-navy">{{ $provider['label'] }}</p>
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-extrabold {{ $connectionStyles[$provider['connection_status']] ?? $connectionStyles['not_tested'] }}">{{ $connectionLabels[$provider['connection_status']] ?? 'Not tested' }}</span>
                    </div>
                    <p class="mt-2 text-lg font-extrabold text-brand-navy">{{ $provider['balance'] !== null ? number_format($provider['balance'], 2).' '.$provider['balance_currency'] : '—' }}</p>
                    <p class="text-xs text-brand-muted">{{ $provider['type'] }} · {{ number_format($provider['services']) }} services · {{ number_format($provider['orders']) }} orders</p>
                </div>
            @endforeach
        </div>
    </section>

    <section class="grid gap-6 xl:grid-cols-3">
        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white shadow-sm xl:col-span-2">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <h2 class="text-lg font-extrabold text-brand-navy">Recent orders</h2>
                <a href="{{ route('admin.orders.index') }}" class="text-sm font-bold text-brand-teal">View all →</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase tracking-wider text-brand-muted"><tr><th class="px-5 py-3">Order</th><th class="px-5 py-3">Customer</th><th class="px-5 py-3">Product</th><th class="px-5 py-3 text-right">Total</th><th class="px-5 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($recentOrders as $order)
                            <tr class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-extrabold"><a href="{{ route('admin.orders.show', $order) }}" class="text-brand-navy hover:text-brand-teal">{{ $order->order_number }}</a><p class="text-xs font-normal text-brand-muted">{{ $order->created_at->diffForHumans() }}</p></td>
                                <td class="px-5 py-3 text-brand-muted">{{ $order->user?->email ?? '—' }}</td>
                                <td class="max-w-[220px] truncate px-5 py-3 font-semibold">{{ $order->product_name }}</td>
                                <td class="px-5 py-3 text-right font-extrabold text-brand-navy">{{ number_format((float) $order->total_price, 0) }} {{ $order->currency }}</td>
                                <td class="px-5 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-extrabold {{ $statusStyles[$order->status] ?? 'bg-slate-100 text-slate-700' }}">{{ \App\Support\OrderStatus::label($order->status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-10 text-center text-brand-muted">No orders yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <h2 class="text-lg font-extrabold text-brand-navy">New customers</h2>
                <a href="{{ route('admin.customers.index') }}" class="text-sm font-bold text-brand-teal">View all →</a>
            </div>
            <ul class="divide-y divide-slate-100">
                @forelse($recentCustomers as $customer)
                    <li class="flex items-center justify-between gap-3 px-5 py-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-brand-navy">{{ $customer->name }}</p>
                            <p class="truncate text-xs text-brand-muted">{{ $customer->email }} · {{ $customer->created_at->diffForHumans() }}</p>
                        </div>
                        <span class="shrink-0 text-sm font-extrabold text-brand-navy">{{ number_format((float) ($customer->wallet?->balance ?? 0), 0) }} {{ $cur }}</span>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-sm text-brand-muted">No customers yet.</li>
                @endforelse
            </ul>
        </div>
    </section>

    <section class="grid gap-6 xl:grid-cols-2">
        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <h2 class="text-lg font-extrabold text-brand-navy">Recent transactions</h2>
                <a href="{{ route('admin.transactions.index') }}" class="text-sm font-bold text-brand-teal">View all →</a>
            </div>
            <ul class="divide-y divide-slate-100">
                @forelse($recentTransactions as $tx)
                    <li class="flex items-center justify-between gap-3 px-5 py-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-brand-navy">{{ ucfirst($tx->type) }} · {{ $tx->user?->email ?? '—' }}</p>
                            <p class="truncate text-xs text-brand-muted">{{ $tx->reference ?: 'No reference' }} · {{ $tx->created_at->diffForHumans() }}</p>
                        </div>
                        <span class="shrink-0 text-sm font-extrabold {{ $txStyles[$tx->type] ?? 'text-brand-navy' }}">{{ in_array($tx->type, ['purchase', 'reversal'], true) ? '−' : '+' }}{{ number_format(abs((float) $tx->amount), 0) }} {{ $tx->currency }}</span>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-sm text-brand-muted">No transactions yet.</li>
                @endforelse
            </ul>
        </div>

        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <h2 class="text-lg font-extrabold text-brand-navy">Product performance</h2>
                <a href="{{ route('admin.reports.index') }}" class="text-sm font-bold text-brand-teal">Reports →</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[480px] text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase tracking-wider text-brand-muted"><tr><th class="px-5 py-3">Product</th><th class="px-5 py-3 text-right">Orders</th><th class="px-5 py-3 text-right">Revenue</th><th class="px-5 py-3 text-right">Profit</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($performance as $row)
                            <tr>
                                <td class="max-w-[240px] truncate px-5 py-3 font-semibold">{{ $row->product_name }}</td>
                                <td class="px-5 py-3 text-right">{{ number_format($row->orders) }}</td>
                                <td class="px-5 py-3 text-right font-bold text-brand-navy">{{ $money($row->revenue) }}</td>
                                <td class="px-5 py-3 text-right font-bold text-emerald-700">{{ $money($row->profit) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-10 text-center text-brand-muted">Sales will appear here once customers order.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    @if($stats['open_tickets'] || $stats['new_messages'])
        <section class="flex flex-wrap gap-3">
            @if($stats['open_tickets'])<a href="{{ route('admin.tickets.index') }}" class="rounded-xl bg-amber-50 px-4 py-2 text-sm font-bold text-amber-800">{{ $stats['open_tickets'] }} open support tickets →</a>@endif
            @if($stats['new_messages'])<a href="{{ route('admin.contact-messages.index') }}" class="rounded-xl bg-sky-50 px-4 py-2 text-sm font-bold text-sky-800">{{ $stats['new_messages'] }} new contact messages →</a>@endif
        </section>
    @endif
</div>
@endsection
