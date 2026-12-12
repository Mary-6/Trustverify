@extends('layouts.admin')

@section('title', 'Products')

@section('content')
@php
    $statusBadge = function ($product) {
        $meta = $product->meta ?? [];
        if ($meta['unavailable'] ?? false) return ['Unavailable', 'bg-amber-100 text-amber-800'];
        if ($product->status === 'archived') return ['Archived', 'bg-slate-200 text-slate-700'];
        if ($product->is_active && $product->status === 'active') return ['Active', 'bg-emerald-100 text-emerald-800'];
        if ($meta['admin_disabled'] ?? false) return ['Disabled', 'bg-red-100 text-red-700'];
        return [ucfirst($product->status), 'bg-slate-100 text-slate-700'];
    };
    $countryOf = function ($product) {
        $meta = $product->meta ?? [];
        if (! empty($meta['country_name'])) return $meta['country_name'];
        if (($meta['country'] ?? null) === 'US') return 'United States';
        return $product->type === 'smm_service' ? 'Global' : ($meta['country'] ?? '—');
    };
    $groupKey = fn ($product) => $group === 'app'
        ? ($apps[$product->meta['app'] ?? ''] ?? ($product->type === 'smm_service' ? 'SMM services' : 'Other'))
        : $countryOf($product);
    $lastGroup = null;
@endphp

