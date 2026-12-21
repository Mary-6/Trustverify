<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="application-name" content="TrustVerifySMS Admin">
    <meta name="theme-color" content="#0B1F3A">
    <title>{{ \Illuminate\Support\Str::before(View::yieldContent('title', 'Admin'), ' |') }} | TrustVerifySMS Admin</title>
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

@php
    $adminIcon = [
        'dashboard' => 'M3 13h2v6H3zM8 10h2v9H8zM13 5h2v14h-2zM18 8h2v11h-2z',
        'orders' => 'M6 6h15l-1.5 9h-12L5 3H2M9 20a1.5 1.5 0 100-3 1.5 1.5 0 000 3zM18 20a1.5 1.5 0 100-3 1.5 1.5 0 000 3z',
        'customers' => 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 20c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5',
        'products' => 'M21 8.25l-9-5.25L3 8.25v7.5l9 5.25 9-5.25v-7.5zM3.3 8.8l9 5.2 9-5.2M12 21v-7',
        'suppliers' => 'M4 7h16M4 12h16M4 17h16M8 4v16',
        'payments' => 'M3 6h18v13H3zM3 10h18M7 15h4',
        'deposits' => 'M12 3v12m0 0l-4-4m4 4l4-4M4 21h16',
        'transactions' => 'M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5',
        'reports' => 'M9 17v-6m4 6V7m4 10v-3M4 4h16v16H4z',
        'settings' => 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.9l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.9-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.9.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.9 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.9l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.9.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.9-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.9V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z',
        'reversals' => 'M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3',
        'monitor' => 'M3 12h4l3-8 4 16 3-8h4',
        'more' => 'M5 12h.01M12 12h.01M19 12h.01',
    ];
    $adminLinks = [
        ['route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard'],
        ['route' => 'admin.orders.index', 'match' => 'admin.orders.*', 'label' => 'Orders', 'icon' => 'orders'],
        ['route' => 'admin.smm-orders.index', 'match' => 'admin.smm-orders.*', 'label' => 'Social media orders', 'icon' => 'monitor'],
        ['route' => 'admin.customers.index', 'match' => 'admin.customers.*', 'label' => 'Customers', 'icon' => 'customers'],
        ['route' => 'admin.products.index', 'match' => 'admin.products.*', 'label' => 'Products', 'icon' => 'products'],
        ['route' => 'admin.suppliers.index', 'match' => 'admin.suppliers.*', 'label' => 'Suppliers', 'icon' => 'suppliers'],
        ['route' => 'admin.payments.index', 'match' => 'admin.payments.*', 'label' => 'Payments', 'icon' => 'payments'],
        ['route' => 'admin.deposits.index', 'match' => 'admin.deposits.*', 'label' => 'Deposits', 'icon' => 'deposits'],
        ['route' => 'admin.transactions.index', 'match' => 'admin.transactions.*', 'label' => 'Transactions', 'icon' => 'transactions'],
        ['route' => 'admin.reversals.index', 'match' => 'admin.reversals.*', 'label' => 'Reversals', 'icon' => 'reversals'],
        ['route' => 'admin.reports.index', 'match' => 'admin.reports.*', 'label' => 'Reports', 'icon' => 'reports'],
        ['route' => 'admin.settings.index', 'match' => 'admin.settings.*', 'label' => 'Settings', 'icon' => 'settings'],
    ];
    $moreLinks = [
        ['route' => 'admin.service-management.index', 'match' => 'admin.service-management.*', 'label' => 'Service management'],
        ['route' => 'admin.categories.index', 'match' => 'admin.categories.*', 'label' => 'Categories'],
        ['route' => 'admin.countries.index', 'match' => 'admin.countries.*', 'label' => 'Countries'],
        ['route' => 'admin.tickets.index', 'match' => 'admin.tickets.*', 'label' => 'Support tickets'],
        ['route' => 'admin.reviews.index', 'match' => 'admin.reviews.*', 'label' => 'Customer reviews'],
        ['route' => 'admin.contact-messages.index', 'match' => 'admin.contact-messages.*', 'label' => 'Contact messages'],
        ['route' => 'admin.supplier-logs.index', 'match' => 'admin.supplier-logs.*', 'label' => 'Supplier logs'],
    ];
@endphp

