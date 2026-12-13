@extends('layouts.admin')

@section('title', 'Reversals | TrustVerifySMS')

@section('content')
@php
    $statusStyles = [
        'processing' => 'bg-sky-100 text-sky-700',
        'completed' => 'bg-emerald-100 text-emerald-700',
        'failed' => 'bg-red-100 text-red-700',
        'unconfirmed' => 'bg-amber-100 text-amber-700',
    ];
    $statusLabels = ['processing' => 'Sending', 'completed' => 'Sent', 'failed' => 'Returned to wallet', 'unconfirmed' => 'Needs check'];
@endphp
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold text-brand-navy sm:text-3xl">Reversals</h1>
            <p class="mt-1 text-sm text-brand-muted">Money taken from a customer wallet and sent back to their MoMo through Fapshi.</p>
        </div>
        <a href="{{ route('admin.customers.index') }}" class="rounded-xl bg-brand-navy px-4 py-2.5 text-center text-sm font-bold text-white">New reversal</a>
    </div>

    @unless($payoutReady)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm font-semibold text-amber-800">Fapshi payouts are not set up. Add <code>FAPSHI_PAYOUT_API_USER</code> and <code>FAPSHI_PAYOUT_API_KEY</code> from your Fapshi payout service to the server .env.</div>
    @endunless

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[820px] text-sm">
                <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase tracking-wider text-brand-muted">
                    <tr><th class="px-5 py-3">Date</th><th class="px-5 py-3">Customer</th><th class="px-5 py-3">Sent to</th><th class="px-5 py-3 text-right">Amount</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">By</th><th class="px-5 py-3">Actions</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($reversals as $tx)
                        <tr class="align-top hover:bg-slate-50">
                            <td class="whitespace-nowrap px-5 py-3 text-brand-muted">{{ $tx->created_at->format('M j, Y H:i') }}</td>
                            <td class="px-5 py-3"><p class="font-bold text-brand-navy">{{ $tx->user?->name ?? '—' }}</p><p class="text-xs text-brand-muted">{{ $tx->user?->email }}</p></td>
                            <td class="px-5 py-3"><p class="font-semibold">{{ $tx->metadata['phone'] ?? '—' }}</p><p class="text-xs text-brand-muted">{{ \App\Services\Payments\WalletReversalService::MEDIUMS[$tx->metadata['medium'] ?? ''] ?? '' }}</p></td>
                            <td class="whitespace-nowrap px-5 py-3 text-right font-extrabold text-red-600">−{{ number_format((float) $tx->amount, 0) }} {{ $tx->currency }}</td>
                            <td class="px-5 py-3">
                                <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $statusStyles[$tx->status] ?? 'bg-slate-100 text-slate-700' }}">{{ $statusLabels[$tx->status] ?? $tx->status }}</span>
                                @if(! empty($tx->metadata['error']))<p class="mt-1 max-w-[220px] text-xs text-brand-muted">{{ $tx->metadata['error'] }}</p>@endif
                            </td>
                            <td class="px-5 py-3 text-brand-muted">{{ $tx->metadata['admin_name'] ?? '—' }}</td>
                            <td class="px-5 py-3">
                                @if($tx->status === 'processing')
                                    <form method="POST" action="{{ route('admin.reversals.check', $tx) }}">@csrf<button class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold text-brand-navy">Check status</button></form>
                                @elseif($tx->status === 'unconfirmed')
                                    <div class="flex flex-wrap gap-2">
                                        <form method="POST" action="{{ route('admin.reversals.resolve', $tx) }}" onsubmit="return confirm('Only mark as sent if the Fapshi dashboard shows this payout as successful.')">@csrf<input type="hidden" name="outcome" value="sent"><button class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white">Mark as sent</button></form>
                                        <form method="POST" action="{{ route('admin.reversals.resolve', $tx) }}" onsubmit="return confirm('Only return the money if the Fapshi dashboard shows no payout.')">@csrf<input type="hidden" name="outcome" value="return"><button class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold text-brand-navy">Return to wallet</button></form>
                                    </div>
                                @else
                                    <span class="text-xs text-brand-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-12 text-center text-brand-muted">No reversals yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="overflow-x-auto">{{ $reversals->links() }}</div>
</div>
@endsection
