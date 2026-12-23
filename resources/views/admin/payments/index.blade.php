@extends('layouts.admin')

@section('title', 'Admin Payments | TrustVerifySMS')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-3xl font-extrabold text-brand-navy">Payments</h1>
        <p class="mt-1 text-brand-muted">Read-only. Fapshi deposits are confirmed and credited automatically by webhook and the every-minute status check; admins cannot approve, sync or credit deposits.</p>
        <div class="mt-3 flex flex-wrap gap-2 text-xs font-bold"><span class="rounded-full bg-amber-100 px-3 py-1 text-amber-800">Awaiting Fapshi: {{ number_format($summary['pending']) }}</span><span class="rounded-full bg-emerald-100 px-3 py-1 text-emerald-800">Credited today: {{ number_format($summary['success_today'], 0) }} XAF</span><span class="rounded-full bg-slate-100 px-3 py-1 text-slate-700">Last confirmation: {{ $summary['last_confirmed'] ? \Illuminate\Support\Carbon::parse($summary['last_confirmed'])->diffForHumans() : 'none yet' }}</span></div>
    </div>
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form method="GET" class="mb-5 flex gap-2">
            <select name="status" class="rounded-xl border-slate-300 px-4 py-2 text-sm">
                <option value="">All statuses</option>
                @foreach(['pending','success','failed','cancelled'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ \App\Models\Payment::statusLabel($status) }}</option>
                @endforeach
            </select>
            <button class="rounded-xl bg-brand-navy px-4 py-2 text-sm font-bold text-white">Filter</button>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead><tr class="text-left text-xs uppercase text-brand-muted"><th class="pb-3">Reference</th><th class="pb-3">Customer</th><th class="pb-3">Deposit</th><th class="pb-3">Fee</th><th class="pb-3">Total paid</th><th class="pb-3">Method</th><th class="pb-3">Status</th><th class="pb-3">Date</th></tr></thead>
                <tbody>
                    @forelse($payments as $payment)
                        <tr class="border-t border-slate-100">
                            <td class="py-3 font-semibold">{{ $payment->reference }}</td>
                            <td class="py-3">{{ $payment->user?->email }}</td>
                            <td class="py-3 font-semibold">{{ number_format((float) $payment->amount, 0) }} {{ $payment->currency }}</td>
                            <td class="py-3">{{ number_format((float) $payment->fee, 0) }}</td>
                            <td class="py-3 font-semibold">{{ number_format($payment->totalPaid(), 0) }} {{ $payment->currency }}</td>
                            <td class="py-3">{{ str_replace('_', ' ', $payment->gateway) }}{{ $payment->method ? ' · '.str_replace('_', ' ', $payment->method) : '' }}</td>
                            <td class="py-3"><span class="rounded-full px-2 py-1 text-xs font-bold {{ \App\Models\Payment::statusStyle($payment->status) }}">{{ \App\Models\Payment::statusLabel($payment->status) }}</span></td>
                            <td class="py-3 text-brand-muted">{{ $payment->created_at->format('M j, Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-8 text-center text-brand-muted">No payments found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-5">{{ $payments->links() }}</div>
    </div>
</div>
@endsection
