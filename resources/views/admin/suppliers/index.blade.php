@extends('layouts.admin')

@section('title', 'Suppliers')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold text-brand-navy sm:text-3xl">Suppliers</h1>
            <p class="mt-1 text-sm text-brand-muted">Connection status, balances, synchronisation and activation for each supplier.</p>
        </div>
        <a href="{{ route('admin.supplier-logs.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-brand-navy shadow-sm">Supplier logs</a>
    </div>
    <div class="grid gap-4 lg:grid-cols-2">
        @include('admin.suppliers._cards')
    </div>
</div>
@endsection
