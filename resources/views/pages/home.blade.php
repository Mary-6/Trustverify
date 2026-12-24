@extends('layouts.site')

@section('title', 'TrustVerifySMS | Social Media Growth & SMS Verification')
@section('description', 'Buy social media services for Instagram, TikTok, Facebook, YouTube, Telegram and WhatsApp, plus virtual numbers for SMS verification with secure wallet checkout.')

@section('content')
<section class="relative overflow-hidden bg-brand-navy text-white">
    <div class="absolute inset-0 opacity-30" style="background-image: radial-gradient(circle at 15% 20%, #2563EB 0, transparent 32%), radial-gradient(circle at 85% 15%, #60A5FA 0, transparent 28%), radial-gradient(circle at 65% 90%, #2563EB 0, transparent 30%);"></div>
    <div class="absolute inset-x-0 bottom-0 h-28 bg-gradient-to-t from-brand-bg to-transparent"></div>
    <div class="relative mx-auto max-w-7xl px-4 pb-20 pt-16 sm:px-6 lg:px-8 lg:pb-28 lg:pt-24">
        <div class="max-w-4xl">
            @if($smmEnabled)
            <p class="inline-flex rounded-full border border-brand-teal/40 bg-brand-teal/10 px-4 py-1 text-sm font-bold text-brand-teal">Cameroon-focused social media & verification marketplace</p>
            <h1 class="mt-6 text-4xl font-extrabold leading-tight sm:text-5xl lg:text-6xl">Grow your social media with fast, affordable services.</h1>
            <p class="mt-6 text-lg leading-8 text-slate-300">Buy followers, likes, views, shares, comments and subscribers for Instagram, TikTok, Facebook, YouTube, Telegram and WhatsApp — plus virtual numbers for SMS verification. Prices and availability are shown before you pay.</p>
            @else
            <p class="inline-flex rounded-full border border-white/20 bg-white/10 px-4 py-1 text-sm font-bold text-white">SMS verification numbers · {{ number_format($stats['countries']) }} countries</p>
            <h1 class="mt-6 text-4xl font-extrabold leading-tight sm:text-5xl lg:text-6xl">Real numbers for SMS verification, in seconds.</h1>
            <p class="mt-6 text-lg leading-8 text-slate-300">Choose an app, pick a country and receive your verification code online. Each country has its own price in FCFA, shown before you pay from your wallet.</p>
            @endif
            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('register') }}" class="inline-flex items-center justify-center rounded-xl bg-brand-teal px-6 py-3 text-sm font-extrabold text-brand-navy shadow-lg shadow-brand-teal/20 hover:bg-brand-gold">Get started</a>
                <a href="{{ $smmEnabled ? route('services.index', ['service' => 'smm_service']) : route('verification.index') }}" class="inline-flex items-center justify-center rounded-xl border border-white/20 bg-white/5 px-6 py-3 text-sm font-extrabold text-white backdrop-blur hover:bg-white/10">{{ $smmEnabled ? 'Explore services' : 'Get a number' }}</a>
            </div>
            <div class="mt-10 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @if($smmEnabled)
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4 backdrop-blur"><p class="text-2xl font-extrabold text-brand-teal">{{ number_format($stats['smm']) }}</p><p class="text-sm text-slate-300">Active social media services</p></div>
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4 backdrop-blur"><p class="text-2xl font-extrabold text-brand-teal">{{ number_format($stats['platforms']) }}</p><p class="text-sm text-slate-300">Platforms covered</p></div>
                @else
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4 backdrop-blur"><p class="text-2xl font-extrabold text-brand-teal">{{ number_format($stats['countries']) }}</p><p class="text-sm text-slate-300">Countries available</p></div>
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4 backdrop-blur"><p class="text-2xl font-extrabold text-brand-teal">{{ number_format($stats['apps']) }}</p><p class="text-sm text-slate-300">Supported apps</p></div>
                @endif
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4 backdrop-blur"><p class="text-2xl font-extrabold text-brand-teal">{{ number_format($stats['verification']) }}</p><p class="text-sm text-slate-300">Active verification products</p></div>
            </div>
        </div>
    </div>
</section>

