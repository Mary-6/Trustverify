@extends('layouts.admin')

@section('title', 'Reports')

@section('content')
@php $money = fn ($v) => number_format((float) $v, 0).' XAF'; @endphp
<div class="space-y-6">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold text-brand-navy sm:text-3xl">Reports</h1>
            <p class="mt-1 text-sm text-brand-muted">{{ $from->format('M j, Y') }} – {{ $to->format('M j, Y') }}. Revenue and profit exclude failed, cancelled and refunded orders.</p>
        </div>
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="date" name="from" value="{{ $from->toDateString() }}" class="rounded-xl border-slate-300 px-3 py-2 text-sm" aria-label="From">
            <input type="date" name="to" value="{{ $to->toDateString() }}" class="rounded-xl border-slate-300 px-3 py-2 text-sm" aria-label="To">
            <button class="rounded-xl bg-brand-navy px-4 py-2 text-sm font-bold text-white">Apply</button>
        </form>
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        @include('admin.partials.stat', ['label' => 'Revenue', 'value' => $money($totals['revenue'])])
        @include('admin.partials.stat', ['label' => 'Profit', 'value' => $money($totals['profit']), 'tone' => 'text-emerald-700'])
        @include('admin.partials.stat', ['label' => 'Paid orders', 'value' => number_format($totals['orders'])])
        @include('admin.partials.stat', ['label' => 'Deposits', 'value' => $money($deposits)])
        @include('admin.partials.stat', ['label' => 'Refunds', 'value' => $money($refunds), 'tone' => 'text-red-600'])
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-extrabold text-brand-navy">Orders by status</h2>
            <ul class="mt-3 space-y-2 text-sm">
                @forelse($statuses as $status => $total)
                    <li class="flex justify-between"><span class="font-semibold">{{ ucfirst($status) }}</span><span class="font-extrabold text-brand-navy">{{ number_format($total) }}</span></li>
                @empty
                    <li class="text-brand-muted">No orders in this period.</li>
                @endforelse
            </ul>
            <h2 class="mt-6 font-extrabold text-brand-navy">By service type</h2>
            <ul class="mt-3 space-y-2 text-sm">
                @forelse($byType as $row)
                    <li class="flex justify-between gap-3"><span class="font-semibold">{{ $row->type === 'virtual_number' ? 'Verification' : 'SMM' }} · {{ $row->orders }}</span><span class="font-extrabold text-brand-navy">{{ $money($row->revenue) }} <span class="text-emerald-700">({{ $money($row->profit) }})</span></span></li>
                @empty
                    <li class="text-brand-muted">No paid orders.</li>
                @endforelse
            </ul>
        </div>

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm xl:col-span-2">
            <h2 class="border-b border-slate-100 px-5 py-4 font-extrabold text-brand-navy">Top products</h2>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[520px] text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase tracking-wider text-brand-muted"><tr><th class="px-5 py-3">Product</th><th class="px-5 py-3 text-right">Orders</th><th class="px-5 py-3 text-right">Revenue</th><th class="px-5 py-3 text-right">Profit</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($performance as $row)
                            <tr><td class="max-w-[280px] truncate px-5 py-3 font-semibold">{{ $row->product_name }}</td><td class="px-5 py-3 text-right">{{ $row->orders }}</td><td class="px-5 py-3 text-right font-bold">{{ $money($row->revenue) }}</td><td class="px-5 py-3 text-right font-bold text-emerald-700">{{ $money($row->profit) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-10 text-center text-brand-muted">No sales in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <h2 class="border-b border-slate-100 px-5 py-4 font-extrabold text-brand-navy">Daily breakdown</h2>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[480px] text-sm">
                <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase tracking-wider text-brand-muted"><tr><th class="px-5 py-3">Day</th><th class="px-5 py-3 text-right">Orders</th><th class="px-5 py-3 text-right">Revenue</th><th class="px-5 py-3 text-right">Profit</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($daily as $row)
                        <tr><td class="px-5 py-3 font-semibold">{{ \Illuminate\Support\Carbon::parse($row->day)->format('D, M j') }}</td><td class="px-5 py-3 text-right">{{ $row->orders }}</td><td class="px-5 py-3 text-right font-bold">{{ $money($row->revenue) }}</td><td class="px-5 py-3 text-right font-bold text-emerald-700">{{ $money($row->profit) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-10 text-center text-brand-muted">No sales in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
