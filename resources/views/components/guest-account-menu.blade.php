@guest
<div class="guest-account-menu relative">
    <details class="customer-account-dropdown relative">
        <summary class="flex h-9 w-9 cursor-pointer list-none items-center justify-center gap-1.5 rounded-full border border-slate-200 px-0 text-brand-navy transition hover:bg-slate-100 lg:w-auto lg:px-3" aria-label="Account options">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" /></svg>
            <span class="hidden text-sm font-extrabold lg:inline">Login</span>
        </summary>
        <div class="absolute right-0 mt-2 w-56 max-w-[calc(100vw-2rem)] rounded-2xl border border-slate-200 bg-white p-2 shadow-xl">
            <div class="space-y-1">
                <a href="{{ route('login') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold text-brand-text hover:bg-slate-100">Login</a>
                <a href="{{ route('register') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold text-brand-text hover:bg-slate-100">Create account</a>
            </div>
        </div>
    </details>
</div>
@endguest
