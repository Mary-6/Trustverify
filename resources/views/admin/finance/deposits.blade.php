@extends('layouts.admin')

@section('title', 'Deposits')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold text-brand-navy sm:text-3xl">Deposits</h1>
            <p class="mt-1 text-sm text-brand-muted">Funds credited to customer wallets. Fapshi deposits are confirmed automatically.</p>
        </div>
        <a href="{{ route('admin.payments.index', ['status' => 'pending']) }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-brand-navy shadow-sm">Pending payments ({{ $totals['pending'] }})</a>
    </div>
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @include('admin.partials.stat', ['label' => 'Today', 'value' => number_format($totals['today'], 0).' XAF'])
        @include('admin.partials.stat', ['label' => 'This month', 'value' => number_format($totals['month'], 0).' XAF'])
        @include('admin.partials.stat', ['label' => 'All time', 'value' => number_format($totals['all'], 0).' XAF'])
        @include('admin.partials.stat', ['label' => 'Pending payments', 'value' => number_format($totals['pending']), 'href' => route('admin.payments.index', ['status' => 'pending'])])
    </div>
    @include('admin.finance._filters')
    @include('admin.finance._table', ['rows' => $deposits])
</div>
@endsection
