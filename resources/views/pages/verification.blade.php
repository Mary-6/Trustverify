@extends('layouts.site')

@php
    $apps = $catalog['apps'] ?? [];
@endphp

@section('title', 'Verification Services | TrustVerifySMS')
@section('description', 'Choose an app and country to receive a real SMS verification number. Prices are shown in FCFA before purchase.')

@section('content')
<section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
    <div class="max-w-3xl">
        <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Verification Services</p>
        <h1 class="mt-2 text-4xl font-extrabold text-brand-navy">Receive SMS verification codes.</h1>
        <p class="mt-3 text-brand-muted">Choose an app, pick a supported country, get a real number and receive the verification SMS in your account. Only apps with active verification products are shown.</p>
    </div>

    @include('partials.service-switcher', ['current' => 'virtual_number'])

    <div class="mt-8">
        <div id="verification-apps">
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Choose an app</p>
            @if(empty($apps))
                <div class="mt-5 rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center text-brand-muted">No verification apps are available right now.</div>
            @else
                <div class="mt-5 flex flex-wrap gap-3">
                    @foreach($apps as $app)
                        <button type="button" class="verification-app group flex h-[4.5rem] w-[4.75rem] flex-col items-center justify-center gap-1 rounded-2xl border border-slate-200 bg-white px-1.5 py-2 shadow-sm transition hover:-translate-y-0.5 hover:border-brand-teal/60 hover:shadow-md" data-app="{{ $app['slug'] }}" title="{{ $app['label'] }} · {{ $app['country_count'] }} {{ $app['country_count'] === 1 ? 'country' : 'countries' }} · {{ number_format($app['option_count']) }} options" aria-label="Choose {{ $app['label'] }} for verification">
                            <img src="https://cdn.simpleicons.org/{{ $app['logo'] }}/{{ ltrim($app['color'] ?? '071C1A', '#') }}" alt="{{ $app['label'] }} logo" class="h-9 w-9" loading="lazy">
                            <span class="w-full truncate text-center text-[10px] font-bold leading-none text-brand-navy">{{ $app['label'] }}</span>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        <div id="verification-country-step" class="mt-8 hidden">
            <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <button type="button" id="verification-back-app" class="text-sm font-bold text-brand-teal hover:text-brand-gold">← Choose another app</button>
                    <p class="mt-2 text-sm font-bold uppercase tracking-wider text-brand-teal">Choose a country</p>
                    <h2 class="mt-1 text-2xl font-extrabold text-brand-navy">Select a country for <span id="verification-selected-app">this app</span></h2>
                </div>
            </div>
            <div class="relative mt-5 sm:max-w-xl" id="verification-country-dropdown">
                <button type="button" id="verification-country-toggle" class="flex w-full items-center justify-between gap-3 rounded-xl border border-slate-300 bg-white px-4 py-3 text-left text-sm shadow-sm transition focus:border-brand-teal focus:outline-none focus:ring-2 focus:ring-brand-teal/30" aria-haspopup="listbox" aria-expanded="false">
                    <span id="verification-country-selected" class="min-w-0 text-sm font-bold text-brand-muted">Select a country</span>
                    <svg class="h-5 w-5 shrink-0 text-brand-muted" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" /></svg>
                </button>
                <div id="verification-country-panel" class="absolute left-0 right-0 z-30 mt-2 hidden rounded-2xl border border-slate-200 bg-white p-2 shadow-2xl">
                    <input type="text" id="verification-country-search" placeholder="Search country name or dial code…" class="w-full rounded-xl border-slate-300 px-4 py-3 text-sm focus:border-brand-teal focus:ring-brand-teal" autocomplete="off">
                    <div id="verification-countries" class="mt-2 max-h-72 overflow-y-auto" role="listbox"></div>
                </div>
            </div>
        </div>

        <div id="verification-option-step" class="mt-8 hidden">
            <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <button type="button" id="verification-back-country" class="text-sm font-bold text-brand-teal hover:text-brand-gold">← Choose another country</button>
                    <p class="mt-2 text-sm font-bold uppercase tracking-wider text-brand-teal">Get your number</p>
                    <h2 class="mt-1 text-2xl font-extrabold text-brand-navy">Choose a number option</h2>
                    <p class="mt-1 text-sm text-brand-muted" id="verification-selected-country"></p>
                </div>
            </div>
            <div id="verification-options" class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3"></div>
        </div>
    </div>
</section>

