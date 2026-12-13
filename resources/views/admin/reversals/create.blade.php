@extends('layouts.admin')

@section('title', 'Reverse to MoMo | TrustVerifySMS')

@section('content')
<div class="mx-auto max-w-xl space-y-6">
    <div>
        <a href="{{ route('admin.customers.index') }}" class="text-sm font-bold text-brand-teal">← Customers</a>
        <h1 class="mt-2 text-2xl font-extrabold text-brand-navy sm:text-3xl">Reverse to MoMo</h1>
        <p class="mt-1 text-sm text-brand-muted">Takes money from {{ $customer->name }}'s wallet and sends it to their mobile money through Fapshi.</p>
    </div>

    @unless($payoutReady)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm font-semibold text-amber-800">Fapshi payouts are not set up. Add <code>FAPSHI_PAYOUT_API_USER</code> and <code>FAPSHI_PAYOUT_API_KEY</code> from your Fapshi payout service to the server .env.</div>
    @endunless

    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <div class="flex items-center justify-between gap-3 rounded-2xl bg-brand-bg p-4">
            <div class="min-w-0"><p class="truncate font-bold text-brand-navy">{{ $customer->name }}</p><p class="truncate text-xs text-brand-muted">{{ $customer->email }}</p></div>
            <div class="shrink-0 text-right"><p class="text-xs font-bold uppercase text-brand-muted">Wallet</p><p class="text-lg font-extrabold text-brand-navy">{{ number_format((float) $wallet->balance, 0) }} {{ $wallet->currency }}</p></div>
        </div>

        <form method="POST" action="{{ route('admin.reversals.store', $customer) }}" class="mt-5 space-y-4" onsubmit="return confirm('Send this money from the customer wallet to their MoMo?')">
            @csrf
            <div>
                <label for="amount" class="text-sm font-bold text-brand-text">Amount (XAF)</label>
                <input id="amount" name="amount" type="number" min="{{ $minAmount }}" max="{{ min($maxAmount, (int) floor((float) $wallet->balance)) }}" step="1" value="{{ old('amount') }}" required class="mt-1 w-full rounded-xl border-slate-300 px-4 py-3">
                <p class="mt-1 text-xs font-bold text-brand-muted">Between {{ number_format($minAmount) }} and {{ number_format($maxAmount) }} XAF per reversal, and no more than the wallet balance.</p>
                @error('amount')<p class="mt-1 text-sm text-brand-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="phone" class="text-sm font-bold text-brand-text">MoMo number</label>
                <input id="phone" name="phone" type="tel" inputmode="numeric" value="{{ old('phone', $defaultPhone) }}" placeholder="670000000" required class="mt-1 w-full rounded-xl border-slate-300 px-4 py-3">
                @error('phone')<p class="mt-1 text-sm text-brand-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <p class="text-sm font-bold text-brand-text">Network</p>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach($mediums as $value => $label)
                        <label class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 text-sm font-semibold">
                            <input type="radio" name="medium" value="{{ $value }}" @checked(old('medium', 'mobile money') === $value) class="accent-brand-teal" required> {{ $label }}
                        </label>
                    @endforeach
                </div>
                @error('medium')<p class="mt-1 text-sm text-brand-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="reason" class="text-sm font-bold text-brand-text">Reason (optional)</label>
                <input id="reason" name="reason" type="text" maxlength="255" value="{{ old('reason') }}" class="mt-1 w-full rounded-xl border-slate-300 px-4 py-3">
            </div>
            <label class="flex items-start gap-3 text-sm font-semibold text-brand-text">
                <input type="checkbox" name="confirm" value="1" class="mt-1 rounded" required> I confirm this money will leave the customer's wallet and be sent to the number above.
            </label>
            @error('confirm')<p class="text-sm text-brand-error">{{ $message }}</p>@enderror
            <button @disabled(! $payoutReady) class="w-full rounded-xl bg-brand-navy px-5 py-3 text-sm font-extrabold text-white disabled:cursor-not-allowed disabled:opacity-50">Send to MoMo</button>
        </form>
    </div>
</div>
@endsection
