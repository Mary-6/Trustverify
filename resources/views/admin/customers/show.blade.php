@extends('layouts.admin')

@section('title', $customer->name.' | Customers | Admin')

@section('content')
@php
    $cur = $customer->wallet?->currency ?? 'XAF';
    $money = fn ($value) => number_format((float) $value, 0).' '.$cur;
    $isActive = \App\Support\UserStats::active(\App\Support\UserStats::customers()->whereKey($customer->id))->exists();
@endphp
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <a href="{{ route('admin.customers.index') }}" class="text-sm font-bold text-brand-teal">← Customers</a>
            <h1 class="mt-2 truncate text-2xl font-extrabold text-brand-navy sm:text-3xl">{{ $customer->name }}</h1>
            <p class="mt-1 break-all text-sm text-brand-muted">{{ $customer->email }} · {{ $customer->phone ?: 'No phone' }} · ID {{ $customer->id }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <span class="rounded-full px-3 py-1.5 text-xs font-extrabold {{ $customer->status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700' }}">Account: {{ ucfirst($customer->status) }}</span>
            <span class="rounded-full px-3 py-1.5 text-xs font-extrabold {{ $isActive ? 'bg-blue-100 text-blue-800' : 'bg-slate-200 text-slate-700' }}">{{ $isActive ? 'Active in last 30 days' : 'Inactive' }}</span>
            <a href="{{ route('admin.reversals.create', $customer) }}" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-brand-navy hover:border-brand-teal">Reverse to MoMo</a>
        </div>
    </div>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @include('admin.partials.stat', ['label' => 'Wallet balance', 'value' => $money($customer->wallet?->balance ?? 0)])
        @include('admin.partials.stat', ['label' => 'Total deposited', 'value' => $money($summary['deposited'])])
        @include('admin.partials.stat', ['label' => 'Total spent', 'value' => $money($summary['spent'])])
        @include('admin.partials.stat', ['label' => 'Orders', 'value' => number_format($summary['orders']), 'hint' => $summary['open_orders'].' open'])
    </section>

    <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm shadow-sm">
        <dl class="grid gap-4 sm:grid-cols-3">
            <div><dt class="text-xs font-bold uppercase text-brand-muted">Registered</dt><dd class="mt-1 font-semibold">{{ $customer->created_at->format('M j, Y H:i') }} ({{ $customer->created_at->diffForHumans() }})</dd></div>
            <div><dt class="text-xs font-bold uppercase text-brand-muted">Last sign-in</dt><dd class="mt-1 font-semibold">{{ $customer->last_login_at ? $customer->last_login_at->format('M j, Y H:i') : 'Not recorded' }}</dd></div>
            <div><dt class="text-xs font-bold uppercase text-brand-muted">Email verified</dt><dd class="mt-1 font-semibold">{{ $customer->email_verified_at ? $customer->email_verified_at->format('M j, Y') : 'No' }}</dd></div>
        </dl>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <h2 class="border-b border-slate-100 px-5 py-4 font-extrabold text-brand-navy">Order history</h2>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-sm">
                <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase text-brand-muted"><tr><th class="px-5 py-3">Order</th><th class="px-5 py-3">Service</th><th class="px-5 py-3 text-right">Qty</th><th class="px-5 py-3 text-right">Total</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Date</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($orders as $order)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3"><a href="{{ route('admin.orders.show', $order) }}" class="font-bold text-brand-navy hover:text-brand-teal">{{ $order->order_number }}</a></td>
                            <td class="max-w-[260px] truncate px-5 py-3" title="{{ $order->product_name }}">{{ $order->product_name }}</td>
                            <td class="px-5 py-3 text-right">{{ number_format((float) $order->quantity) }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right font-semibold">{{ number_format((float) $order->total_price, 0) }} {{ $order->currency }}</td>
                            <td class="px-5 py-3"><span class="whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-bold {{ \App\Support\OrderStatus::style($order->status) }}">{{ \App\Support\OrderStatus::label($order->status) }}</span></td>
                            <td class="whitespace-nowrap px-5 py-3 text-brand-muted">{{ $order->created_at->format('M j, Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-10 text-center text-brand-muted">No orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $orders->links() }}</div>
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <div class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <h2 class="border-b border-slate-100 px-5 py-4 font-extrabold text-brand-navy">Recent wallet transactions</h2>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[480px] text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase text-brand-muted"><tr><th class="px-5 py-3">Date</th><th class="px-5 py-3">Type</th><th class="px-5 py-3 text-right">Amount</th><th class="px-5 py-3 text-right">Balance</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($transactions as $tx)
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3 text-brand-muted">{{ $tx->created_at->format('M j, H:i') }}</td>
                                <td class="px-5 py-3 font-semibold">{{ ucfirst($tx->type) }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right font-bold {{ in_array($tx->type, ['purchase', 'reversal'], true) ? 'text-red-600' : 'text-emerald-700' }}">{{ in_array($tx->type, ['purchase', 'reversal'], true) ? '−' : '+' }}{{ number_format(abs((float) $tx->amount), 0) }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right">{{ number_format((float) $tx->balance_after, 0) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-8 text-center text-brand-muted">No transactions.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <h2 class="border-b border-slate-100 px-5 py-4 font-extrabold text-brand-navy">Recent deposits</h2>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[480px] text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase text-brand-muted"><tr><th class="px-5 py-3">Date</th><th class="px-5 py-3 text-right">Deposit</th><th class="px-5 py-3 text-right">Fee</th><th class="px-5 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($payments as $payment)
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3 text-brand-muted">{{ $payment->created_at->format('M j, H:i') }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right font-semibold">{{ number_format((float) $payment->amount, 0) }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right">{{ number_format((float) $payment->fee, 0) }}</td>
                                <td class="px-5 py-3"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-700">{{ $payment->status }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-8 text-center text-brand-muted">No deposits.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
