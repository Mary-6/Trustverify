<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="application-name" content="TrustVerifySMS">
    <meta name="theme-color" content="#071C1A">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="TrustVerifySMS">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
    <title>@yield('title', 'Account') | TrustVerifySMS</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-brand-bg font-sans text-brand-text antialiased">
<script>
(function () {
    var theme = localStorage.getItem('theme');
    if (theme === 'dark' || (!theme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
        document.documentElement.classList.add('dark');
    }
})();
</script>
    <div class="min-h-screen">
        @php
            $accountIcons = [
                'dashboard' => 'M2.25 12l8.954-8.955a1.126 1.126 0 011.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25',
                'new-order' => 'M12 9v6m3-3H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z',
                'orders' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
                'transactions' => 'M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5',
                'settings' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065zM15 12a3 3 0 11-6 0 3 3 0 016 0z',
            ];
            $accountNav = [
                ['key' => 'dashboard', 'label' => 'Dashboard', 'url' => route('dashboard.overview'), 'active' => request()->routeIs('dashboard.overview') || request()->routeIs('dashboard.numbers.*')],
                ['key' => 'new-order', 'label' => 'New Order', 'url' => route('services.index'), 'active' => request()->routeIs('services.*') || request()->routeIs('dashboard.orders.create') || request()->routeIs('dashboard.verification.*')],
                ['key' => 'orders', 'label' => 'My Orders', 'url' => route('dashboard.orders.index'), 'active' => request()->routeIs('dashboard.orders.index') || request()->routeIs('dashboard.orders.show')],
                ['key' => 'transactions', 'label' => 'Transactions', 'url' => route('dashboard.wallet.index').'#transactions', 'active' => request()->routeIs('dashboard.wallet.*')],
                ['key' => 'settings', 'label' => 'Settings', 'url' => route('profile'), 'active' => request()->routeIs('profile')],
            ];
        @endphp
        <header class="sticky top-0 z-40 border-b border-slate-200 bg-white/95 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-2 px-3 sm:px-6 lg:px-8">
                <a href="{{ route('home') }}" class="flex min-w-0 shrink items-center" aria-label="TrustVerifySMS home">
                    <span class="truncate text-lg font-extrabold tracking-tight sm:text-xl"><span class="text-brand-navy">Trust</span><span style="color:#16C7B7">Verify</span><span style="color:#F4B942">SMS</span></span>
                </a>

                <nav class="hidden min-w-0 flex-1 items-center justify-center gap-1 text-sm font-bold lg:flex" aria-label="Account navigation">
                    @foreach($accountNav as $item)
                        <a href="{{ $item['url'] }}" class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg px-3 py-2 {{ $item['active'] ? 'bg-brand-teal-soft text-brand-navy' : 'text-brand-muted hover:bg-slate-100 hover:text-brand-navy' }}" @if($item['active']) aria-current="page" @endif>
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $accountIcons[$item['key']] }}"/></svg>
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </nav>

                <div class="flex shrink-0 items-center gap-1.5">
                    @auth
                        @include('components.customer-account-menu', ['avatarClass' => 'hidden lg:block'])
                        <div class="hidden lg:block">@include('components.theme-toggle')</div>
                        @if(auth()->user()->isAdmin())
                            <details class="relative hidden lg:block">
                                <summary class="cursor-pointer list-none rounded-lg bg-brand-navy px-3 py-2 text-sm font-bold text-white">Admin</summary>
                                <div class="absolute right-0 mt-2 w-56 rounded-xl border border-slate-200 bg-white p-2 shadow-xl">
                                    <a href="{{ route('admin.dashboard') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100">Admin overview</a>
                                    <a href="{{ route('admin.orders.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100">Admin orders</a>
                                    <a href="{{ route('admin.products.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100">Products</a>
                                    <a href="{{ route('admin.categories.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100">Categories</a>
                                    <a href="{{ route('admin.countries.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100">Countries</a>
                                    <a href="{{ route('admin.payments.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100">Payments</a>
                                    <a href="{{ route('admin.customers.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100">Customers</a>
                                    <a href="{{ route('admin.tickets.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100">Tickets</a>
                                    <a href="{{ route('admin.contact-messages.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100">Messages</a>
                                    <a href="{{ route('admin.supplier-logs.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100">Supplier logs</a>
                                    <a href="{{ route('admin.settings.index') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100">Settings</a>
                                </div>
                            </details>
                        @endif

                        <details class="customer-account-dropdown relative lg:hidden" data-account-mobile-menu>
                            <summary class="flex h-9 w-9 cursor-pointer list-none items-center justify-center rounded-full border border-slate-200 text-brand-navy hover:bg-slate-100" aria-label="Open navigation menu">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                            </summary>
                            <div class="absolute right-0 mt-2 w-64 max-w-[calc(100vw-1.5rem)] rounded-2xl border border-slate-200 bg-white p-2 shadow-xl">
                                <div class="border-b border-slate-100 px-3 py-2">
                                    <p class="truncate text-sm font-extrabold text-brand-navy">{{ auth()->user()->name }}</p>
                                    <p class="truncate text-xs text-brand-muted">{{ auth()->user()->email }}</p>
                                </div>
                                <nav class="mt-1 space-y-1" aria-label="Account navigation">
                                    @foreach($accountNav as $item)
                                        <a href="{{ $item['url'] }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-semibold {{ $item['active'] ? 'bg-brand-teal-soft text-brand-navy' : 'text-brand-text hover:bg-slate-100' }}">
                                            <svg class="h-4 w-4 text-brand-teal" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $accountIcons[$item['key']] }}"/></svg>
                                            {{ $item['label'] }}
                                        </a>
                                    @endforeach
                                </nav>
                                <div class="mt-1 space-y-1 border-t border-slate-100 pt-1">
                                    <button type="button" data-theme-toggle class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm font-semibold text-brand-text hover:bg-slate-100">
                                        <svg data-theme-icon="moon" class="h-4 w-4 text-brand-teal" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z"/></svg>
                                        <svg data-theme-icon="sun" class="hidden h-4 w-4 text-brand-teal" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z"/></svg>
                                        Light / dark mode
                                    </button>
                                    @if(auth()->user()->isAdmin())
                                        <a href="{{ route('admin.dashboard') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold text-brand-text hover:bg-slate-100">Admin</a>
                                    @endif
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button class="block w-full rounded-lg px-3 py-2 text-left text-sm font-semibold text-brand-text hover:bg-slate-100">Logout</button>
                                    </form>
                                </div>
                            </div>
                        </details>
                    @endauth
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
            @if(session('status'))
                <div class="mb-5 rounded-xl border border-brand-success/20 bg-brand-success/10 px-4 py-3 text-sm font-semibold text-brand-success">{{ session('status') }}</div>
            @endif
            @if(session('error'))
                <div class="mb-5 rounded-xl border border-brand-error/20 bg-brand-error/10 px-4 py-3 text-sm font-semibold text-brand-error">{{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div class="mb-5 rounded-xl border border-brand-error/20 bg-brand-error/10 px-4 py-3 text-sm font-semibold text-brand-error">{{ $errors->first() }}</div>
            @endif
            @if(session('api_token'))
                <div class="mb-5 rounded-xl border border-brand-gold/40 bg-brand-gold/10 p-4">
                    <p class="text-sm font-bold text-brand-navy">Copy your API token now</p>
                    <code class="mt-2 block break-all rounded-lg bg-white p-3 text-xs text-brand-text">{{ session('api_token') }}</code>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</body>
</html>
