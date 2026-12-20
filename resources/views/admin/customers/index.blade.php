@extends('layouts.admin')

@section('title', 'Admin Customers | TrustVerifySMS')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-3xl font-extrabold text-brand-navy">Customers</h1>
        <p class="mt-1 text-brand-muted">Customer accounts, wallet balances and activity.</p>
    </div>
    @include('admin.partials.user-stats', ['activeFilter' => $filter])
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form method="GET" class="mb-5 flex flex-wrap gap-2">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Name, email, phone or ID" class="min-w-0 flex-1 rounded-xl border-slate-300 px-4 py-2 text-sm sm:max-w-xs">
            <select name="filter" class="rounded-xl border-slate-300 px-4 py-2 text-sm">
                @foreach(['' => 'All customers', 'active' => 'Active', 'inactive' => 'Inactive', 'suspended' => 'Suspended', 'today' => 'Joined today', 'week' => 'Joined this week', 'month' => 'Joined this month'] as $value => $label)
                    <option value="{{ $value }}" @selected($filter === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="rounded-xl bg-brand-navy px-4 py-2 text-sm font-bold text-white">Search</button>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-brand-muted"><th class="pb-3">Customer</th><th class="pb-3">Phone</th><th class="pb-3">Wallet</th><th class="pb-3">Orders</th><th class="pb-3">Status</th><th class="pb-3">Joined</th><th class="pb-3"></th></tr></thead>
                <tbody>
                    @forelse($customers as $customer)
                        <tr class="border-t border-slate-100">
                            <td class="py-3"><a href="{{ route('admin.customers.show', $customer) }}" class="font-semibold text-brand-navy hover:text-brand-teal">{{ $customer->name }}</a><p class="text-brand-muted">{{ $customer->email }}</p></td>
                            <td class="py-3">{{ $customer->phone ?: '—' }}</td>
                            <td class="py-3 font-semibold">{{ number_format((float) ($customer->wallet?->balance ?? 0), 0) }} {{ $customer->wallet?->currency ?? 'XAF' }}</td>
                            <td class="py-3">{{ $customer->orders_count }}</td>
                            <td class="py-3"><span class="rounded-full bg-brand-teal-soft px-2 py-1 text-xs font-bold text-brand-navy">{{ $customer->status }}</span></td>
                            <td class="py-3 text-brand-muted">{{ $customer->created_at->format('M j, Y') }}</td>
                            <td class="py-3 text-right"><a href="{{ route('admin.customers.show', $customer) }}" class="mr-2 whitespace-nowrap rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold text-brand-navy hover:border-brand-teal">View</a><a href="{{ route('admin.reversals.create', $customer) }}" class="whitespace-nowrap rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold text-brand-navy hover:border-brand-teal">Reverse to MoMo</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-8 text-center text-brand-muted">No customers found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-5">{{ $customers->links() }}</div>
    </div>
</div>
@endsection
