@php
    $soonBrands = collect(\App\Support\ServiceCatalogue::brands())->sortBy('sort_order');
@endphp
<div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
    <div class="grid gap-8 p-6 sm:p-10 lg:grid-cols-[1.1fr_0.9fr] lg:items-center">
        <div>
            <span class="inline-flex items-center gap-2 rounded-full bg-brand-gold/15 px-3 py-1 text-xs font-extrabold uppercase tracking-wider text-brand-navy">
                <span class="h-2 w-2 rounded-full bg-brand-gold"></span> Coming soon
            </span>
            <h2 class="mt-4 text-3xl font-extrabold text-brand-navy sm:text-4xl">Social Media Services are coming soon.</h2>
            <p class="mt-3 max-w-xl text-brand-muted">Followers, likes, views, subscribers and engagement for the platforms you use most. We are finishing quality checks before opening orders. SMS verification numbers are available now.</p>
            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('verification.index') }}" class="inline-flex items-center justify-center rounded-xl bg-brand-navy px-6 py-3 text-sm font-extrabold text-white hover:bg-brand-navy-light">Get a verification number</a>
                @guest
                    <a href="{{ route('register') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-300 px-6 py-3 text-sm font-extrabold text-brand-navy hover:border-brand-navy">Create a free account</a>
                @endguest
            </div>
        </div>
        <div class="grid grid-cols-4 gap-3 sm:gap-4">
            @foreach($soonBrands as $slug => $brand)
                @php $iconColor = ltrim($brand['color'] ?? '0B1F3A', '#'); @endphp
                <div class="flex flex-col items-center gap-2 rounded-2xl border border-slate-100 bg-slate-50 p-3 text-center sm:p-4">
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-white shadow-sm sm:h-12 sm:w-12">
                        <img src="{{ \App\Support\ServiceCatalogue::logoUrl($brand['logo'] ?? $slug, $iconColor === '000000' ? '0B1F3A' : $iconColor) }}" alt="{{ $brand['label'] }} logo" class="h-6 w-6" loading="lazy">
                    </span>
                    <span class="w-full truncate text-[11px] font-bold text-brand-navy sm:text-xs">{{ \Illuminate\Support\Str::before($brand['label'], ' (') }}</span>
                </div>
            @endforeach
        </div>
    </div>
</div>
