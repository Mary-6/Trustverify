@auth
@php
    $menuUser = auth()->user();
    $menuWallet = app(\App\Services\WalletService::class)->walletFor($menuUser);
    $menuBalance = number_format((float) $menuWallet->balance, 0).' '.($menuWallet->currency ?: 'XAF');
    $menuInitial = strtoupper(substr(trim($menuUser->name !== '' ? $menuUser->name : $menuUser->email), 0, 1));
@endphp
<div class="customer-account-menu flex items-center gap-1.5" data-wallet-balance-url="{{ route('dashboard.wallet.balance') }}">
    <a href="{{ route('dashboard.wallet.index') }}#add-funds" class="inline-flex h-9 items-center gap-1.5 rounded-full border border-brand-teal/30 bg-brand-teal-soft/70 px-2.5 text-xs font-extrabold text-brand-navy transition hover:bg-brand-teal-soft sm:px-3" aria-label="Wallet balance {{ $menuBalance }}. Deposit funds.">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
        <span data-wallet-balance-value class="whitespace-nowrap">{{ $menuBalance }}</span>
    </a>

    <details class="customer-account-dropdown relative {{ $avatarClass ?? '' }}">
        <summary class="flex h-9 w-9 cursor-pointer list-none items-center justify-center rounded-full bg-brand-navy text-sm font-extrabold text-white ring-2 ring-brand-teal/30 transition hover:bg-brand-navy-light" aria-label="Open account menu">{{ $menuInitial }}</summary>
        <div class="absolute right-0 mt-2 w-64 max-w-[calc(100vw-2rem)] rounded-2xl border border-slate-200 bg-white p-2 shadow-xl">
            <div class="border-b border-slate-100 px-3 py-2">
                <p class="truncate text-sm font-extrabold text-brand-navy">{{ $menuUser->name }}</p>
                <p class="truncate text-xs text-brand-muted">{{ $menuUser->email }}</p>
            </div>
            <div class="mt-1 space-y-1">
                <a href="{{ route('dashboard.overview') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold text-brand-text hover:bg-slate-100">Profile</a>
                <a href="{{ route('dashboard.wallet.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold text-brand-text hover:bg-slate-100">Wallet</a>
                <a href="{{ route('dashboard.orders.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold text-brand-text hover:bg-slate-100">My Orders</a>
                <a href="{{ route('dashboard.numbers.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold text-brand-text hover:bg-slate-100">Verification History</a>
                <a href="{{ route('dashboard.reviews.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold text-brand-text hover:bg-slate-100">My Reviews</a>
                <a href="{{ route('profile') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold text-brand-text hover:bg-slate-100">Settings</a>
                @if($menuUser->isAdmin())
                    <a href="{{ route('admin.dashboard') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold text-brand-text hover:bg-slate-100">Admin</a>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="block w-full rounded-lg px-3 py-2 text-left text-sm font-semibold text-brand-text hover:bg-slate-100">Logout</button>
                </form>
            </div>
        </div>
    </details>
</div>
@endauth
