@extends('layouts.admin')

@section('title', 'Transactions')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold text-brand-navy sm:text-3xl">Transactions</h1>
        <p class="mt-1 text-sm text-brand-muted">Every wallet movement: deposits, purchases, refunds, referral rewards and adjustments.</p>
    </div>
    @include('admin.finance._filters', ['types' => $types])
    @include('admin.finance._table', ['rows' => $transactions])
</div>
@endsection
