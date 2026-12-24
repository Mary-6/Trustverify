@extends('layouts.admin')

@section('title', 'SMM order monitor | Admin')

@section('content')
@php
    $cards = [
        ['', 'Total SMM orders', $stats['total'], 'text-brand-navy'],
        ['pending', 'Pending', $stats['pending'], 'text-amber-700'],
        ['processing', 'Processing', $stats['processing'], 'text-blue-700'],
        ['in_progress', 'In progress', $stats['in_progress'], 'text-indigo-700'],
        ['completed', 'Completed', $stats['completed'], 'text-emerald-700'],
        ['partial', 'Partial', $stats['partial'], 'text-teal-700'],
        ['failed', 'Failed', $stats['failed'], 'text-red-600'],
        ['cancelled', 'Cancelled', $stats['cancelled'], 'text-slate-600'],
        ['refunded', 'Refunded', $stats['refunded_orders'], 'text-purple-700'],
        ['delayed', 'Past estimate', $stats['delayed'], 'text-amber-700'],
        ['errors', 'Sync errors', $stats['errors'], 'text-red-600'],
        ['retry', 'Needs resubmission', $stats['retry'], 'text-red-600'],
    ];
    $schedulerStale = ! $lastRun || $lastRun->lt(now()->subMinutes(5));
