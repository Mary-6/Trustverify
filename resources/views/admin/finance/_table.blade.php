<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-sm">
            <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase tracking-wider text-brand-muted">
                <tr><th class="px-5 py-3">Date</th><th class="px-5 py-3">Customer</th><th class="px-5 py-3">Type</th><th class="px-5 py-3">Reference</th><th class="px-5 py-3 text-right">Amount</th><th class="px-5 py-3 text-right">Balance after</th><th class="px-5 py-3">Status</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($rows as $tx)
                    <tr class="hover:bg-slate-50">
                        <td class="whitespace-nowrap px-5 py-3 text-brand-muted">{{ $tx->created_at->format('M j, Y H:i') }}</td>
                        <td class="px-5 py-3"><p class="font-bold text-brand-navy">{{ $tx->user?->name ?? '—' }}</p><p class="text-xs text-brand-muted">{{ $tx->user?->email }}</p></td>
                        <td class="px-5 py-3 font-semibold">{{ ucfirst($tx->type) }}</td>
                        <td class="max-w-[200px] truncate px-5 py-3 text-brand-muted">{{ $tx->reference ?: '—' }}</td>
                        <td class="whitespace-nowrap px-5 py-3 text-right font-extrabold {{ in_array($tx->type, ['purchase', 'reversal'], true) ? 'text-red-600' : 'text-emerald-700' }}">{{ in_array($tx->type, ['purchase', 'reversal'], true) ? '−' : '+' }}{{ number_format(abs((float) $tx->amount), 0) }} {{ $tx->currency }}</td>
                        <td class="whitespace-nowrap px-5 py-3 text-right font-semibold">{{ number_format((float) $tx->balance_after, 0) }} {{ $tx->currency }}</td>
                        <td class="px-5 py-3"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-700">{{ $tx->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-5 py-12 text-center text-brand-muted">No records found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $rows->links() }}</div>