<section id="services" class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
    @if($smmEnabled)
    @php
        $homeServiceOptions = [
            'smm_service' => ['label' => 'Social Media Services', 'hint' => 'Grow your social media presence with services such as followers, likes, views, subscribers, comments and shares.'],
            'virtual_number' => ['label' => 'SMS Verification Numbers', 'hint' => 'Get virtual phone numbers to receive SMS verification codes for supported applications.'],
        ];
        $liveBrands = $brandStats->pluck('slug')->all();
    @endphp
    <div class="mb-10 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7" data-home-picker>
        <div class="grid gap-4 md:grid-cols-[minmax(0,22rem)_1fr] md:items-center md:gap-8">
            <div>
                <label for="home-service-picker" class="block text-sm font-extrabold uppercase tracking-wider text-brand-teal">What do you need?</label>
                <select id="home-service-picker" aria-describedby="home-service-hint" aria-controls="home-panel-smm_service home-panel-virtual_number" class="mt-2 w-full cursor-pointer rounded-xl border-slate-300 bg-white py-3.5 pl-4 pr-10 text-base font-bold text-brand-navy focus:border-brand-teal focus:ring-brand-teal">
                    @foreach($homeServiceOptions as $slug => $option)
                        <option value="{{ $slug }}" data-hint="{{ $option['hint'] }}">{{ $option['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <p id="home-service-hint" class="text-base leading-7 text-brand-muted" aria-live="polite">{{ $homeServiceOptions['smm_service']['hint'] }}</p>
        </div>
    </div>

    <div id="home-panel-smm_service" data-home-panel="smm_service">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div class="max-w-3xl">
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Social Media Services</p>
            <h2 class="mt-2 text-3xl font-extrabold text-brand-navy sm:text-4xl">Choose a platform and start growing.</h2>
            <p class="mt-3 text-brand-muted">Every card opens the live catalogue for that platform. Compare services, review requirements and check pricing before checkout.</p>
        </div>
        <a href="{{ route('services.index', ['service' => 'smm_service']) }}" class="text-sm font-bold text-brand-teal hover:text-brand-gold">Browse all social media services →</a>
    </div>

    <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        @forelse($brandStats as $brand)
            <a href="{{ route('services.index', ['service' => 'smm_service', 'brand' => $brand['slug']]) }}" class="group relative overflow-hidden rounded-3xl border border-slate-200 bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:border-brand-teal/50 hover:shadow-2xl">
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-brand-teal to-brand-gold opacity-80"></div>
                <div class="flex items-start justify-between gap-4">
                    <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-navy text-white shadow-sm">
                        <img src="{{ \App\Support\ServiceCatalogue::logoUrl($brand['logo'] ?? $brand['slug']) }}" alt="{{ $brand['name'] }} logo" class="h-6 w-6" loading="lazy">
                    </span>
                    <span class="rounded-full bg-brand-teal-soft px-3 py-1 text-xs font-bold text-brand-navy">Live</span>
                </div>
                <h3 class="mt-5 text-xl font-extrabold text-brand-navy group-hover:text-brand-teal">{{ $brand['name'] }}</h3>
                <p class="mt-2 min-h-[3.5rem] text-sm leading-6 text-brand-muted">{{ $brand['description'] }}</p>
                <div class="mt-4 rounded-2xl bg-brand-bg px-4 py-3 text-sm">
                    <p class="font-bold text-brand-navy">Popular services</p>
                    <p class="mt-1 text-brand-muted">{{ $brand['service_examples'] ?: 'Followers, likes and engagement' }}</p>
                </div>
                <div class="mt-5 flex items-center justify-between border-t border-slate-100 pt-4 text-sm">
                    <span class="font-semibold text-brand-muted">{{ number_format($brand['products_count']) }} products</span>
                    <span class="font-extrabold text-brand-teal">Choose service →</span>
                </div>
            </a>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-brand-muted sm:col-span-2 lg:col-span-3">No active social media services are published yet.</div>
        @endforelse
    </div>

        <div class="mt-8">
            <p class="text-sm font-bold text-brand-navy">Supported platforms</p>
            <div class="mt-3 flex flex-wrap gap-3">
                @foreach($allBrands as $slug => $brand)
                    @php($live = in_array($slug, $liveBrands, true))
                    <a href="{{ route('services.index', ['service' => 'smm_service', 'brand' => $slug]) }}" class="flex w-[5.5rem] flex-col items-center gap-1.5 rounded-2xl border border-slate-200 bg-white px-2 py-3 shadow-sm transition hover:-translate-y-0.5 hover:border-brand-teal/60" aria-label="{{ $brand['label'] }}{{ $live ? '' : ' (coming soon)' }}">
                        <img src="{{ \App\Support\ServiceCatalogue::logoUrl($brand['logo'], $brand['color']) }}" alt="" class="h-8 w-8" loading="lazy">
                        <span class="w-full truncate text-center text-[11px] font-bold text-brand-navy">{{ $slug === 'x-twitter' ? 'X (Twitter)' : $brand['label'] }}</span>
                        @unless($live)<span class="rounded-full bg-slate-100 px-1.5 text-[10px] font-bold text-brand-muted">Soon</span>@endunless
                    </a>
                @endforeach
            </div>
        </div>
    </div>

    <div id="home-panel-virtual_number" data-home-panel="virtual_number" hidden>
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div class="max-w-3xl">
                <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">SMS Verification Numbers</p>
                <h2 class="mt-2 text-3xl font-extrabold text-brand-navy sm:text-4xl">Pick an app, choose a country, get your code.</h2>
                <p class="mt-3 text-brand-muted">Each app and country has its own price, shown before you pay. If no code arrives, the amount goes back to your wallet.</p>
            </div>
            <a href="{{ route('verification.index') }}" class="text-sm font-bold text-brand-teal hover:text-brand-gold">See all apps and countries →</a>
        </div>
        <div class="mt-8 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @forelse($verificationApps as $app)
                <a href="{{ route('verification.index') }}" class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-brand-teal/60">
                    <img src="https://cdn.simpleicons.org/{{ $app['logo'] }}/{{ ltrim($app['color'] ?? '#0F172A', '#') }}" alt="" class="h-7 w-7 shrink-0" loading="lazy" onerror="this.style.visibility='hidden'">
                    <span class="min-w-0"><span class="block truncate text-sm font-extrabold text-brand-navy">{{ $app['label'] }}</span><span class="block text-xs text-brand-muted">{{ number_format($app['countries']) }} {{ \Illuminate\Support\Str::plural('country', $app['countries']) }}</span></span>
                </a>
            @empty
                <div class="col-span-full rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-brand-muted">Verification apps will appear here when numbers are in stock.</div>
            @endforelse
        </div>
        @if(count($virtualCountries))
            <div class="mt-6 flex flex-wrap gap-2" aria-label="Supported countries">
                @foreach(collect($virtualCountries)->take(12) as $country)
                    <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-brand-navy"><img src="https://flagcdn.com/w40/{{ strtolower($country['code']) }}.png" alt="" class="h-3.5 w-5 rounded-sm object-cover" loading="lazy">{{ $country['name'] }}</span>
                @endforeach
                <a href="#virtual-countries" class="inline-flex items-center rounded-full px-3 py-1.5 text-xs font-extrabold text-brand-teal">More countries ↓</a>
            </div>
        @endif
    </div>

    <script>
        (() => {
            const picker = document.getElementById('home-service-picker');
            if (! picker) return;
            const hint = document.getElementById('home-service-hint');
            const apply = () => {
                document.querySelectorAll('[data-home-panel]').forEach((panel) => { panel.hidden = panel.dataset.homePanel !== picker.value; });
                hint.textContent = picker.options[picker.selectedIndex].dataset.hint;
            };
            picker.addEventListener('change', apply);
            apply();
        })();
    </script>
    @else
        @include('partials.smm-coming-soon')
    @endif

    <div class="mt-6 rounded-3xl border border-brand-teal/30 bg-brand-teal-soft p-6 sm:flex sm:items-center sm:justify-between sm:p-7">
        <div>
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Need SMS verification?</p>
            <p class="mt-1 text-sm text-brand-text">Virtual numbers are available in the same wallet with product details and pricing shown before purchase.</p>
        </div>
        <a href="{{ route('services.index', ['service' => 'virtual_number']) }}" class="mt-4 inline-flex rounded-xl bg-brand-navy px-5 py-3 text-sm font-bold text-white hover:bg-brand-navy-light sm:mt-0">View verification services →</a>
    </div>
</section>

<section class="bg-white py-16">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="max-w-3xl">
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Why choose TrustVerifySMS</p>
            <h2 class="mt-2 text-3xl font-extrabold text-brand-navy sm:text-4xl">A cleaner way to order digital growth.</h2>
            <p class="mt-3 text-brand-muted">Built for customers who want clear pricing, reliable delivery and simple account management.</p>
        </div>
        <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-3xl border border-slate-200 bg-brand-bg p-6">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-teal-soft text-brand-navy">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7H14a3.5 3.5 0 0 1 0 7H6"/></svg>
                </span>
                <h3 class="mt-4 font-extrabold text-brand-navy">Competitive pricing</h3>
                <p class="mt-2 text-sm leading-6 text-brand-muted">Transparent prices are shown before checkout, so you know the cost before confirming.</p>
            </div>
            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-navy text-white">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3h18v18H3z"/><path d="M9 3v18"/><path d="m13 10 2 2 4-4"/></svg>
                </span>
                <h3 class="mt-4 font-extrabold text-brand-navy">Easy ordering</h3>
                <p class="mt-2 text-sm leading-6 text-brand-muted">Pick a platform, choose a service, enter your details and pay from one wallet.</p>
            </div>
            <div class="rounded-3xl border border-slate-200 bg-brand-bg p-6">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-teal-soft text-brand-navy">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h18"/><path d="M12 3v18"/><path d="m19 5-7 7-7-7"/></svg>
                </span>
                <h3 class="mt-4 font-extrabold text-brand-navy">Fast processing</h3>
                <p class="mt-2 text-sm leading-6 text-brand-muted">Supported orders are submitted automatically and status updates are tracked for you.</p>
            </div>
            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-gold/20 text-brand-navy">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                </span>
                <h3 class="mt-4 font-extrabold text-brand-navy">Secure payments</h3>
                <p class="mt-2 text-sm leading-6 text-brand-muted">Wallet balances are checked before every order and deposits are verified before credit.</p>
            </div>
            <div class="rounded-3xl border border-slate-200 bg-brand-bg p-6">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-teal-soft text-brand-navy">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m7 14 4-4 3 3 5-6"/></svg>
                </span>
                <h3 class="mt-4 font-extrabold text-brand-navy">Order tracking</h3>
                <p class="mt-2 text-sm leading-6 text-brand-muted">Follow status, order references, delivery details and history from your dashboard.</p>
            </div>
            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-navy text-white">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                </span>
                <h3 class="mt-4 font-extrabold text-brand-navy">Customer support</h3>
                <p class="mt-2 text-sm leading-6 text-brand-muted">Open tickets with your order ID and get help from the support team.</p>
            </div>
            <div class="rounded-3xl border border-slate-200 bg-brand-bg p-6">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-teal-soft text-brand-navy">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12V8H6a2 2 0 0 1-2-2V4h14v4"/><path d="M4 6v12a2 2 0 0 0 2 2h14v-4"/><path d="M18 12h4v4h-4"/></svg>
                </span>
                <h3 class="mt-4 font-extrabold text-brand-navy">Wallet management</h3>
                <p class="mt-2 text-sm leading-6 text-brand-muted">Top up once with MTN Mobile Money and use the same balance for every service.</p>
            </div>
        </div>
    </div>
</section>

@if($smmEnabled)
<section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Fresh from the catalogue</p>
            <h2 class="mt-2 text-3xl font-extrabold text-brand-navy">Latest social media services.</h2>
        </div>
        <a href="{{ route('services.index', ['service' => 'smm_service']) }}" class="text-sm font-bold text-brand-teal hover:text-brand-gold">Browse all social media services →</a>
    </div>

    <div class="mt-6 flex flex-wrap gap-3">
        @foreach($brandStats as $brand)
            <a href="{{ route('services.index', ['service' => 'smm_service', 'brand' => $brand['slug']]) }}" class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-brand-navy shadow-sm hover:border-brand-teal/60 hover:text-brand-teal">
                <img src="{{ \App\Support\ServiceCatalogue::logoUrl($brand['logo'] ?? $brand['slug']) }}" alt="{{ $brand['name'] }} logo" class="h-4 w-4" loading="lazy">
                {{ $brand['name'] }}
            </a>
        @endforeach
    </div>

    @if($featuredProducts->isEmpty())
        <div class="mt-8 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-brand-muted">No social media services are published yet.</div>
    @else
        <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach($featuredProducts as $product)
                <a href="{{ route('services.show', $product) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-1 hover:shadow-xl">
                    <div class="flex items-start justify-between gap-3">
                        <p class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-brand-teal">
                            @if($product->category?->slug)<img src="{{ \App\Support\ServiceCatalogue::logoUrl(data_get(\App\Support\ServiceCatalogue::brands(), $product->category->slug.'.logo', $product->category->slug)) }}" alt="{{ $product->category?->name }} logo" class="h-4 w-4" loading="lazy">@endif
                            <span>{{ $product->category?->name ?? 'Social media service' }}</span>
                        </p>
                        <span class="rounded-full bg-brand-teal-soft px-2 py-1 text-xs font-bold text-brand-navy">Live</span>
                    </div>
                    <h3 class="mt-3 line-clamp-2 text-lg font-extrabold text-brand-navy">{{ $product->name }}</h3>
                    <p class="mt-2 line-clamp-3 text-sm text-brand-muted">{{ $product->summary }}</p>
                    <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-4">
                        <span class="text-sm font-bold text-brand-navy">{{ number_format((float) $product->price, $product->priceDecimals()) }}{{ $product->priceSuffix() }}</span>
                        <span class="text-xs font-semibold text-brand-muted">Min {{ $product->min_order ?? 1 }}</span>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</section>
@endif

<section id="countries" class="bg-white py-16">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="max-w-3xl">
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Countries & coverage</p>
            <h2 class="mt-2 text-3xl font-extrabold text-brand-navy sm:text-4xl">Worldwide social media services, verified virtual numbers.</h2>
            <p class="mt-3 text-brand-muted">Social media services are available worldwide across supported brands. Virtual-number coverage is expanding across countries, with live stock and pricing confirmed at checkout.</p>
        </div>
        <div class="mt-8 grid gap-5 lg:grid-cols-3">
            <div class="rounded-3xl border border-slate-200 bg-brand-bg p-7">
                <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Social media services</p>
                @if($smmEnabled)
                <h3 class="mt-3 text-2xl font-extrabold text-brand-navy">Worldwide coverage</h3>
                <p class="mt-3 text-sm leading-6 text-brand-muted">Browse the catalogue for current products and pricing. Choose a platform, service group, option and quantity before checkout.</p>
                <a href="{{ route('services.index', ['service' => 'smm_service']) }}" class="mt-5 inline-flex text-sm font-bold text-brand-teal hover:text-brand-gold">Browse social media services →</a>
                @else
                <h3 class="mt-3 text-2xl font-extrabold text-brand-navy">Coming soon</h3>
                <p class="mt-3 text-sm leading-6 text-brand-muted">Growth services for Instagram, Facebook, TikTok, YouTube, Telegram, WhatsApp and X are being prepared.</p>
                <a href="{{ route('services.index', ['service' => 'smm_service']) }}" class="mt-5 inline-flex text-sm font-bold text-brand-teal hover:text-brand-gold">Learn more →</a>
                @endif
            </div>
            <div class="rounded-3xl border border-slate-200 bg-white p-7 shadow-sm">
                <p class="text-sm font-bold uppercase tracking-wider text-brand-gold">Virtual numbers</p>
                <h3 class="mt-3 text-2xl font-extrabold text-brand-navy">Global SMS verification</h3>
                <p class="mt-3 text-sm leading-6 text-brand-muted">Open the catalogue to see current verification products, prices and delivery details before purchase.</p>
                <a href="{{ route('services.index', ['service' => 'virtual_number']) }}" class="mt-5 inline-flex text-sm font-bold text-brand-teal hover:text-brand-gold">View verification services →</a>
            </div>
            <div class="rounded-3xl border border-dashed border-slate-300 bg-brand-bg p-7">
                <p class="text-sm font-bold uppercase tracking-wider text-brand-muted">More countries</p>
                <h3 class="mt-3 text-2xl font-extrabold text-brand-navy">Full list after login</h3>
                <p class="mt-3 text-sm leading-6 text-brand-muted">The first 20 countries are shown below. Sign in to view the full country list and live availability.</p>
                <a href="#virtual-countries" class="mt-5 inline-flex text-sm font-bold text-brand-teal hover:text-brand-gold">See countries below ↓</a>
            </div>
        </div>
        <div id="virtual-countries" class="mt-8 rounded-3xl border border-slate-200 bg-brand-bg p-7">
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">SMS verification countries</p>
            <p class="mt-2 max-w-2xl text-sm text-brand-muted">Live stock and pricing are confirmed at checkout. Sign in to view the full country list.</p>
            <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                @foreach($virtualCountries as $country)
                    <div class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3">
                        <img src="https://flagcdn.com/w40/{{ strtolower($country['code']) }}.png" alt="{{ $country['name'] }} flag" class="h-5 w-7 rounded object-cover ring-1 ring-slate-200" loading="lazy">
                        <span class="text-sm font-bold text-brand-navy">{{ $country['name'] }}</span>
                    </div>
                @endforeach
            </div>
            <div class="mt-6 flex justify-end">
                <a href="{{ route('login') }}" class="inline-flex items-center gap-2 text-sm font-extrabold text-brand-teal hover:text-brand-gold">Login to view all countries <span aria-hidden="true">→</span></a>
            </div>
        </div>
    </div>
</section>

<section id="reviews" class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div class="max-w-3xl">
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Customer reviews</p>
            <h2 class="mt-2 text-3xl font-extrabold text-brand-navy sm:text-4xl">What our customers say.</h2>
            <p class="mt-3 text-brand-muted">Reviews come from customers with a completed order and are checked by our team before they are published.</p>
        </div>
        @if($reviewSummary['count'] > 0)
            <div class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white px-5 py-3 shadow-sm">
                <span class="text-3xl font-extrabold text-brand-navy">{{ number_format($reviewSummary['average'], 1) }}</span>
                <span><span class="block text-amber-400" aria-hidden="true">★★★★★</span><span class="block text-xs font-semibold text-brand-muted">{{ number_format($reviewSummary['count']) }} {{ \Illuminate\Support\Str::plural('review', $reviewSummary['count']) }}</span></span>
            </div>
        @endif
    </div>

    @if($reviews->isEmpty())
        <div class="mt-8 rounded-3xl border border-dashed border-slate-300 bg-white p-8 text-center">
            <p class="font-extrabold text-brand-navy">No reviews published yet.</p>
            <p class="mx-auto mt-2 max-w-xl text-sm text-brand-muted">Bought something from us? Share your experience from your dashboard after your order is completed.</p>
            <a href="{{ auth()->check() ? route('dashboard.reviews.index') : route('login') }}" class="mt-4 inline-flex rounded-xl bg-brand-navy px-5 py-2.5 text-sm font-bold text-white hover:bg-brand-navy-light">Leave a review</a>
        </div>
    @else
        <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($reviews as $review)
                <figure class="flex flex-col rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="text-lg text-amber-400" aria-label="Rated {{ $review->rating }} out of 5">{{ str_repeat('★', $review->rating) }}<span class="text-slate-300">{{ str_repeat('★', 5 - $review->rating) }}</span></div>
                    <blockquote class="mt-3 flex-1 text-sm leading-6 text-brand-text">“{{ $review->body }}”</blockquote>
                    <figcaption class="mt-5 flex items-center justify-between gap-3 border-t border-slate-100 pt-4">
                        <span class="min-w-0"><span class="block truncate text-sm font-extrabold text-brand-navy">{{ $review->display_name }}</span><span class="block text-xs text-brand-muted">{{ $review->service_label }} · {{ $review->created_at->format('M j, Y') }}</span></span>
                        @if($review->is_sample)
                            <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">Sample review</span>
                        @else
                            <span class="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">Verified order</span>
                        @endif
                    </figcaption>
                </figure>
            @endforeach
        </div>
        @if($reviews->contains('is_sample', true))
            <p class="mt-4 text-xs text-brand-muted">Reviews marked “Sample review” are examples of how reviews appear. They are not from real customers and will be replaced by genuine customer reviews.</p>
        @endif
    @endif
</section>

<section id="how-it-works" class="bg-brand-navy py-16 text-white">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="max-w-3xl">
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">How it works</p>
            <h2 class="mt-2 text-3xl font-extrabold sm:text-4xl">Three simple steps.</h2>
            <p class="mt-3 text-slate-300">Create your account, choose the right service and pay securely from your wallet.</p>
        </div>
        <div class="mt-10 grid gap-5 md:grid-cols-3">
            <div class="rounded-3xl border border-white/10 bg-white/5 p-7 backdrop-blur">
                <p class="text-sm font-extrabold text-brand-gold">Step 1</p>
                <h3 class="mt-3 text-xl font-extrabold">Create an account</h3>
                <p class="mt-3 text-sm leading-6 text-slate-300">Register with your email, verify your account and open your TrustVerifySMS wallet.</p>
            </div>
            <div class="rounded-3xl border border-white/10 bg-white/5 p-7 backdrop-blur">
                <p class="text-sm font-extrabold text-brand-teal">Step 2</p>
                <h3 class="mt-3 text-xl font-extrabold">Select your service</h3>
                <p class="mt-3 text-sm leading-6 text-slate-300">Choose social media or SMS verification, pick the platform/product, then set quantity or details.</p>
            </div>
            <div class="rounded-3xl border border-white/10 bg-white/5 p-7 backdrop-blur">
                <p class="text-sm font-extrabold text-brand-gold">Step 3</p>
                <h3 class="mt-3 text-xl font-extrabold">Enter details and pay</h3>
                <p class="mt-3 text-sm leading-6 text-slate-300">Add funds with MTN Mobile Money, confirm your order and track delivery in your dashboard.</p>
            </div>
        </div>
    </div>
</section>

<section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
    <div class="max-w-3xl">
        <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Payment methods</p>
        <h2 class="mt-2 text-3xl font-extrabold text-brand-navy sm:text-4xl">Simple ways to pay.</h2>
        <p class="mt-3 text-brand-muted">MTN Mobile Money is available now. Other payment methods are coming soon.</p>
    </div>

    <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
        <a href="{{ route('dashboard.wallet.index') }}" class="group flex items-center gap-3 rounded-2xl bg-[#FFCB05] p-3 text-[#0B1F3A] shadow-sm transition hover:-translate-y-0.5 hover:shadow-lg">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white/[0.85] p-1"><img src="https://commons.wikimedia.org/wiki/Special:FilePath/MTN%20Logo.svg?width=200" alt="MTN logo" class="h-5 w-5" loading="lazy"></span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-extrabold">MTN Mobile Money</span>
                <span class="block truncate text-[11px] font-semibold text-[#0B1F3A]/75">Top up wallet →</span>
            </span>
            <span class="shrink-0 rounded-full bg-brand-navy px-2 py-0.5 text-[10px] font-bold text-white">Available</span>
        </a>

        <div class="flex items-center gap-3 rounded-2xl bg-[#FF7900] p-3 text-white shadow-sm">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white/15 p-1"><img src="https://cdn.simpleicons.org/orange/ffffff" alt="Orange logo" class="h-5 w-5" loading="lazy"></span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-extrabold">Orange Money</span>
                <span class="block truncate text-[11px] font-semibold text-white/75">Mobile money soon</span>
            </span>
            <span class="shrink-0 rounded-full bg-white/20 px-2 py-0.5 text-[10px] font-bold text-white">Coming soon</span>
        </div>

        <div class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center gap-1 rounded-xl bg-[#F4F6FB] p-1">
                <img src="https://cdn.simpleicons.org/visa/1A1F71" alt="Visa logo" class="h-4 w-4" loading="lazy">
                <img src="https://cdn.simpleicons.org/mastercard" alt="Mastercard logo" class="h-4 w-4" loading="lazy">
            </span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-extrabold text-brand-navy">Visa / Mastercard</span>
                <span class="block truncate text-[11px] font-semibold text-brand-muted">Card payments soon</span>
            </span>
            <span class="shrink-0 rounded-full bg-slate-200 px-2 py-0.5 text-[10px] font-bold text-brand-muted">Coming soon</span>
        </div>

        <div class="flex items-center gap-3 rounded-2xl bg-[#003087] p-3 text-white shadow-sm">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white/15 p-1"><img src="https://cdn.simpleicons.org/paypal/ffffff" alt="PayPal logo" class="h-5 w-5" loading="lazy"></span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-extrabold">PayPal</span>
                <span class="block truncate text-[11px] font-semibold text-white/75">PayPal deposits soon</span>
            </span>
            <span class="shrink-0 rounded-full bg-white/20 px-2 py-0.5 text-[10px] font-bold text-white">Coming soon</span>
        </div>

        <div class="flex items-center gap-3 rounded-2xl bg-brand-navy p-3 text-white shadow-sm">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white/10 text-white">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10h18M7 15h4m4 0h4M5 19h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2Z"/></svg>
            </span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-extrabold">Other methods</span>
                <span class="block truncate text-[11px] font-semibold text-white/75">Additional options planned</span>
            </span>
            <span class="shrink-0 rounded-full bg-white/15 px-2 py-0.5 text-[10px] font-bold text-white">Coming soon</span>
        </div>
    </div>

    <div class="mt-8 grid gap-4 sm:grid-cols-3">
        <div class="rounded-2xl bg-brand-bg p-5"><h3 class="font-extrabold text-brand-navy">Wallet first</h3><p class="mt-1 text-sm text-brand-muted">Balances are checked before every order.</p></div>
        <div class="rounded-2xl bg-brand-bg p-5"><h3 class="font-extrabold text-brand-navy">Verified deposits</h3><p class="mt-1 text-sm text-brand-muted">Funds are credited after payment verification.</p></div>
        <div class="rounded-2xl bg-brand-bg p-5"><h3 class="font-extrabold text-brand-navy">Order history</h3><p class="mt-1 text-sm text-brand-muted">Payments, orders and delivery stay in your account.</p></div>
    </div>
</section>

<section class="relative overflow-hidden bg-gradient-to-br from-brand-navy via-brand-navy-light to-brand-navy px-4 py-16 text-white sm:px-6 lg:px-8">
    <div class="mx-auto max-w-4xl text-center">
        <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Ready when you are</p>
        <h2 class="mt-3 text-3xl font-extrabold sm:text-5xl">Start growing with TrustVerifySMS today.</h2>
        <p class="mx-auto mt-4 max-w-2xl text-lg text-slate-300">Create an account, top up with MTN Mobile Money and place your first order in minutes.</p>
        <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
            <a href="{{ route('register') }}" class="inline-flex items-center justify-center rounded-xl bg-brand-teal px-7 py-4 text-sm font-extrabold text-brand-navy shadow-lg shadow-brand-teal/20 hover:bg-brand-gold">Register now</a>
            <a href="{{ route('services.index') }}" class="inline-flex items-center justify-center rounded-xl border border-white/20 bg-white/5 px-7 py-4 text-sm font-extrabold text-white backdrop-blur hover:bg-white/10">Get started</a>
        </div>
    </div>
</section>

<section id="faq" class="bg-white py-16">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-3xl border border-brand-teal/20 bg-brand-teal-soft p-8">
                <h2 class="text-2xl font-extrabold text-brand-navy">Clear rules beat fine print.</h2>
                <ul class="mt-5 space-y-3 text-sm text-brand-text">
                    <li class="flex gap-3"><span class="font-extrabold text-brand-teal">✓</span> Use services lawfully and follow each platform's rules.</li>
                    <li class="flex gap-3"><span class="font-extrabold text-brand-teal">✓</span> Review product price, minimum/maximum and terms before ordering.</li>
                    <li class="flex gap-3"><span class="font-extrabold text-brand-teal">✓</span> Keep your order ID ready for faster support.</li>
                    <li class="flex gap-3"><span class="font-extrabold text-brand-teal">✓</span> Never share passwords, API keys or payment details with support.</li>
                </ul>
            </div>
            <div class="rounded-3xl border border-slate-200 bg-brand-bg p-8">
                <h2 class="text-2xl font-extrabold text-brand-navy">Frequently asked questions</h2>
                <div class="mt-5 space-y-4">
                    <details class="rounded-2xl border border-slate-200 bg-white p-4"><summary class="cursor-pointer font-bold text-brand-navy">How do I order social media services?</summary><p class="mt-2 text-sm text-brand-muted">Choose a platform, pick a service group, select an option, set quantity/link/details and pay from your wallet. Track the order from your dashboard.</p></details>
                    <details class="rounded-2xl border border-slate-200 bg-white p-4"><summary class="cursor-pointer font-bold text-brand-navy">How are social media service prices shown?</summary><p class="mt-2 text-sm text-brand-muted">Each product page shows the price before checkout. Many services are priced per 1,000 and include minimum/maximum quantities.</p></details>
                    <details class="rounded-2xl border border-slate-200 bg-white p-4"><summary class="cursor-pointer font-bold text-brand-navy">What if a social media order is partial or delayed?</summary><p class="mt-2 text-sm text-brand-muted">Order status is visible in your dashboard. If delivery is partial or delayed, contact support with the order ID for review under the product terms.</p></details>
                    <details class="rounded-2xl border border-slate-200 bg-white p-4"><summary class="cursor-pointer font-bold text-brand-navy">How do verification services work?</summary><p class="mt-2 text-sm text-brand-muted">Choose a supported verification product, use the provided number on the platform, then check the order for the incoming code.</p></details>
                    <details class="rounded-2xl border border-slate-200 bg-white p-4"><summary class="cursor-pointer font-bold text-brand-navy">Which verification services are available?</summary><p class="mt-2 text-sm text-brand-muted">Verified US products are currently live for WhatsApp, Facebook, TikTok, Instagram and Snapchat SMS verification. Each product page shows price and availability.</p></details>
                    <details class="rounded-2xl border border-slate-200 bg-white p-4"><summary class="cursor-pointer font-bold text-brand-navy">What if I do not receive an SMS code?</summary><p class="mt-2 text-sm text-brand-muted">Check the order status and expiry first. If no code arrives, open a support ticket with the order ID so we can review the delivery result.</p></details>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