@endphp
<div class="space-y-6">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-extrabold text-brand-navy sm:text-3xl">SMM order monitor</h1>
            <p class="mt-1 text-sm text-brand-muted">Supplier order IDs, live status, delivery progress, delays and sync errors.</p>
        </div>
        <form method="POST" action="{{ route('admin.smm-orders.sync') }}">@csrf<button class="rounded-xl bg-brand-navy px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-navy-light">Sync all open orders now</button></form>
    </div>

    <div class="rounded-2xl border px-4 py-3 text-sm font-semibold {{ $schedulerStale ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-800' }}">
        @if($lastRun)
            Automatic status sync last ran {{ $lastRun->diffForHumans() }} ({{ $lastRun->format('M j, H:i:s') }}).
        @else
            Automatic status sync has not run yet.
        @endif
        <span class="block font-normal">Last successful supplier status update: {{ $lastSuccess ? $lastSuccess->diffForHumans().' ('.$lastSuccess->format('M j, H:i:s').')' : 'none yet' }}.</span>
        @if($schedulerStale)
            Statuses only update automatically when the server cron runs <code class="font-mono">php artisan schedule:run</code> every minute.
        @endif
    </div>

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-2">
        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><p class="truncate text-xs font-bold uppercase tracking-wider text-brand-muted">Social media revenue (kept)</p><p class="mt-2 text-xl font-extrabold text-emerald-700 sm:text-2xl">{{ number_format($stats['revenue'] - $stats['refunded'], 0) }} XAF</p><p class="text-xs text-brand-muted">Paid orders minus refunds</p></div>
        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><p class="truncate text-xs font-bold uppercase tracking-wider text-brand-muted">Total refunded</p><p class="mt-2 text-xl font-extrabold text-purple-700 sm:text-2xl">{{ number_format($stats['refunded'], 0) }} XAF</p><p class="text-xs text-brand-muted">Full and partial refunds to wallets</p></div>
    </section>

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        @foreach($cards as [$key, $label, $value, $tone])
            <a href="{{ route('admin.smm-orders.index', array_filter(['view' => $key, 'q' => $search])) }}" class="block min-w-0 rounded-2xl border bg-white p-4 shadow-sm transition hover:border-brand-teal/60 {{ $view === $key ? 'border-brand-teal ring-2 ring-brand-teal/30' : 'border-slate-200' }}">
                <p class="truncate text-xs font-bold uppercase tracking-wider text-brand-muted">{{ $label }}</p>
                <p class="mt-2 text-xl font-extrabold {{ $tone }} sm:text-2xl">{{ number_format($value) }}</p>
            </a>
        @endforeach
    </section>

    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <form method="GET" class="mb-4 flex flex-wrap gap-2">
            <input type="hidden" name="view" value="{{ $view }}">
            <input type="text" name="q" value="{{ $search }}" placeholder="Order no., supplier ID or customer" class="min-w-0 flex-1 rounded-xl border-slate-300 px-4 py-2 text-sm sm:max-w-sm">
            <button class="rounded-xl bg-brand-navy px-4 py-2 text-sm font-bold text-white">Search</button>
            @if($view || $search)<a href="{{ route('admin.smm-orders.index') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-brand-navy">Clear</a>@endif
        </form>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px] text-sm">
                <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase tracking-wider text-brand-muted">
                    <tr><th class="px-3 py-3">Order</th><th class="px-3 py-3">Customer</th><th class="px-3 py-3">Supplier ID</th><th class="px-3 py-3">Status</th><th class="px-3 py-3">Progress</th><th class="px-3 py-3">Timing</th><th class="px-3 py-3">Last sync</th><th class="px-3 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($orders as $order)
                        @php($delay = $order->delayReason())
                        @php($remains = $order->delivery_data['remains'] ?? null)
                        @php($delivered = is_numeric($remains) ? max(0, (int) $order->quantity - (int) $remains) : null)
                        <tr class="align-top hover:bg-slate-50">
                            <td class="px-3 py-3"><a href="{{ route('admin.orders.show', $order) }}" class="font-bold text-brand-navy hover:text-brand-teal">{{ $order->order_number }}</a><p class="max-w-[220px] truncate text-xs text-brand-muted" title="{{ $order->product_name }}">{{ $order->product_name }}</p><p class="text-xs text-brand-muted">Qty {{ number_format((float) $order->quantity) }} · {{ number_format((float) $order->total_price, 0) }} {{ $order->currency }}</p></td>
                            <td class="px-3 py-3">@if($order->user)<a href="{{ route('admin.customers.show', $order->user) }}" class="font-semibold text-brand-navy hover:text-brand-teal">{{ $order->user->name }}</a><p class="text-xs text-brand-muted">{{ $order->user->email }}</p>@else — @endif</td>
                            @php($panelLabel = \App\Support\SmmPanel::label($order->product?->supplier_adapter ?: $order->product?->supplier))
                            <td class="px-3 py-3 font-mono text-xs">{{ $order->supplier_reference ?: '—' }}<p class="font-sans text-brand-muted">{{ $panelLabel }}</p></td>
                            <td class="px-3 py-3"><span class="whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-bold {{ \App\Support\OrderStatus::style($order->status) }}">{{ \App\Support\OrderStatus::label($order->status) }}</span><p class="mt-1 text-xs text-brand-muted">Supplier: {{ $order->supplier_status ?: '—' }}</p></td>
                            <td class="px-3 py-3 text-xs">
                                @if($delivered !== null)
                                    <p class="font-semibold">{{ number_format($delivered) }} / {{ number_format((float) $order->quantity) }}</p>
                                    <p class="text-brand-muted">Start {{ $order->delivery_data['start_count'] ?? '—' }} · Left {{ $remains }}</p>
                                @else
                                    <span class="text-brand-muted">—</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-xs">
                                <p class="text-brand-muted">Placed {{ $order->created_at->format('M j H:i') }}</p>
                                @if($order->processing_started_at)<p class="text-brand-muted">Started {{ $order->processing_started_at->format('M j H:i') }}</p>@endif
                                @if($order->expected_complete_by && ! $order->isTerminal())<p class="text-brand-muted">Est. by {{ $order->expected_complete_by->format('M j H:i') }}</p>@endif
                                @if($delay)<p class="mt-1 font-bold text-amber-700">{{ $delay }}</p>@endif
                            </td>
                            <td class="px-3 py-3 text-xs">
                                <p class="text-brand-muted">{{ $order->last_synced_at ? $order->last_synced_at->diffForHumans() : 'Never' }}</p>
                                @if($order->sync_error)<p class="mt-1 max-w-[200px] font-semibold text-red-600" title="{{ $order->sync_error }}">{{ \Illuminate\Support\Str::limit($order->sync_error, 70) }}</p>@endif
                            </td>
                            <td class="px-3 py-3 text-right">
                                @if($order->supplier_reference && ! $order->isTerminal())
                                    <form method="POST" action="{{ route('admin.smm-orders.refresh', $order) }}">@csrf<button class="whitespace-nowrap rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold text-brand-navy hover:border-brand-teal">Refresh</button></form>
                                @elseif(! $order->supplier_reference && $order->submitted_at && $order->sync_error && in_array($order->status, ['pending', 'processing'], true))
                                    <form method="POST" action="{{ route('admin.smm-orders.retry', $order) }}" onsubmit="return confirm('Check the {{ $panelLabel }} Orders page first. Resend {{ $order->order_number }} only if it is NOT there, or the customer will be served twice. Resend now?');">@csrf<input type="hidden" name="confirmed" value="1"><button class="whitespace-nowrap rounded-lg bg-brand-navy px-3 py-1.5 text-xs font-bold text-white hover:bg-brand-navy-light">Retry submission</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-3 py-12 text-center text-brand-muted">No SMM orders found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    </div>
</div>
@endsection
