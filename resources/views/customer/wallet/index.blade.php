@extends('layouts.account')

@section('title', 'Wallet | TrustVerifySMS')

@section('content')
<div class="space-y-6">
    <div class="rounded-3xl bg-brand-navy p-8 text-white">
        <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Wallet</p>
        <h1 class="mt-2 text-3xl font-extrabold">{{ number_format((float) $wallet->balance, 0) }} {{ $wallet->currency }}</h1>
        <p class="mt-2 text-slate-300">Available balance for social media services and verification products.</p>
    </div>

    @php($awaiting = $payments->filter(fn ($p) => $p->status === \App\Models\Payment::STATUS_PENDING && $p->created_at?->gt(now()->subDay()))->count())
    @if($awaiting > 0)
        <div class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-400/30 dark:bg-amber-500/10 dark:text-amber-200" data-payment-waiting data-balance-url="{{ route('dashboard.wallet.balance') }}">
            <span class="mt-1 h-3 w-3 shrink-0 animate-pulse rounded-full bg-amber-500"></span>
            <div>
                <p class="font-extrabold">Waiting for payment confirmation</p>
                <p class="mt-1">We are checking your deposit with Fapshi. This page updates automatically and your wallet is credited as soon as the payment is confirmed. Approve the payment prompt on your phone if you have not done so yet.</p>
            </div>
        </div>
        <script>
            (() => {
                const box = document.querySelector('[data-payment-waiting]');
                let tries = 0;
                const poll = async () => {
                    tries++;
                    try {
                        const res = await fetch(box.dataset.balanceUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        if (res.ok) {
                            const data = await res.json();
                            if (data.credited > 0 || data.pending === 0) { window.location.reload(); return; }
                        }
                    } catch (e) {}
                    if (tries < 90) setTimeout(poll, 10000);
                };
                setTimeout(poll, 5000);
            })();
        </script>
    @endif

    <div class="grid gap-6 lg:grid-cols-[420px_1fr]">
        <div id="add-funds" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-xl font-extrabold text-brand-navy">Deposit</h2>
            <p class="mt-2 text-sm text-brand-muted">Submit a deposit request. Mobile Money deposits are credited automatically as soon as Fapshi confirms the payment.</p>
            @if(! empty($returnTo))
                <div class="mt-4 rounded-xl border border-brand-teal/30 bg-brand-teal-soft p-3 text-sm">
                    <p class="font-extrabold text-brand-navy">Deposit to continue your order.</p>
                    <a href="{{ $returnTo }}" class="mt-2 inline-flex text-sm font-extrabold text-brand-teal hover:text-brand-gold">Return to your order →</a>
                </div>
            @endif

            @if(count($paymentMethods) > 0)
            <form method="POST" action="{{ route('dashboard.wallet.deposit') }}" class="mt-5 space-y-4" data-deposit-form data-fees='@json($depositFees)' data-currency="{{ $wallet->currency ?: 'XAF' }}">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $depositKey) }}">
                <input type="hidden" name="return_to" value="{{ $returnTo ?? '' }}">
                <div>
                    <label class="text-sm font-bold text-brand-text" for="amount">Amount ({{ $wallet->currency }})</label>
                    <input id="amount" name="amount" type="number" min="{{ $minDeposit }}" max="{{ $maxDeposit }}" step="1" value="{{ old('amount') }}" placeholder="{{ $minDeposit }}" required aria-describedby="amount-minimum" data-min-message="The minimum deposit amount is {{ number_format($minDeposit) }} XAF." data-max-message="The maximum deposit amount is {{ number_format($maxDeposit) }} XAF." oninput="this.setCustomValidity('')" oninvalid="this.setCustomValidity(this.validity.rangeOverflow ? this.dataset.maxMessage : (this.validity.rangeUnderflow || this.validity.valueMissing ? this.dataset.minMessage : ''))" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3">
                    <p id="amount-minimum" class="mt-1 text-xs font-bold text-brand-muted">Minimum deposit: {{ number_format($minDeposit) }} XAF · Maximum deposit: {{ number_format($maxDeposit) }} XAF</p>
                    @error('amount')<p class="mt-1 text-sm text-brand-error">{{ $message }}</p>@enderror
                </div>

                <div>
                    <p class="text-sm font-bold text-brand-text">Payment method</p>
                    <div class="mt-2 space-y-3">
                        @foreach($paymentMethods as $method)
                            <label class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl border border-brand-teal/40 bg-brand-teal-soft p-4">
                                <span>
                                    <span class="block font-extrabold text-brand-navy">{{ $method['label'] }}</span>
                                    <span class="mt-1 block text-xs font-bold text-brand-teal">Available</span>
                                </span>
                                <input type="radio" name="method" value="{{ $method['value'] }}" class="h-5 w-5 accent-brand-teal" @checked(old('method', 'mtn_momo') === $method['value']) required>
                            </label>
                        @endforeach
                    </div>
                    @error('method')<p class="mt-1 text-sm text-brand-error">{{ $message }}</p>@enderror
                </div>

                <dl class="space-y-2 rounded-2xl border border-slate-200 bg-brand-bg p-4 text-sm" aria-live="polite">
                    <div class="flex justify-between gap-3"><dt class="text-brand-muted">Deposit amount</dt><dd class="font-bold text-brand-navy" data-fee-amount>—</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-brand-muted">Transaction fee <span class="text-xs" data-fee-rule></span></dt><dd class="font-bold text-brand-navy" data-fee-value>—</dd></div>
                    <div class="flex justify-between gap-3 border-t border-slate-200 pt-2"><dt class="font-extrabold text-brand-navy">Total to pay</dt><dd class="font-extrabold text-brand-navy" data-fee-total>—</dd></div>
                    <p class="text-xs text-brand-muted">Your wallet receives the deposit amount. You pay the total on Fapshi.</p>
                </dl>

                <p class="text-xs text-brand-muted">You will enter your Mobile Money number on the secure Fapshi payment page.</p>
                <button class="w-full rounded-xl bg-brand-teal px-5 py-3 text-sm font-extrabold text-brand-navy hover:bg-brand-gold" data-fee-button>Deposit</button>
            </form>
            <script>
                (() => {
                    const form = document.querySelector('[data-deposit-form]');
                    if (!form) return;
                    const fees = JSON.parse(form.dataset.fees || '{}');
                    const cur = form.dataset.currency;
                    const fmt = (n) => Math.round(n).toLocaleString('en-US') + ' ' + cur;
                    const out = (sel, text) => { form.querySelector(sel).textContent = text; };
                    const update = () => {
                        const amount = parseInt(form.querySelector('#amount').value, 10);
                        const method = (form.querySelector('input[name="method"]:checked') || {}).value;
                        const rule = fees[method] || { type: 'percent', value: 0 };
                        const value = Number(rule.value) || 0;
                        out('[data-fee-rule]', value > 0 ? '(' + (rule.type === 'fixed' ? fmt(value) : fmt(value * 10) + ' per 1,000') + ')' : '');
                        if (!amount || amount < 1) {
                            ['[data-fee-amount]', '[data-fee-value]', '[data-fee-total]'].forEach((sel) => out(sel, '—'));
                            out('[data-fee-button]', 'Deposit');
                            return;
                        }
                        const fee = Math.max(0, rule.type === 'fixed' ? Math.ceil(value) : Math.ceil(Math.round(amount * value / 100 * 10000) / 10000));
                        out('[data-fee-amount]', fmt(amount));
                        out('[data-fee-value]', fee > 0 ? fmt(fee) : 'Free');
                        out('[data-fee-total]', fmt(amount + fee));
                        out('[data-fee-button]', 'Pay ' + fmt(amount + fee) + ' with Fapshi');
                    };
                    form.addEventListener('input', update);
                    form.addEventListener('change', update);
                    update();
                })();
            </script>
            @else
                <div class="mt-5 rounded-2xl border border-dashed border-slate-300 bg-brand-bg p-5 text-sm text-brand-muted">Deposits are temporarily unavailable. Please try again later.</div>
            @endif
        </div>

        <div class="space-y-6">
            <div id="transactions" class="scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="font-extrabold text-brand-navy">Transactions</h2>
                @if($transactions->isEmpty())
                    <p class="mt-3 text-sm text-brand-muted">No wallet transactions yet.</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead><tr class="text-left text-xs uppercase text-brand-muted"><th class="pb-3">Type</th><th class="pb-3">Amount</th><th class="pb-3">Fee paid</th><th class="pb-3">Balance after</th><th class="pb-3">Reference</th><th class="pb-3">Date</th></tr></thead>
                            <tbody>
                                @foreach($transactions as $tx)
                                    <tr class="border-t border-slate-100">
                                        <td class="py-3 font-semibold">{{ str_replace('_', ' ', $tx->type) }}</td>
                                        <td class="py-3">{{ number_format((float) $tx->amount, 0) }} {{ $tx->currency }}</td>
                                        <td class="py-3 text-brand-muted">{{ (float) ($tx->metadata['fee'] ?? 0) > 0 ? number_format((float) $tx->metadata['fee'], 0).' '.$tx->currency : '—' }}</td>
                                        <td class="py-3">{{ number_format((float) $tx->balance_after, 0) }}</td>
                                        <td class="py-3 text-brand-muted">{{ $tx->reference ?: '—' }}</td>
                                        <td class="py-3 text-brand-muted">{{ $tx->created_at->format('M j, Y H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4">{{ $transactions->links() }}</div>
                @endif
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="font-extrabold text-brand-navy">Deposit requests</h2>
                @if($payments->isEmpty())
                    <p class="mt-3 text-sm text-brand-muted">No deposit requests yet.</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead><tr class="text-left text-xs uppercase text-brand-muted"><th class="pb-3">Reference</th><th class="pb-3">Deposit</th><th class="pb-3">Fee</th><th class="pb-3">Total paid</th><th class="pb-3">Method</th><th class="pb-3">Status</th></tr></thead>
                            <tbody>
                                @foreach($payments as $payment)
                                    <tr class="border-t border-slate-100">
                                        <td class="py-3 font-semibold">{{ $payment->reference }}</td>
                                        <td class="py-3">{{ number_format((float) $payment->amount, 0) }} {{ $payment->currency }}</td>
                                        <td class="py-3">{{ number_format((float) $payment->fee, 0) }}</td>
                                        <td class="py-3 font-semibold">{{ number_format($payment->totalPaid(), 0) }} {{ $payment->currency }}</td>
                                        <td class="py-3">{{ $payment->method ? (\App\Support\DepositFees::METHODS[$payment->method] ?? str_replace('_', ' ', $payment->method)) : str_replace('_', ' ', $payment->gateway) }}</td>
                                        <td class="py-3"><span class="rounded-full px-2 py-1 text-xs font-bold {{ \App\Models\Payment::statusStyle($payment->status) }}">{{ \App\Models\Payment::statusLabel($payment->status) }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4">{{ $payments->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