<div class="flex min-h-screen">
    <div id="admin-nav-backdrop" class="fixed inset-0 z-40 hidden bg-slate-950/50 lg:hidden"></div>
    <aside id="admin-sidebar" class="fixed inset-y-0 left-0 z-50 flex w-72 -translate-x-full flex-col bg-brand-navy text-white transition-transform duration-200 lg:translate-x-0">
        <div class="flex h-16 items-center justify-between gap-3 border-b border-white/10 px-5">
            <a href="{{ route('admin.dashboard') }}" class="min-w-0">
                <p class="truncate text-base font-extrabold leading-5"><span>Trust</span><span style="color:#16C7B7">Verify</span><span style="color:#F4B942">SMS</span></p>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Admin console</p>
            </a>
            <button type="button" data-admin-nav-close class="rounded-lg p-2 text-slate-300 hover:bg-white/10 lg:hidden" aria-label="Close menu">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto p-3 text-sm font-semibold" aria-label="Admin navigation">
            @foreach($adminLinks as $link)
                @php $active = request()->routeIs($link['match']); @endphp
                <a href="{{ route($link['route']) }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 transition {{ $active ? 'bg-white/10 text-white' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}" @if($active) aria-current="page" @endif>
                    <svg class="h-5 w-5 shrink-0 {{ $active ? 'text-brand-gold' : '' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $adminIcon[$link['icon']] }}"/></svg>
                    <span>{{ $link['label'] }}</span>
                </a>
            @endforeach

            <p class="px-3 pb-1 pt-5 text-[11px] font-bold uppercase tracking-wider text-slate-500">More</p>
            @foreach($moreLinks as $link)
                @php $active = request()->routeIs($link['match']); @endphp
                <a href="{{ route($link['route']) }}" class="block rounded-xl px-3 py-2 text-[13px] transition {{ $active ? 'bg-white/10 text-white' : 'text-slate-400 hover:bg-white/5 hover:text-white' }}">{{ $link['label'] }}</a>
            @endforeach
        </nav>

        <div class="border-t border-white/10 p-3">
            <a href="{{ route('home') }}" class="flex items-center justify-between rounded-xl bg-white/10 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-white/15">
                <span>View website</span>
                <span aria-hidden="true">→</span>
            </a>
        </div>
    </aside>

    <div class="flex min-h-screen min-w-0 flex-1 flex-col lg:pl-72">
        <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
            <div class="mx-auto flex h-16 max-w-[1400px] items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
                <div class="flex min-w-0 items-center gap-2">
                    <button type="button" data-admin-nav-open class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 text-brand-navy lg:hidden" aria-label="Open menu" aria-controls="admin-sidebar">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                    </button>
                    <p class="truncate text-sm font-extrabold text-brand-navy dark:text-white">{{ \Illuminate\Support\Str::of(View::yieldContent('title', 'Admin'))->before(' |')->replaceStart('Admin ', '') }}</p>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <div class="hidden sm:block">@include('components.theme-toggle')</div>
                    <span class="hidden rounded-full bg-brand-teal-soft px-3 py-1 text-xs font-extrabold text-brand-navy md:inline-flex">{{ auth()->user()->role }}</span>
                    <details class="relative">
                        <summary class="flex h-9 w-9 cursor-pointer list-none items-center justify-center rounded-full bg-brand-navy text-sm font-extrabold text-white">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</summary>
                        <div class="absolute right-0 mt-2 w-56 max-w-[calc(100vw-2rem)] rounded-xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                            <p class="truncate px-3 py-2 text-sm font-bold text-brand-navy dark:text-white">{{ auth()->user()->name }}</p>
                            <a href="{{ route('profile') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100 dark:hover:bg-slate-800">Profile</a>
                            <a href="{{ route('dashboard.overview') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100 dark:hover:bg-slate-800">Customer account</a>
                            <a href="{{ route('home') }}" class="block rounded-lg px-3 py-2 text-sm font-semibold hover:bg-slate-100 dark:hover:bg-slate-800">Website</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button class="block w-full rounded-lg px-3 py-2 text-left text-sm font-semibold hover:bg-slate-100 dark:hover:bg-slate-800">Logout</button>
                            </form>
                        </div>
                    </details>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-[1400px] flex-1 px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
            @if(session('status'))
                <div class="mb-5 rounded-xl border border-brand-success/20 bg-brand-success/10 px-4 py-3 text-sm font-semibold text-brand-success">{{ session('status') }}</div>
            @endif
            @if(session('error'))
                <div class="mb-5 rounded-xl border border-brand-error/20 bg-brand-error/10 px-4 py-3 text-sm font-semibold text-brand-error">{{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div class="mb-5 rounded-xl border border-brand-error/20 bg-brand-error/10 px-4 py-3 text-sm font-semibold text-brand-error">{{ $errors->first() }}</div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
<script>
(function () {
    const sidebar = document.getElementById('admin-sidebar');
    const backdrop = document.getElementById('admin-nav-backdrop');
    function setOpen(open) {
        sidebar.classList.toggle('-translate-x-full', !open);
        backdrop.classList.toggle('hidden', !open);
        document.body.classList.toggle('overflow-hidden', open);
    }
    document.querySelectorAll('[data-admin-nav-open]').forEach((el) => el.addEventListener('click', () => setOpen(true)));
    document.querySelectorAll('[data-admin-nav-close]').forEach((el) => el.addEventListener('click', () => setOpen(false)));
    backdrop.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape') setOpen(false); });
})();
</script>
</body>
</html>
