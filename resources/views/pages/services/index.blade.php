@extends('layouts.site')

@php
    $isSmm = $selectedService === 'smm_service';
    $pageTitle = $isSmm ? 'Social Media Services | TrustVerifySMS' : 'SMS Verification Numbers | TrustVerifySMS';
    $pageDescription = $isSmm ? 'Choose a platform and start growing with social media services.' : 'Choose a verification service and check availability before checkout.';
    $heading = $isSmm ? 'Choose a platform and start growing.' : 'Choose a verification service.';
    $subheading = $isSmm ? '' : 'Pick a verification product, review price and availability, then complete checkout from your wallet.';
@endphp

@section('title', $pageTitle)
@section('description', $pageDescription)

@section('content')
<section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">{{ $isSmm ? 'Social Media Services' : 'SMS Verification Numbers' }}</p>
            <h1 class="mt-2 text-4xl font-extrabold text-brand-navy">{{ $heading }}</h1>
            @if($subheading)<p class="mt-3 max-w-2xl text-brand-muted">{{ $subheading }}</p>@endif
        </div>
        @if($selectedService !== 'smm_service' || $selectedGroup)
            <form method="GET" action="{{ route('services.index') }}" class="flex w-full max-w-xl gap-2">
                <input type="hidden" name="service" value="{{ $selectedService }}">
                @if($selectedService === 'smm_service' && $selectedBrandSlug)<input type="hidden" name="brand" value="{{ $selectedBrandSlug }}">@endif
                @if($selectedGroupSlug)<input type="hidden" name="group" value="{{ $selectedGroupSlug }}">@endif
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Search services..." class="w-full rounded-xl border-slate-300 px-4 py-3 text-sm focus:border-brand-teal focus:ring-brand-teal">
                <button class="rounded-xl bg-brand-navy px-5 py-3 text-sm font-bold text-white hover:bg-brand-navy-light">Search</button>
            </form>
        @endif
    </div>

    @if($errors->any())
        <div class="mt-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm font-semibold text-brand-error">{{ $errors->first() }}</div>
    @endif

    @include('partials.service-switcher', ['current' => $selectedService])

    @if($selectedService === 'smm_service')
        @if($awaitingBrand)
            <div id="smm-explorer" class="mt-8" data-endpoint="{{ route('services.smm-products') }}" data-authenticated="{{ auth()->check() ? '1' : '0' }}" data-csrf="{{ csrf_token() }}" data-login="{{ route('login') }}">
                <div data-smm-level="platforms">
                    <div class="flex flex-wrap gap-3">
                        @forelse($brandOptions as $brand)
                            <a href="{{ route('services.index', ['service' => 'smm_service', 'brand' => $brand['slug']]) }}" data-smm-brand="{{ $brand['slug'] }}" data-smm-brand-label="{{ $brand['label'] }}" data-smm-brand-logo="{{ $brand['logo'] }}" data-smm-brand-logo-url="{{ \App\Support\ServiceCatalogue::logoUrl($brand['logo'], 'ffffff') }}" data-smm-brand-color="{{ ltrim($brand['color'] ?? '071C1A', '#') }}" title="{{ $brand['label'] }} · {{ number_format($brand['product_count']) }} services" aria-label="Choose {{ $brand['label'] }} services" class="group flex h-[4.5rem] w-[4.75rem] flex-col items-center justify-center gap-1 rounded-2xl border border-slate-200 bg-white px-1.5 py-2 shadow-sm transition hover:-translate-y-0.5 hover:border-brand-teal/60 hover:shadow-md">
                                <img src="{{ \App\Support\ServiceCatalogue::logoUrl($brand['logo'], $brand['color'] ?? '071C1A') }}" alt="{{ $brand['label'] }} logo" class="h-8 w-8" loading="lazy">
                                <span class="w-full truncate text-center text-[10px] font-bold leading-none text-brand-navy">{{ $brand['label'] }}</span>
                            </a>
                        @empty
                            <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-brand-muted">No social media platforms are available yet.</div>
                        @endforelse
                    </div>
                </div>

                <div data-smm-level="categories" class="mt-8 hidden">
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" data-smm-back="platforms" class="text-sm font-bold text-brand-teal hover:text-brand-gold">← Platforms</button>
                        <div data-smm-category-brand class="flex items-center gap-3"></div>
                    </div>
                    <div data-smm-categories class="mt-5 flex flex-wrap gap-2"></div>
                </div>

                <div data-smm-level="services" class="mt-8 hidden">
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" data-smm-back="categories" class="text-sm font-bold text-brand-teal hover:text-brand-gold">← Categories</button>
                        <h2 id="smm-service-title" class="text-2xl font-extrabold text-brand-navy"></h2>
                        <span id="smm-service-count" data-smm-service-count class="rounded-full bg-brand-teal-soft px-3 py-1 text-xs font-bold text-brand-navy"></span>
                    </div>
                    <div data-smm-services class="mt-5 grid gap-5 sm:grid-cols-2 xl:grid-cols-3"></div>
                    <div data-smm-service-empty class="mt-5 hidden rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center text-brand-muted">No services are available for this category.</div>
                </div>

                <div data-smm-level="order" class="mt-8 hidden">
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" data-smm-back="services" class="text-sm font-bold text-brand-teal hover:text-brand-gold">← Services</button>
                        <h2 id="smm-order-title" class="text-2xl font-extrabold text-brand-navy"></h2>
                    </div>
                    <div id="smm-order-panel" class="mt-5"></div>
                </div>
            </div>

            <script>
            window.smmSummaries = @json($smmSummaries ?? []);
            (function () {
                const explorer = document.getElementById('smm-explorer');
                if (! explorer) return;

                const endpoint = explorer.dataset.endpoint;
                const loginUrl = explorer.dataset.login;
                const authenticated = explorer.dataset.authenticated === '1';
                const csrf = explorer.dataset.csrf || '';
                const summaries = window.smmSummaries || {};
                const levels = {};
                explorer.querySelectorAll('[data-smm-level]').forEach((level) => { levels[level.dataset.smmLevel] = level; });

                let currentBrand = null;
                let currentGroup = null;
                let currentProducts = [];
                let currentProduct = null;

                const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char]));
                const money = (value, decimals) => Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
                const uuid = () => (window.crypto && window.crypto.randomUUID) ? window.crypto.randomUUID() : `${Date.now()}-${Math.random().toString(16).slice(2)}`;
                const priceText = (product) => `${money(product.price, product.decimals)} ${product.currency}${product.is_per_1000 ? ' / 1,000' : ''}`;
                const qualityBadge = (quality) => {
                    const badges = {
                        high: ['High quality', 'bg-brand-teal-soft text-brand-navy'],
                        low: ['Low quality', 'bg-brand-gold/20 text-brand-navy'],
                    };
                    const badge = badges[quality];
                    return badge ? `<span class="rounded-full px-2 py-1 text-xs font-bold ${badge[1]}">${badge[0]}</span>` : '';
                };

                function show(level) {
                    Object.keys(levels).forEach((key) => levels[key].classList.toggle('hidden', key !== level));
                }

                explorer.querySelectorAll('[data-smm-back]').forEach((button) => {
                    button.addEventListener('click', () => {
                        const target = button.dataset.smmBack;
                        if (target === 'platforms') { currentBrand = null; currentGroup = null; currentProducts = []; currentProduct = null; }
                        if (target === 'categories') { currentGroup = null; currentProducts = []; currentProduct = null; }
                        if (target === 'services') { currentProducts = []; currentProduct = null; }
                        show(target);
                    });
                });

                explorer.querySelectorAll('[data-smm-brand]').forEach((link) => {
                    link.addEventListener('click', (event) => {
                        event.preventDefault();
                        selectBrand(link);
                    });
                });

                function selectBrand(link) {
                    currentBrand = { slug: link.dataset.smmBrand, label: link.dataset.smmBrandLabel, logo: link.dataset.smmBrandLogo, logoUrl: link.dataset.smmBrandLogoUrl, color: link.dataset.smmBrandColor };
                    currentGroup = null;
                    currentProducts = [];
                    currentProduct = null;

                    const brandBox = explorer.querySelector('[data-smm-category-brand]');
                    brandBox.innerHTML = `<span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/20 p-1.5"><img src="${esc(currentBrand.logoUrl)}" alt="" class="h-6 w-6"></span><h2 class="text-2xl font-extrabold text-brand-navy">${esc(currentBrand.label)} services</h2>`;

                    const wrap = explorer.querySelector('[data-smm-categories]');
                    const items = Object.values(summaries[currentBrand.slug] || {});
                    wrap.innerHTML = items.length
                        ? items.map((summary) => `<button type="button" data-smm-group="${esc(summary.slug)}" class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-brand-navy shadow-sm transition hover:border-brand-teal/60 hover:text-brand-teal">${esc(summary.label)} <span class="rounded-full bg-brand-teal-soft px-2 py-0.5 text-xs text-brand-navy">${Number(summary.count || 0).toLocaleString('en-US')}</span></button>`).join('')
                        : '<div class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-brand-muted">No categories are available for this platform.</div>';

                    wrap.querySelectorAll('[data-smm-group]').forEach((button) => button.addEventListener('click', () => selectGroup(button.dataset.smmGroup)));
                    show('categories');
                }

                function selectGroup(groupSlug) {
                    const groups = summaries[currentBrand.slug] || {};
                    currentGroup = groups[groupSlug] || { slug: groupSlug, label: groupSlug.replace(/_/g, ' ') };
                    currentProducts = [];
                    currentProduct = null;

                    document.getElementById('smm-service-title').textContent = currentGroup.label;
                    const servicesBox = explorer.querySelector('[data-smm-services]');
                    const empty = explorer.querySelector('[data-smm-service-empty]');
                    document.getElementById('smm-service-count').textContent = '';
                    empty.classList.add('hidden');
                    servicesBox.innerHTML = '<div class="col-span-full rounded-2xl border border-slate-200 bg-white p-8 text-center text-brand-muted">Loading services…</div>';
                    show('services');

                    fetch(`${endpoint}?brand=${encodeURIComponent(currentBrand.slug)}&group=${encodeURIComponent(groupSlug)}`, { headers: { 'Accept': 'application/json' } })
                        .then((response) => {
                            if (! response.ok) throw new Error('Unable to load services.');
                            return response.json();
                        })
                        .then((data) => {
                            currentProducts = data.products || [];
                            renderServices();
                        })
                        .catch(() => {
                            servicesBox.innerHTML = '<div class="col-span-full rounded-2xl border border-red-200 bg-red-50 p-8 text-center text-brand-error">Unable to load services right now.</div>';
                        });
                }

                function renderServices() {
                    const grid = explorer.querySelector('[data-smm-services]');
                    const empty = explorer.querySelector('[data-smm-service-empty]');
                    const count = explorer.querySelector('[data-smm-service-count]');

                    count.textContent = currentProducts.length ? `${currentProducts.length} service${currentProducts.length === 1 ? '' : 's'}` : '';
                    empty.classList.toggle('hidden', currentProducts.length > 0);

                    grid.innerHTML = currentProducts.map((product, index) => {
                        const delivery = product.delivery ? `<div class="col-span-2"><span class="block text-brand-muted">Estimated delivery</span><span class="font-semibold text-brand-text">${esc(product.delivery)}</span></div>` : '';
                        const refill = product.refill ? `<div class="col-span-2"><span class="block text-brand-muted">Refill / guarantee</span><span class="font-semibold text-brand-text">${esc(product.refill)}</span></div>` : '';
                        return `<button type="button" data-smm-product-index="${index}" class="w-full rounded-2xl border border-slate-200 bg-white p-5 text-left shadow-sm transition hover:-translate-y-1 hover:shadow-xl">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-2"><p class="text-xs font-bold uppercase tracking-wider text-brand-teal">${esc(currentBrand.label)}</p>${qualityBadge(product.quality)}</div>
                                <span class="rounded-full px-2 py-1 text-xs font-bold ${product.available ? 'bg-brand-teal-soft text-brand-navy' : 'bg-slate-100 text-brand-muted'}">${product.available ? 'Available' : 'Unavailable'}</span>
                            </div>
                            <h3 class="mt-3 line-clamp-2 text-lg font-extrabold text-brand-navy">${esc(product.name)}</h3>
                            <p class="mt-2 line-clamp-3 text-sm text-brand-muted">${esc(product.description || product.summary || '')}</p>
                            <div class="mt-4 grid grid-cols-2 gap-2 border-t border-slate-100 pt-4 text-sm">
                                <div><span class="block text-brand-muted">Price</span><span class="font-extrabold text-brand-navy">${esc(priceText(product))}</span></div>
                                <div><span class="block text-brand-muted">Min order</span><span class="font-semibold text-brand-text">${Number(product.min_order || 1).toLocaleString('en-US')}</span></div>
                                <div><span class="block text-brand-muted">Max order</span><span class="font-semibold text-brand-text">${product.max_order ? Number(product.max_order).toLocaleString('en-US') : 'Unlimited'}</span></div>${delivery}${refill}
                            </div>
                            <p class="mt-4 text-sm font-bold text-brand-teal">Select service →</p>
                        </button>`;
                    }).join('');

                    grid.querySelectorAll('[data-smm-product-index]').forEach((button) => button.addEventListener('click', () => selectProduct(Number(button.dataset.smmProductIndex))));
                }

                function selectProduct(index) {
                    currentProduct = currentProducts[index];
                    if (! currentProduct) return;
                    document.getElementById('smm-order-title').textContent = currentProduct.name;
                    renderOrderPanel();
                    show('order');
                }

                function factsHtml(product) {
                    const delivery = product.delivery ? `<div class="col-span-2"><dt class="text-xs font-bold uppercase text-brand-muted">Estimated delivery</dt><dd class="mt-1 text-sm font-semibold text-brand-text">${esc(product.delivery)}</dd></div>` : '';
                    const refill = `<div class="col-span-2"><dt class="text-xs font-bold uppercase text-brand-muted">Refill / guarantee</dt><dd class="mt-1 text-sm font-semibold text-brand-text">${esc(product.refill || 'Not stated by the supplier')}</dd></div>`;
                    const requirements = (product.requirements || []).length ? `<div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-400/30 dark:bg-amber-500/10"><p class="text-xs font-bold uppercase text-amber-800 dark:text-amber-300">Important before you order</p><ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-brand-text">${product.requirements.map((item) => `<li>${esc(item)}</li>`).join('')}</ul></div>` : '';
                    const note = product.delivery ? '<p class="mt-3 text-xs text-brand-muted">Delivery times are estimates and may vary.</p>' : '';
                    return `<dl class="mt-4 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Price</dt><dd class="mt-1 font-extrabold text-brand-navy">${esc(priceText(product))}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Min order</dt><dd class="mt-1 font-semibold text-brand-text">${Number(product.min_order || 1).toLocaleString('en-US')}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Max order</dt><dd class="mt-1 font-semibold text-brand-text">${product.max_order ? Number(product.max_order).toLocaleString('en-US') : 'Unlimited'}</dd></div>${delivery}${refill}
                    </dl>${note}${requirements}`;
                }

                function fieldsHtml(product) {
                    const quick = product.is_per_1000 ? `<div class="mt-3 flex flex-wrap gap-2">${[100, 500, 1000, 2500].map((amount) => `<button type="button" class="smm-quick rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold text-brand-navy hover:border-brand-teal hover:bg-brand-teal-soft" data-quantity="${amount}">${amount.toLocaleString('en-US')}</button>`).join('')}</div>` : '';
                    return `<div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label class="text-sm font-bold text-brand-text" for="smm-quantity">Enter Amount</label>
                            ${quick}
                            <input id="smm-quantity" name="quantity" type="number" min="${product.min_order}" max="${product.max_order || 1000000}" value="${product.min_order}" required class="mt-3 w-full rounded-xl border-slate-300 px-4 py-3">
                        </div>
                        <div>
                            <label class="text-sm font-bold text-brand-text" for="smm-link">Target link / username *</label>
                            <input id="smm-link" name="link" type="text" maxlength="2048" autocomplete="off" required placeholder="${esc(product.link_placeholder || 'https://...')}" class="mt-3 w-full rounded-xl border-slate-300 px-4 py-3">
                            <p id="smm-link-error" class="mt-2 hidden text-sm font-bold text-brand-error"></p>
                        </div>
                        <div>
                            <label class="text-sm font-bold text-brand-text" for="smm-service">Service</label>
                            <input id="smm-service" name="service" type="text" maxlength="120" value="${esc(String(product.name || '').slice(0, 120))}" title="${esc(product.name || '')}" readonly class="mt-3 w-full cursor-default truncate rounded-xl border-slate-300 bg-slate-50 px-4 py-3 text-brand-text">
                        </div>
                    </div>
                    <div class="mt-5 flex flex-col gap-3 rounded-2xl bg-brand-bg p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div><p class="text-sm text-brand-muted">Total</p><p id="smm-total" class="text-2xl font-extrabold text-brand-navy"></p></div>
                        <p id="smm-order-error" class="hidden text-sm font-bold text-brand-error"></p>
                    </div>`;
                }

                function renderOrderPanel() {
                    const product = currentProduct;
                    const panel = document.getElementById('smm-order-panel');
                    const details = `<div class="max-w-2xl">
                        <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">${esc(currentBrand.label)} · ${esc(currentGroup ? currentGroup.label : '')}</p>
                        <h3 class="mt-1 text-2xl font-extrabold text-brand-navy">${esc(product.name)}</h3>
                        <p class="mt-2 text-sm text-brand-muted">${esc(product.description || product.summary || '')}</p>
                        ${product.quality ? `<div class="mt-2">${qualityBadge(product.quality)}</div>` : ''}
                        ${factsHtml(product)}
                    </div>`;

                    if (authenticated) {
                        panel.innerHTML = `<div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"><div class="flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between">${details}<form id="smm-order-form" method="POST" action="${esc(product.order_url)}" data-check-url="${esc(product.check_link_url || '')}" novalidate class="w-full max-w-xl space-y-5"><div id="smm-fields">${fieldsHtml(product)}</div><div id="smm-review" class="hidden" aria-live="polite"></div><input type="hidden" name="_token" value="${esc(csrf)}"><input type="hidden" name="idempotency_key" value="${uuid()}"><button id="smm-order-submit" type="submit" class="w-full rounded-xl bg-brand-navy px-5 py-3 text-sm font-extrabold text-white hover:bg-brand-navy-light">Review order</button></form></div></div>`;
                    } else {
                        panel.innerHTML = `<div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"><div class="flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between">${details}<div class="w-full max-w-xl">${fieldsHtml(product)}<a href="${esc(loginUrl)}" class="mt-5 block w-full rounded-xl bg-brand-navy px-5 py-3 text-center text-sm font-extrabold text-white hover:bg-brand-navy-light">Sign in to order</a><p class="mt-2 text-center text-xs text-brand-muted">Sign in to place this order from your wallet.</p></div></div></div>`;
                    }

                    bindOrder(product);
                }

                function bindOrder(product) {
                    const quantity = document.getElementById('smm-quantity');
                    const total = document.getElementById('smm-total');
                    const error = document.getElementById('smm-order-error');
                    const submit = document.getElementById('smm-order-submit');
                    const min = Number(product.min_order || 1);
                    const max = product.max_order ? Number(product.max_order) : 1000000;

                    const update = () => {
                        const qty = Number(quantity.value || 0);
                        const valid = qty >= min && qty <= max;
                        const value = product.is_per_1000 ? product.price * qty / 1000 : product.price * qty;
                        total.textContent = `${money(value, product.decimals)} ${product.currency}`;
                        error.textContent = valid ? '' : `Enter an amount between ${min.toLocaleString('en-US')} and ${max.toLocaleString('en-US')}.`;
                        error.classList.toggle('hidden', valid);
                        if (submit) submit.disabled = ! valid;
                    };

                    const form = document.getElementById('smm-order-form');
                    const link = document.getElementById('smm-link');
                    const linkError = document.getElementById('smm-link-error');
                    const showLinkError = (message) => {
                        linkError.textContent = message || '';
                        linkError.classList.toggle('hidden', ! message);
                        link.classList.toggle('border-red-400', !! message);
                    };
                    link.addEventListener('input', () => showLinkError(''));

                    const fields = document.getElementById('smm-fields');
                    const review = document.getElementById('smm-review');
                    const resetSubmit = () => { submit.disabled = false; submit.textContent = 'Review order'; };
                    const showReview = () => {
                        const qty = Number(quantity.value || 0);
                        const value = product.is_per_1000 ? product.price * qty / 1000 : product.price * qty;
                        const row = (label, content) => `<div class="flex flex-col gap-0.5 py-2 sm:flex-row sm:justify-between sm:gap-4"><dt class="text-sm text-brand-muted">${label}</dt><dd class="min-w-0 break-all text-sm font-bold text-brand-navy sm:text-right">${content}</dd></div>`;
                        review.innerHTML = `<div class="rounded-2xl border border-brand-teal/40 bg-brand-teal-soft/40 p-5">
                            <h4 class="text-lg font-extrabold text-brand-navy">Review your order</h4>
                            <dl class="mt-3 divide-y divide-slate-200">
                                ${row('Platform', esc(currentBrand.label))}
                                ${row('Service', esc(product.name))}
                                ${row('Link', esc(link.value))}
                                ${row('Quantity', qty.toLocaleString('en-US'))}
                                ${product.delivery ? row('Estimated delivery', esc(product.delivery)) : ''}
                                ${row('Total to pay', `<span class="text-xl">${money(value, product.decimals)} ${esc(product.currency)}</span>`)}
                            </dl>
                            <p class="mt-3 text-xs text-brand-muted">The total is taken from your wallet balance. Your order is sent automatically and you can follow it step by step in My Orders. Delivery times are supplier estimates and may vary.</p>
                            <div class="mt-4 grid gap-2 sm:grid-cols-2">
                                <button type="button" data-review-edit class="rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm font-extrabold text-brand-navy hover:border-brand-teal">Edit order</button>
                                <button type="button" data-review-confirm class="rounded-xl bg-brand-navy px-4 py-3 text-sm font-extrabold text-white hover:bg-brand-navy-light">Confirm and pay</button>
                            </div>
                        </div>`;
                        fields.classList.add('hidden');
                        submit.classList.add('hidden');
                        review.classList.remove('hidden');
                        review.querySelector('[data-review-edit]').addEventListener('click', () => {
                            review.classList.add('hidden');
                            fields.classList.remove('hidden');
                            submit.classList.remove('hidden');
                            resetSubmit();
                        });
                        review.querySelector('[data-review-confirm]').addEventListener('click', (event) => {
                            event.currentTarget.disabled = true;
                            event.currentTarget.textContent = 'Placing order…';
                            form.submit();
                        });
                        review.querySelector('[data-review-confirm]').focus();
                    };

                    if (form) form.addEventListener('submit', (event) => {
                        event.preventDefault();
                        const qty = Number(quantity.value || 0);
                        if (! (qty >= min && qty <= max)) { update(); quantity.focus(); return; }
                        const value = link.value.trim();
                        if (! value) { showLinkError('Enter the target link or username for this service.'); link.focus(); return; }
                        if (! form.dataset.checkUrl) { showReview(); return; }

                        submit.disabled = true;
                        submit.textContent = 'Checking link…';
                        fetch(form.dataset.checkUrl, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ link: value }),
                        })
                            .then((response) => { if (! response.ok) throw new Error(); return response.json(); })
                            .then((data) => {
                                if (! data.valid) {
                                    showLinkError(data.error);
                                    link.focus();
                                    resetSubmit();
                                    return;
                                }
                                link.value = data.link;
                                showReview();
                            })
                            .catch(() => {
                                showLinkError('Could not check the link. Please try again.');
                                resetSubmit();
                            });
                    });

                    quantity.addEventListener('input', update);
                    document.querySelectorAll('.smm-quick').forEach((button) => button.addEventListener('click', () => {
                        quantity.value = button.dataset.quantity;
                        update();
                    }));
                    update();
                }
            })();
            </script>
        @elseif($brandComingSoon)
            <div class="mt-8 rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center">
                <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Coming soon</p>
                <h2 class="mt-3 text-3xl font-extrabold text-brand-navy">{{ $selectedBrand['label'] }}</h2>
                <p class="mx-auto mt-3 max-w-2xl text-brand-muted">Price-checked services for this platform are not available yet. We will publish them only when the catalogue and pricing are verified.</p>
                <a href="{{ route('services.index', ['service' => 'smm_service']) }}" class="mt-6 inline-flex rounded-xl bg-brand-navy px-5 py-3 text-sm font-bold text-white hover:bg-brand-navy-light">Choose another platform</a>
            </div>
        @elseif($groupComingSoon)
            <div class="mt-8 rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center">
                <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Coming soon</p>
                <h2 class="mt-3 text-3xl font-extrabold text-brand-navy">{{ $selectedGroup['label'] }} on {{ $selectedBrand['label'] }}</h2>
                <p class="mx-auto mt-3 max-w-2xl text-brand-muted">This service is not available yet at a verified price. We will only show it when pricing is confirmed.</p>
                <a href="{{ route('services.index', ['service' => 'smm_service', 'brand' => $selectedBrandSlug]) }}" class="mt-6 inline-flex rounded-xl bg-brand-navy px-5 py-3 text-sm font-bold text-white hover:bg-brand-navy-light">Back to {{ $selectedBrand['label'] }} services</a>
            </div>
        @elseif($selectedGroup)
            <div class="mt-8">
                <div class="mb-5 flex flex-wrap items-center gap-3">
                    <a href="{{ route('services.index', ['service' => 'smm_service', 'brand' => $selectedBrandSlug]) }}" class="text-sm font-bold text-brand-teal hover:text-brand-gold">← {{ $selectedBrand['label'] }} services</a>
                    <h2 class="text-2xl font-extrabold text-brand-navy">{{ $selectedGroup['label'] }} on {{ $selectedBrand['label'] }}</h2>
                    <span class="rounded-full bg-brand-teal-soft px-3 py-1 text-xs font-bold text-brand-navy">{{ number_format($products->total()) }} options</span>
                </div>

                @if($products->isEmpty())
                    <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center text-brand-muted">No options match your search.</div>
                @else
                    <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach($products as $product)
                            <a href="{{ route('services.show', $product) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-1 hover:shadow-xl">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="flex items-center gap-2"><p class="text-xs font-bold uppercase tracking-wider text-brand-teal">{{ $selectedBrand['label'] }}</p>@if($product->smm_quality)<span class="rounded-full px-2 py-1 text-xs font-bold {{ $product->smm_quality === 'high' ? 'bg-brand-teal-soft text-brand-navy' : 'bg-brand-gold/20 text-brand-navy' }}">{{ $product->smm_quality === 'high' ? 'High quality' : 'Low quality' }}</span>@endif</div>
                                    <span class="rounded-full px-2 py-1 text-xs font-bold {{ $product->isAvailable() ? 'bg-brand-teal-soft text-brand-navy' : 'bg-slate-100 text-brand-muted' }}">{{ $product->isAvailable() ? 'Available' : 'Unavailable' }}</span>
                                </div>
                                <h3 class="mt-3 line-clamp-2 text-lg font-extrabold text-brand-navy">{{ $product->name }}</h3>
                                <p class="mt-2 line-clamp-3 text-sm text-brand-muted">{{ $product->summary }}</p>
                                @php($delivery = $product->estimatedDelivery())
                                <div class="mt-4 grid grid-cols-2 gap-2 border-t border-slate-100 pt-4 text-sm">
                                    <div><span class="block text-brand-muted">Price</span><span class="font-extrabold text-brand-navy">{{ number_format((float) $product->price, $product->priceDecimals()) }} {{ $product->currency }}{{ $product->priceSuffix() }}</span></div>
                                    <div><span class="block text-brand-muted">Min order</span><span class="font-semibold text-brand-text">{{ number_format($product->min_order ?? 1) }}</span></div>
                                    <div><span class="block text-brand-muted">Max order</span><span class="font-semibold text-brand-text">{{ $product->max_order ? number_format($product->max_order) : 'Unlimited' }}</span></div>
                                    @if($delivery)<div class="col-span-2"><span class="block text-brand-muted">Est. delivery</span><span class="font-semibold text-brand-text">{{ $delivery }}</span></div>@endif
                                </div>
                                <p class="mt-4 text-sm font-bold text-brand-teal">Select service →</p>
                            </a>
                        @endforeach
                    </div>
                    <div class="mt-8">{{ $products->links() }}</div>
                @endif
            </div>
        @else
            <div class="mt-8">
                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('services.index', ['service' => 'smm_service']) }}" class="text-sm font-bold text-brand-teal hover:text-brand-gold">← Platforms</a>
                    <div class="flex flex-wrap gap-2" aria-label="Social media platforms">
                        @foreach($brandOptions as $platform)
                            <a href="{{ route('services.index', ['service' => 'smm_service', 'brand' => $platform['slug']]) }}" title="{{ $platform['label'] }}" aria-label="{{ $platform['label'] }}{{ $platform['slug'] === $selectedBrandSlug ? ' (selected)' : '' }}" class="flex h-[4.25rem] w-[4.75rem] flex-col items-center justify-center gap-1 rounded-xl border bg-white px-1 py-1.5 transition {{ $platform['slug'] === $selectedBrandSlug ? 'border-brand-teal ring-2 ring-brand-teal/30' : 'border-slate-200 hover:border-brand-teal/60 hover:shadow-sm' }}">
                                <img src="{{ \App\Support\ServiceCatalogue::logoUrl($platform['logo'], $platform['color'] ?? '071C1A') }}" alt="" class="h-6 w-6" loading="lazy">
                                <span class="w-full truncate text-center text-[10px] font-bold leading-none text-brand-navy">{{ $platform['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>

                <div class="mt-6">
                    <h2 class="text-2xl font-extrabold text-brand-navy">{{ $selectedBrand['label'] }} services</h2>
                    <p class="mt-1 text-sm text-brand-muted">Choose a category. Only categories with verified services are shown.</p>
                </div>

                <div class="mt-5 flex flex-wrap gap-2">
                    @foreach($brandSummaries as $summary)
                        <a href="{{ route('services.index', ['service' => 'smm_service', 'brand' => $selectedBrandSlug, 'group' => $summary['slug']]) }}" class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-brand-navy shadow-sm transition hover:border-brand-teal/60 hover:text-brand-teal">
                            {{ $summary['label'] }} <span class="rounded-full bg-brand-teal-soft px-2 py-0.5 text-xs text-brand-navy">{{ number_format($summary['count']) }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    @elseif($comingSoon)
        <div class="mt-8 rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center">
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Coming soon</p>
            <h2 class="mt-3 text-3xl font-extrabold text-brand-navy">{{ $selectedServiceLabel }}</h2>
            <p class="mx-auto mt-3 max-w-2xl text-brand-muted">This service is not available yet. We are preparing verified inventory and pricing, and it will appear here as soon as it is ready.</p>
            <a href="{{ route('services.index', ['service' => 'smm_service']) }}" class="mt-6 inline-flex rounded-xl bg-brand-navy px-5 py-3 text-sm font-bold text-white hover:bg-brand-navy-light">Browse social media services</a>
        </div>
    @else
        <div class="mt-8 grid gap-8 lg:grid-cols-[240px_1fr]">
            <aside class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="font-extrabold text-brand-navy">Categories</h2>
                <form method="GET" class="mt-4 space-y-2">
                    <input type="hidden" name="service" value="{{ $selectedService }}">
                    @if(request('q'))<input type="hidden" name="q" value="{{ request('q') }}">@endif
                    <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-brand-bg">
                        <input type="radio" name="category_id" value="" {{ ! request('category_id') ? 'checked' : '' }} class="text-brand-teal focus:ring-brand-teal">
                        <span>All categories</span>
                    </label>
                    @foreach($categories as $category)
                        <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-brand-bg">
                            <input type="radio" name="category_id" value="{{ $category->id }}" {{ request('category_id') == $category->id ? 'checked' : '' }} class="text-brand-teal focus:ring-brand-teal">
                            <span>{{ $category->name }}</span>
                        </label>
                    @endforeach
                    <button class="mt-3 w-full rounded-xl bg-brand-navy px-4 py-2 text-sm font-bold text-white">Apply</button>
                </form>
            </aside>

            <div>
                @if($products->isEmpty())
                    <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center text-brand-muted">No active products match your filters.</div>
                @else
                    <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach($products as $product)
                            <a href="{{ route('services.show', $product) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-1 hover:shadow-xl">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="text-xs font-bold uppercase tracking-wider text-brand-teal">{{ $product->category?->name ?? str_replace('_', ' ', $product->type) }}</p>
                                    <span class="rounded-full px-2 py-1 text-xs font-bold {{ $product->isAvailable() ? 'bg-brand-teal-soft text-brand-navy' : 'bg-slate-100 text-brand-muted' }}">{{ $product->isAvailable() ? 'Available' : 'Unavailable' }}</span>
                                </div>
                                <h3 class="mt-3 text-lg font-extrabold text-brand-navy">{{ $product->name }}</h3>
                                <p class="mt-2 line-clamp-3 text-sm text-brand-muted">{{ $product->summary }}</p>
                                <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-4">
                                    <span class="text-sm font-bold text-brand-navy">{{ number_format((float) $product->price, $product->priceDecimals()) }} {{ $product->currency }}{{ $product->priceSuffix() }}</span>
                                    <span class="text-xs font-semibold text-brand-muted">Min {{ $product->min_order ?? 1 }}</span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                    <div class="mt-8">{{ $products->links() }}</div>
                @endif
            </div>
        </div>
    @endif
</section>
@endsection