<div class="space-y-6">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold text-brand-navy sm:text-3xl">Products</h1>
            <p class="mt-1 text-sm text-brand-muted">Every service and country combination with its own supplier cost, selling price and status.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach(['herosms' => 'Sync HeroSMS', 'textverified' => 'Sync TextVerified'] as $provider => $label)
                <form method="POST" action="{{ route('admin.suppliers.sync', $provider) }}" onsubmit="return confirm('{{ $label }} now? Prices are recalculated from supplier cost + markup, except locked prices.')">
                    @csrf
                    <button class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-brand-navy shadow-sm hover:border-brand-teal">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4v6h6M20 20v-6h-6M5.6 15a7 7 0 0012.3 2.2M18.4 9A7 7 0 006.1 6.8"/></svg>
                        {{ $label }}
                    </button>
                </form>
            @endforeach
            <a href="{{ route('admin.products.create') }}" class="rounded-xl bg-brand-navy px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-navy-light">Add product</a>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        @foreach([
            ['Total products', number_format($summary['total'])],
            ['Active', number_format($summary['active'])],
            ['Unavailable', number_format($summary['unavailable'])],
            ['Custom prices', number_format($summary['locked'])],
            ['Last supplier update', $summary['last_sync'] ? \Illuminate\Support\Carbon::parse($summary['last_sync'])->diffForHumans() : 'Never'],
        ] as [$label, $value])
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wider text-brand-muted">{{ $label }}</p>
                <p class="mt-1 text-xl font-extrabold text-brand-navy">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <form method="GET" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-7">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search service or country" class="rounded-xl border-slate-300 px-3 py-2 text-sm lg:col-span-2">
        <select name="app" class="rounded-xl border-slate-300 px-3 py-2 text-sm">
            <option value="">All applications</option>
            @foreach($apps as $slug => $label)<option value="{{ $slug }}" @selected(request('app') === $slug)>{{ $label }}</option>@endforeach
        </select>
        <input type="text" name="country" value="{{ request('country') }}" placeholder="Country (e.g. Cameroon)" class="rounded-xl border-slate-300 px-3 py-2 text-sm">
        <select name="supplier" class="rounded-xl border-slate-300 px-3 py-2 text-sm">
            <option value="">All suppliers</option>
            @foreach($suppliers as $key => $label)<option value="{{ $key }}" @selected(request('supplier') === $key)>{{ $label }}</option>@endforeach
        </select>
        <select name="status" class="rounded-xl border-slate-300 px-3 py-2 text-sm">
            <option value="">Any status</option>
            @foreach(['active' => 'Active', 'inactive' => 'Inactive / disabled', 'unavailable' => 'Unavailable', 'draft' => 'Draft', 'archived' => 'Archived'] as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach
        </select>
        <select name="group" class="rounded-xl border-slate-300 px-3 py-2 text-sm">
            <option value="none" @selected($group === 'none')>No grouping</option>
            <option value="app" @selected($group === 'app')>Group by application</option>
            <option value="country" @selected($group === 'country')>Group by country</option>
        </select>
        <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2 lg:col-span-7">
            <label class="inline-flex items-center gap-2 text-sm font-semibold text-brand-muted">
                <input type="hidden" name="hide_unavailable" value="0">
                <input type="checkbox" name="hide_unavailable" value="1" @checked($hideUnavailable) class="rounded border-slate-300 text-brand-navy">
                Hide unavailable and archived
            </label>
            <div class="flex gap-2">
                <a href="{{ route('admin.products.index') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-brand-muted">Reset</a>
                <button class="rounded-xl bg-brand-navy px-5 py-2 text-sm font-bold text-white">Apply</button>
            </div>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.products.bulk') }}" id="bulk-form" class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center">
        @csrf
        <p class="text-sm font-bold text-brand-navy"><span id="bulk-count">0</span> selected</p>
        <select name="action" id="bulk-action" class="rounded-xl border-slate-300 px-3 py-2 text-sm">
            <option value="markup">Set profit margin %</option>
            <option value="reset">Reset to saved markup (unlock price)</option>
            <option value="activate">Activate</option>
            <option value="deactivate">Deactivate</option>
        </select>
        <input type="number" name="markup" id="bulk-markup" step="0.01" min="0" max="10000" placeholder="Margin %, e.g. 100" class="rounded-xl border-slate-300 px-3 py-2 text-sm sm:w-40">
        <button class="rounded-xl bg-brand-teal px-4 py-2 text-sm font-extrabold text-brand-navy disabled:opacity-50" id="bulk-submit" disabled>Apply to selected</button>
    </form>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-[980px] w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs font-extrabold uppercase tracking-wider text-brand-muted">
                    <tr>
                        <th class="w-10 px-4 py-3"><input type="checkbox" id="select-all" class="rounded border-slate-300" aria-label="Select all"></th>
                        <th class="px-4 py-3">Product</th>
                        <th class="px-4 py-3">Country</th>
                        <th class="px-4 py-3 text-right">Supplier cost</th>
                        <th class="px-4 py-3">Selling price</th>
                        <th class="px-4 py-3 text-right">Profit</th>
                        <th class="px-4 py-3">Supplier</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($products as $product)
                        @php
                            $meta = $product->meta ?? [];
                            $cost = $product->supplier_cost !== null ? (float) $product->supplier_cost : null;
                            $profit = $cost !== null ? (float) $product->price - $cost : null;
                            $margin = $cost ? ($profit / $cost) * 100 : null;
                            [$badge, $badgeClass] = $statusBadge($product);
                            $currentGroup = $group !== 'none' ? $groupKey($product) : null;
                            $updated = $meta['synced_at'] ?? null;
                        @endphp
                        @if($group !== 'none' && $currentGroup !== $lastGroup)
                            <tr class="bg-brand-teal-soft/60"><td colspan="9" class="px-4 py-2 text-xs font-extrabold uppercase tracking-wider text-brand-navy">{{ $currentGroup }}</td></tr>
                            @php $lastGroup = $currentGroup; @endphp
                        @endif
                        <tr class="align-middle hover:bg-slate-50/70">
                            <td class="px-4 py-3"><input type="checkbox" value="{{ $product->id }}" class="product-check rounded border-slate-300" aria-label="Select {{ $product->name }}"></td>
                            <td class="min-w-[220px] px-4 py-3">
                                <p class="font-bold text-brand-navy">{{ Str::limit($product->name, 60) }}</p>
                                <p class="mt-0.5 text-xs text-brand-muted">{{ $product->type === 'virtual_number' ? 'Verification' : 'SMM' }} · ID {{ $product->supplier_product_id ?: '—' }} · updated {{ $updated ? \Illuminate\Support\Carbon::parse($updated)->diffForHumans() : $product->updated_at?->diffForHumans() }}</p>
                            </td>
                            <td class="px-4 py-3 font-semibold text-brand-text">{{ $countryOf($product) }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-brand-muted">{{ $cost !== null ? number_format($cost, 2) : '—' }}</td>
                            <td class="px-4 py-3">
                                <form method="POST" action="{{ route('admin.products.price', $product) }}" class="flex items-center gap-1.5">
                                    @csrf @method('PATCH')
                                    <input type="number" name="price" step="0.01" min="0" value="{{ number_format((float) $product->price, 2, '.', '') }}" class="w-28 rounded-lg border-slate-300 px-2 py-1.5 text-sm font-bold text-brand-navy" aria-label="Selling price for {{ $product->name }}">
                                    <span class="text-xs font-bold text-brand-muted">{{ $product->currency }}</span>
                                    <button class="rounded-lg bg-brand-navy px-2 py-1.5 text-xs font-bold text-white" title="Save price">Save</button>
                                </form>
                                @if($meta['price_locked'] ?? false)
                                    <form method="POST" action="{{ route('admin.products.price', $product) }}" class="mt-1">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="reset" value="1">
                                        <button class="text-xs font-bold text-brand-teal hover:underline">Custom price · reset to markup</button>
                                    </form>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if($profit !== null)
                                    <p class="font-extrabold {{ $profit >= 0 ? 'text-emerald-700' : 'text-red-600' }}">{{ number_format($profit, 2) }}</p>
                                    <p class="text-xs text-brand-muted">{{ number_format($margin, 1) }}%</p>
                                @else
                                    <span class="text-brand-muted">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-semibold text-brand-text">{{ $suppliers[$product->supplier_adapter] ?? ($product->supplier_adapter ?: 'Manual') }}</td>
                            <td class="px-4 py-3"><span class="inline-flex rounded-full px-2.5 py-1 text-xs font-extrabold {{ $badgeClass }}">{{ $badge }}</span></td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-3">
                                    @unless($meta['unavailable'] ?? false)
                                        <form method="POST" action="{{ route('admin.products.toggle', $product) }}">
                                            @csrf
                                            <button class="text-xs font-extrabold {{ $product->is_active && $product->status === 'active' ? 'text-red-600' : 'text-emerald-700' }}">{{ $product->is_active && $product->status === 'active' ? 'Deactivate' : 'Activate' }}</button>
                                        </form>
                                    @endunless
                                    <a href="{{ route('admin.products.edit', $product) }}" class="text-xs font-extrabold text-brand-navy">Edit</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-4 py-12 text-center text-brand-muted">No products match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="overflow-x-auto">{{ $products->links() }}</div>
</div>

<script>
(function () {
    const form = document.getElementById('bulk-form');
    const checks = () => Array.from(document.querySelectorAll('.product-check'));
    const count = document.getElementById('bulk-count');
    const submit = document.getElementById('bulk-submit');
    const action = document.getElementById('bulk-action');
    const markup = document.getElementById('bulk-markup');

    function refresh() {
        const selected = checks().filter((el) => el.checked).length;
        count.textContent = selected;
        submit.disabled = selected === 0;
        markup.classList.toggle('hidden', action.value !== 'markup');
    }

    document.getElementById('select-all').addEventListener('change', function () {
        checks().forEach((el) => { el.checked = this.checked; });
        refresh();
    });
    checks().forEach((el) => el.addEventListener('change', refresh));
    action.addEventListener('change', refresh);

    form.addEventListener('submit', function (event) {
        form.querySelectorAll('input[name="ids[]"]').forEach((el) => el.remove());
        const ids = checks().filter((el) => el.checked).map((el) => el.value);
        if (!ids.length || (action.value === 'markup' && markup.value === '')) {
            event.preventDefault();
            return;
        }
        if (!confirm('Apply "' + action.options[action.selectedIndex].text + '" to ' + ids.length + ' product(s)?')) {
            event.preventDefault();
            return;
        }
        ids.forEach((id) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ids[]';
            input.value = id;
            form.appendChild(input);
        });
    });
    refresh();
})();
</script>
@endsection