<script>
window.verificationCatalog = @js($catalog);
window.verificationIsAuth = @js((bool) $wallet);
window.verificationWallet = @js($wallet ? ['balance' => (float) $wallet->balance, 'currency' => $wallet->currency] : null);
window.verificationPurchaseUrl = @js(route('dashboard.verification.orders.store'));
window.verificationLoginUrl = @js(route('login'));
</script>
@push('scripts')
<script>
(function () {
    const catalog = window.verificationCatalog || { apps: [] };
    const isAuth = window.verificationIsAuth;
    const purchaseUrl = window.verificationPurchaseUrl;
    const loginUrl = window.verificationLoginUrl;
    const state = { app: null, country: null };

    const appsEl = document.getElementById('verification-apps');
    const countryStep = document.getElementById('verification-country-step');
    const optionStep = document.getElementById('verification-option-step');
    const countriesEl = document.getElementById('verification-countries');
    const optionsEl = document.getElementById('verification-options');
    const searchEl = document.getElementById('verification-country-search');
    const countryToggle = document.getElementById('verification-country-toggle');
    const countryPanel = document.getElementById('verification-country-panel');
    const countrySelected = document.getElementById('verification-country-selected');

    function esc(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (char) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char];
        });
    }

    function money(amount, currency, decimals) {
        return Number(amount || 0).toLocaleString('en-US', { minimumFractionDigits: decimals || 0, maximumFractionDigits: decimals || 0 }) + ' ' + (currency || 'XAF');
    }

    function selectedApp() {
        return catalog.apps.find(function (app) { return app.slug === state.app; }) || null;
    }

    function flagHtml(country) {
        if (country.flag_emoji) {
            return '<span class="text-lg leading-none" aria-hidden="true">' + country.flag_emoji + '</span>';
        }

        const src = country.flag_url || country.flag;
        return src ? '<img src="' + esc(src) + '" alt="" class="h-5 w-7 rounded object-cover" loading="lazy">' : '';
    }

    function countryMatches(country, query) {
        const q = query.trim().toLowerCase();
        if (!q) return true;

        const dial = String(country.dial_code || '').toLowerCase();
        const digits = dial.replace(/[^0-9+]/g, '');
        const qDigits = q.replace(/[^0-9+]/g, '');

        return country.name.toLowerCase().includes(q)
            || String(country.code || '').toLowerCase() === q
            || String(country.iso || '').toLowerCase() === q
            || (dial !== '' && dial.includes(q))
            || (qDigits !== '' && digits.includes(qDigits));
    }

    function renderCountrySelect() {
        const app = selectedApp();
        const country = app ? app.countries.find(function (item) { return item.code === state.country; }) : null;

        if (!country) {
            countrySelected.innerHTML = '<span class="text-sm font-bold text-brand-muted">Select a country</span>';
            return;
        }

        countrySelected.innerHTML = '<span class="flex min-w-0 items-center gap-3"><span class="flex h-6 w-8 shrink-0 items-center justify-center text-lg leading-none">' + flagHtml(country) + '</span><span class="min-w-0"><span class="block truncate text-sm font-extrabold text-brand-navy">' + esc(country.name) + '</span>' + (country.dial_code ? '<span class="block text-xs font-bold text-brand-teal">' + esc(country.dial_code) + '</span>' : '') + '</span></span>';
    }

    function setCountryOpen(open) {
        countryPanel.classList.toggle('hidden', !open);
        countryToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            renderCountries(searchEl.value);
            window.setTimeout(function () { searchEl.focus(); }, 0);
        }
    }

    function renderCountries(filter) {
        const app = selectedApp();
        countriesEl.innerHTML = '';
        if (!app) return;

        const query = (filter || '').trim().toLowerCase();
        const countries = app.countries.filter(function (country) {
            return countryMatches(country, query);
        });

        if (!countries.length) {
            countriesEl.innerHTML = '<div class="px-4 py-8 text-center text-sm text-brand-muted">No countries match your search.</div>';
            return;
        }

        countries.forEach(function (country) {
            const selected = state.country === country.code;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left transition ' + (selected ? 'bg-brand-teal-soft/70' : 'hover:bg-brand-teal-soft');
            button.dataset.country = country.code;
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', selected ? 'true' : 'false');
            button.innerHTML = '<span class="flex h-6 w-8 shrink-0 items-center justify-center text-lg leading-none">' + flagHtml(country) + '</span><span class="min-w-0 flex-1 truncate text-sm font-bold text-brand-navy">' + esc(country.name) + '</span>' + (country.dial_code ? '<span class="hidden shrink-0 text-xs font-bold text-brand-muted sm:inline">' + esc(country.dial_code) + '</span>' : '') + (country.lowest_price !== null ? '<span class="shrink-0 text-sm font-extrabold text-brand-navy">' + esc(money(country.lowest_price, country.options[0]?.currency, country.options[0]?.price_decimals)) + '</span>' : '');
            button.addEventListener('click', function () { chooseCountry(country.code); });
            countriesEl.appendChild(button);
        });
    }

    function chooseCountry(code) {
        state.country = code;
        renderCountrySelect();
        renderCountries(searchEl.value);
        setCountryOpen(false);
        renderOptions();
        optionStep.classList.remove('hidden');
        optionStep.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function renderOptions() {
        const app = selectedApp();
        const country = app ? app.countries.find(function (item) { return item.code === state.country; }) : null;
        optionsEl.innerHTML = '';
        document.getElementById('verification-selected-country').textContent = country ? country.name + (country.dial_code ? ' · ' + country.dial_code : '') : '';
        if (!country) return;

        country.options.forEach(function (option, index) {
            const optionName = app.label + ' number · ' + country.name + (country.options.length > 1 ? ' (option ' + (index + 1) + ')' : '');
            const card = document.createElement('div');
            card.className = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm';
            const available = option.available;
            const badge = available ? '<span class="rounded-full bg-brand-teal-soft px-2 py-1 text-xs font-bold text-brand-navy">Available</span>' : '<span class="rounded-full bg-slate-100 px-2 py-1 text-xs font-bold text-brand-muted">' + (option.provider_ready ? 'Unavailable' : 'Provider offline') + '</span>';
            let action = '';
            if (!isAuth) {
                action = '<a href="' + esc(loginUrl) + '" class="mt-5 inline-flex w-full items-center justify-center rounded-xl bg-brand-navy px-4 py-3 text-sm font-extrabold text-white hover:bg-brand-navy-light">Login to get number</a>';
            } else if (available) {
                action = '<form method="POST" action="' + esc(purchaseUrl) + '" class="mt-5"><input type="hidden" name="_token" value="' + esc(document.querySelector('meta[name=csrf-token]')?.content || '') + '"><input type="hidden" name="product_id" value="' + option.id + '"><input type="hidden" name="app_slug" value="' + esc(app.slug) + '"><input type="hidden" name="country_code" value="' + esc(country.code) + '"><input type="hidden" name="idempotency_key" value="verification-' + Date.now() + '-' + Math.random().toString(36).slice(2) + '"><button class="w-full rounded-xl bg-brand-teal px-4 py-3 text-sm font-extrabold text-brand-navy hover:bg-brand-gold">Get Number · ' + esc(money(option.price, option.currency, option.price_decimals)) + '</button></form>';
            } else {
                action = '<button disabled class="mt-5 w-full rounded-xl bg-slate-200 px-4 py-3 text-sm font-extrabold text-brand-muted">Unavailable</button>';
            }
            card.innerHTML = '<div class="flex items-start justify-between gap-3"><p class="text-xs font-bold uppercase tracking-wider text-brand-teal">' + esc(app.label) + '</p>' + badge + '</div><h3 class="mt-3 text-lg font-extrabold text-brand-navy">' + esc(optionName) + '</h3><p class="mt-2 line-clamp-3 text-sm text-brand-muted">' + esc('Receive the ' + app.label + ' verification SMS in your account. One number per order.') + '</p><div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-4"><span class="text-sm text-brand-muted">Price</span><span class="text-lg font-extrabold text-brand-navy">' + esc(money(option.price, option.currency, option.price_decimals)) + '</span></div>' + action;
            optionsEl.appendChild(card);
        });
    }

    document.querySelectorAll('.verification-app').forEach(function (button) {
        button.addEventListener('click', function () {
            state.app = button.dataset.app;
            state.country = null;
            document.querySelectorAll('.verification-app').forEach(function (el) { el.classList.remove('ring-4', 'ring-brand-teal/30'); });
            button.classList.add('ring-4', 'ring-brand-teal/30');
            document.getElementById('verification-selected-app').textContent = selectedApp()?.label || 'this app';
            searchEl.value = '';
            renderCountrySelect();
            renderCountries('');
            setCountryOpen(false);
            countryStep.classList.remove('hidden');
            optionStep.classList.add('hidden');
            countryStep.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    countryToggle.addEventListener('click', function () {
        setCountryOpen(countryPanel.classList.contains('hidden'));
    });

    document.addEventListener('click', function (event) {
        if (!countryToggle.contains(event.target) && !countryPanel.contains(event.target)) {
            setCountryOpen(false);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            setCountryOpen(false);
        }
    });

    searchEl.addEventListener('input', function () { renderCountries(searchEl.value); });

    document.getElementById('verification-back-app').addEventListener('click', function () {
        state.app = null;
        state.country = null;
        document.querySelectorAll('.verification-app').forEach(function (el) { el.classList.remove('ring-4', 'ring-brand-teal/30'); });
        setCountryOpen(false);
        renderCountrySelect();
        countryStep.classList.add('hidden');
        optionStep.classList.add('hidden');
        appsEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    document.getElementById('verification-back-country').addEventListener('click', function () {
        state.country = null;
        renderCountrySelect();
        renderCountries(searchEl.value);
        optionStep.classList.add('hidden');
        setCountryOpen(true);
        countryStep.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
})();
</script>
@endpush
@endsection
