@extends('layouts.admin')

@section('title', $panelLabel.' | TrustVerifySMS')

@section('content')
@php
    $money = fn ($value) => number_format((float) $value, 2).' XAF';
    $connection = $provider['connection_status'] ?? 'unknown';
    $connectionStyles = ['connected' => 'bg-emerald-100 text-emerald-700', 'failed' => 'bg-red-100 text-red-700'];
    $statusStyles = ['completed' => 'bg-emerald-100 text-emerald-700', 'failed' => 'bg-red-100 text-red-700', 'cancelled' => 'bg-red-100 text-red-700', 'refunded' => 'bg-slate-100 text-slate-700'];
@endphp
<div class="space-y-6">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <a href="{{ route('admin.suppliers.index') }}" class="text-sm font-bold text-brand-teal">← Suppliers</a>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-extrabold text-brand-navy sm:text-3xl">{{ $panelLabel }}</h1>
                <span class="rounded-full px-2.5 py-1 text-xs font-extrabold {{ $connectionStyles[$connection] ?? 'bg-amber-100 text-amber-800' }}">{{ str_replace('_', ' ', ucfirst($connection)) }}</span>
            </div>
            <p class="mt-1 text-sm text-brand-muted">SMM supplier: services, orders, spend and errors.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.providers.toggle', $panel) }}" onsubmit="return confirm('{{ $provider['enabled'] ? 'Switch off '.$panelLabel.'? Its services will be hidden from customers and no new orders will be sent to it. Open orders keep updating.' : 'Switch on '.$panelLabel.'?' }}')">@csrf<button class="rounded-xl px-3 py-2 text-xs font-extrabold {{ $provider['enabled'] ? 'bg-emerald-600 text-white hover:bg-emerald-700' : 'bg-slate-200 text-slate-700 hover:bg-slate-300 dark:bg-slate-700 dark:text-slate-100' }}">{{ $provider['enabled'] ? 'On · switch off' : 'Off · switch on' }}</button></form>
            <form method="POST" action="{{ route('admin.suppliers.test', $panel) }}">@csrf<button class="rounded-xl bg-brand-navy px-3 py-2 text-xs font-extrabold text-white">Test connection</button></form>
            <form method="POST" action="{{ route('admin.suppliers.sync', $panel) }}">@csrf<button class="rounded-xl bg-brand-teal px-3 py-2 text-xs font-extrabold text-brand-navy">Sync services</button></form>
            <form method="POST" action="{{ route('admin.suppliers.panel.sync-orders', $panel) }}">@csrf<button class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-extrabold text-brand-navy">Sync order statuses</button></form>
            <a href="{{ route('admin.service-management.smm-catalogue.index', ['panel' => $panel]) }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-extrabold text-brand-navy">Choose services</a>
            <a href="{{ route('admin.smm-orders.index') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-extrabold text-brand-navy">Order monitor</a>
            <a href="{{ route('admin.products.index', ['supplier' => $panel]) }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-extrabold text-brand-navy">Prices</a>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
        @foreach([
            ['Balance', $provider['balance'] !== null ? number_format((float) $provider['balance'], 2).' '.($provider['balance_currency'] ?? 'XAF') : 'Unavailable'],
            ['Imported services', number_format($stats['imported'])],
            ['Active services', number_format($stats['active'])],
            ['Total orders', number_format($stats['orders'])],
            ['Pending orders', number_format($stats['pending'])],
            ['In progress', number_format($stats['in_progress'])],
            ['Completed orders', number_format($stats['completed'])],
            ['Partial', number_format($stats['partial'])],
            ['Failed / refunded', number_format($stats['failed'])],
            ['Supplier spend', $money($stats['expenses'])],
            ['Sales', $money($stats['revenue'])],
            ['Estimated profit', $money($stats['profit'])],
        ] as [$label, $value])
            <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-bold uppercase text-brand-muted">{{ $label }}</p>
                <p class="mt-1 truncate text-lg font-extrabold text-brand-navy" title="{{ $value }}">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <div class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <h2 class="border-b border-slate-100 px-5 py-4 font-extrabold text-brand-navy">Recent orders</h2>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[460px] text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase text-brand-muted"><tr><th class="px-5 py-3">Order</th><th class="px-5 py-3">Customer</th><th class="px-5 py-3 text-right">Total</th><th class="px-5 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($recentOrders as $order)
                            <tr>
                                <td class="px-5 py-3"><a href="{{ route('admin.orders.show', $order) }}" class="font-bold text-brand-navy hover:text-brand-teal">{{ $order->order_number }}</a><p class="max-w-[220px] truncate text-xs text-brand-muted">{{ $order->product_name }}</p></td>
                                <td class="px-5 py-3 text-brand-muted">{{ $order->user?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right font-semibold">{{ $money($order->total_price) }}</td>
                                <td class="px-5 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-bold {{ \App\Support\OrderStatus::style($order->status) }}">{{ \App\Support\OrderStatus::label($order->status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-10 text-center text-brand-muted">No {{ $panelLabel }} orders yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <h2 class="font-extrabold text-brand-navy">Recent errors</h2>
                <a href="{{ route('admin.supplier-logs.index', ['supplier' => $panel]) }}" class="text-sm font-bold text-brand-teal">All logs</a>
            </div>
            <ul class="divide-y divide-slate-100">
                @forelse($supplierErrors as $log)
                    <li class="px-5 py-3 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2"><span class="font-bold text-brand-navy">{{ $log->action }}</span><span class="text-xs text-brand-muted">{{ $log->created_at?->diffForHumans() }}</span></div>
                        <p class="mt-1 break-words text-xs text-red-600">{{ \Illuminate\Support\Str::limit($log->error_message ?: 'HTTP '.$log->http_status, 200) }}</p>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-sm text-brand-muted">No errors logged.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
