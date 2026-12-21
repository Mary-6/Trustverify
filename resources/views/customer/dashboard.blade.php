@extends('layouts.account')

@section('title', 'Dashboard | TrustVerifySMS')

@section('content')
@php
    $user = auth()->user();
    $statusStyles = [
        'pending' => 'bg-amber-100 text-amber-800', 'processing' => 'bg-blue-100 text-blue-800', 'submitted' => 'bg-blue-100 text-blue-800',
        'completed' => 'bg-emerald-100 text-emerald-800', 'failed' => 'bg-red-100 text-red-700', 'cancelled' => 'bg-slate-100 text-slate-700', 'refunded' => 'bg-purple-100 text-purple-800',
    ];
@endphp

<div class="space-y-6">
    <section class="rounded-2xl bg-brand-navy p-5 text-white sm:p-7">
        <div class="flex flex-col gap-5 md:flex-row md:items-center md:justify-between">
            <div class="min-w-0">
                <p class="text-sm text-slate-300">Welcome back,</p>
                <h1 class="truncate text-2xl font-extrabold sm:text-3xl">{{ $user->name }}</h1>
                <p class="mt-4 text-xs font-bold uppercase tracking-wider text-slate-300">Available balance</p>
                <p class="mt-1 text-3xl font-extrabold">{{ number_format((float) $wallet->balance, 0) }} <span class="text-lg font-bold text-slate-300">{{ $wallet->currency }}</span></p>
            </div>
            <div class="grid grid-cols-2 gap-2 md:w-72">
                <a href="{{ route('dashboard.wallet.index') }}#add-funds" class="inline-flex items-center justify-center rounded-xl bg-white px-4 py-3 text-sm font-extrabold text-brand-navy hover:bg-slate-100 dark:!bg-brand-teal dark:!text-white dark:hover:!bg-brand-gold">Deposit funds</a>
                <a href="{{ \App\Support\Features::newOrderUrl() }}" class="inline-flex items-center justify-center rounded-xl border border-white/25 px-4 py-3 text-sm font-extrabold text-white hover:bg-white/10">New order</a>
            </div>
        </div>
    </section>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Order summary">
        @foreach([
            ['label' => 'Active', 'value' => $orderCounts['active'], 'status' => 'processing', 'tone' => 'text-blue-700'],
            ['label' => 'Pending', 'value' => $orderCounts['pending'], 'status' => 'pending', 'tone' => 'text-amber-700'],
            ['label' => 'Completed', 'value' => $orderCounts['completed'], 'status' => 'completed', 'tone' => 'text-emerald-700'],
            ['label' => 'Failed', 'value' => $orderCounts['failed'], 'status' => 'failed', 'tone' => 'text-red-600'],
        ] as $card)
            <a href="{{ route('dashboard.orders.index', ['status' => $card['status']]) }}" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-brand-teal/60 sm:p-5">
                <p class="text-xs font-bold uppercase tracking-wider text-brand-muted">{{ $card['label'] }} orders</p>
                <p class="mt-2 text-2xl font-extrabold {{ $card['tone'] }}">{{ number_format($card['value']) }}</p>
            </a>
        @endforeach
    </section>

    <section class="grid gap-6 lg:grid-cols-5">
        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-3">
            <div class="flex items-center justify-between gap-4 border-b border-slate-100 px-5 py-4">
                <h2 class="text-lg font-extrabold text-brand-navy">Order history</h2>
                <a href="{{ route('dashboard.orders.index') }}" class="shrink-0 text-sm font-bold text-brand-teal">View all</a>
            </div>
            @if($recentOrders->isEmpty())
                <div class="px-5 py-10 text-center">
                    <p class="font-bold text-brand-navy">No orders yet</p>
                    <a href="{{ route('verification.index') }}" class="mt-3 inline-flex rounded-xl bg-brand-navy px-4 py-2 text-sm font-bold text-white">Get a verification number</a>
                </div>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach($recentOrders as $order)
                        <li>
                            <a href="{{ route('dashboard.orders.show', $order) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-bold text-brand-navy">{{ $order->product_name }}</p>
                                    <p class="text-xs text-brand-muted">{{ $order->order_number }} · {{ $order->created_at->format('M j, H:i') }}</p>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <span class="text-sm font-extrabold text-brand-navy">{{ number_format((float) $order->total_price, 0) }} {{ $order->currency }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-bold {{ $statusStyles[$order->status] ?? \App\Support\OrderStatus::style($order->status) }}">{{ \App\Support\OrderStatus::label($order->status) }}</span>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-2">
            <div class="flex items-center justify-between gap-4 border-b border-slate-100 px-5 py-4">
                <h2 class="text-lg font-extrabold text-brand-navy">Recent transactions</h2>
                <a href="{{ route('dashboard.wallet.index') }}#transactions" class="shrink-0 text-sm font-bold text-brand-teal">View all</a>
            </div>
            @if($recentTransactions->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-brand-muted">No transactions yet.</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach($recentTransactions as $tx)
                        <li class="flex items-center justify-between gap-3 px-5 py-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-brand-navy">{{ ucfirst($tx->type) }}</p>
                                <p class="text-xs text-brand-muted">{{ $tx->created_at->format('M j, Y H:i') }}</p>
                            </div>
                            <span class="shrink-0 text-sm font-extrabold {{ in_array($tx->type, ['purchase', 'reversal'], true) ? 'text-red-600' : 'text-emerald-700' }}">{{ in_array($tx->type, ['purchase', 'reversal'], true) ? '−' : '+' }}{{ number_format(abs((float) $tx->amount), 0) }} {{ $tx->currency }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <a href="{{ route('dashboard.reviews.index') }}" class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm hover:border-brand-teal/60">
            <span class="text-sm font-extrabold text-brand-navy">Leave a review</span><span class="text-brand-teal">→</span>
        </a>
        <a href="{{ route('profile') }}" class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm hover:border-brand-teal/60">
            <span class="text-sm font-extrabold text-brand-navy">Profile settings</span><span class="text-brand-teal">→</span>
        </a>
        <a href="{{ route('contact') }}" class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm hover:border-brand-teal/60">
            <span class="text-sm font-extrabold text-brand-navy">Contact support</span><span class="text-brand-teal">→</span>
        </a>
        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white px-5 py-3 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-brand-muted">Your referral link</p>
            <p class="mt-1 truncate text-sm font-bold text-brand-navy" title="{{ $referralUrl }}">{{ $referralUrl }}</p>
        </div>
    </section>
</div>
@endsection
