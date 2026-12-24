@extends('layouts.admin')

@section('title', 'SMM Catalogue Selector | TrustVerifySMS Admin')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">{{ $panelLabel }}</p>
            <h1 class="mt-2 text-3xl font-extrabold text-brand-navy">SMM catalogue selector</h1>
            @if($whitelistOnly)
            <p class="mt-2 text-sm text-brand-muted">Whitelist mode is on: SMM sync imports and updates only the {{ count($approvedIds) }} approved services. New SMM services are never imported unless you approve or import them here. Rejecting deletes the product (kept archived only if orders reference it).</p>
            @else
            <p class="mt-2 text-sm text-brand-muted">Review supplier services, approve/reject what enters the curated sync, and import selected services. Curated sync keeps about {{ $perGroup }} service{{ $perGroup === 1 ? '' : 's' }} per platform category.</p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach($panels as $key => $label)
                <a href="{{ route('admin.service-management.smm-catalogue.index', ['panel' => $key]) }}" class="rounded-xl px-4 py-2 text-sm font-bold {{ $panel === $key ? 'bg-brand-teal text-white' : 'border border-slate-300 text-brand-navy hover:bg-slate-50' }}">{{ $label }}</a>
            @endforeach
            <a href="{{ route('admin.service-management.index') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold text-brand-navy hover:bg-slate-50">Service management</a>
            <a href="{{ route('admin.dashboard') }}" class="rounded-xl bg-brand-navy px-4 py-2 text-sm font-extrabold text-white hover:bg-brand-teal">Suppliers</a>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-bold uppercase text-brand-muted">Candidates</p><p class="mt-1 text-2xl font-extrabold text-brand-navy">{{ number_format($rows->total()) }}</p></div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-bold uppercase text-brand-muted">Approved</p><p class="mt-1 text-2xl font-extrabold text-brand-navy">{{ count($approvedIds) }}</p></div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-bold uppercase text-brand-muted">Rejected</p><p class="mt-1 text-2xl font-extrabold text-brand-navy">{{ count($rejectedIds) }}</p></div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-bold uppercase text-brand-muted">{{ $whitelistOnly ? 'Sync mode' : 'Per category' }}</p><p class="mt-1 text-2xl font-extrabold text-brand-navy">{{ $whitelistOnly ? 'Whitelist' : $perGroup }}</p></div>
    </div>

    <form method="GET" action="{{ route('admin.service-management.smm-catalogue.index') }}" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-5 md:grid-cols-6">
        <input type="hidden" name="panel" value="{{ $panel }}">
        <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search name, ID or category" class="rounded-xl border-slate-300 px-4 py-3 text-sm md:col-span-2">
        <select name="brand" class="rounded-xl border-slate-300 px-4 py-3 text-sm">
            <option value="">All platforms</option>
            @foreach($brands as $slug => $brand)<option value="{{ $slug }}" @selected(($filters['brand'] ?? '') === $slug)>{{ $brand['label'] }}</option>@endforeach
        </select>
        <select name="group" class="rounded-xl border-slate-300 px-4 py-3 text-sm">
            <option value="">All categories</option>
            @foreach($groupOptions as $group)<option value="{{ $group['key'] }}" @selected(($filters['group'] ?? '') === $group['key'])>{{ $group['label'] }}</option>@endforeach
        </select>
        <select name="decision" class="rounded-xl border-slate-300 px-4 py-3 text-sm">
            <option value="">All states</option>
            @foreach(['available' => 'Not imported', 'imported' => 'Imported', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label)<option value="{{ $value }}" @selected(($filters['decision'] ?? '') === $value)>{{ $label }}</option>@endforeach
        </select>
        <select name="sort" class="rounded-xl border-slate-300 px-4 py-3 text-sm">
            <option value="quality" @selected(($filters['sort'] ?? 'quality') === 'quality')>Best quality</option>
            <option value="price" @selected(($filters['sort'] ?? '') === 'price')>Lowest supplier price</option>
            <option value="name" @selected(($filters['sort'] ?? '') === 'name')>Name</option>
        </select>
        <button class="rounded-xl bg-brand-teal px-4 py-3 text-sm font-extrabold text-brand-navy hover:bg-brand-gold md:col-span-6">Apply filters</button>
    </form>

    <form method="POST" action="{{ route('admin.service-management.smm-catalogue.actions') }}" class="rounded-2xl border border-slate-200 bg-white p-5">
        @csrf
        <input type="hidden" name="panel" value="{{ $panel }}">
        <input type="hidden" name="action" id="smm-action" value="import">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="font-extrabold text-brand-navy">SMM services</h2>
                <p class="text-xs text-brand-muted">Import creates products using the global markup. Approve keeps services in future curated syncs. Reject removes them from curated sync and archives existing products.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="submit" data-smm-action="import" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-extrabold text-white hover:bg-emerald-700">Import selected</button>
                <button type="submit" data-smm-action="approve" class="rounded-xl bg-sky-600 px-4 py-2 text-xs font-extrabold text-white hover:bg-sky-700">Approve selected</button>
                <button type="submit" data-smm-action="reject" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-extrabold text-white hover:bg-rose-700">Reject selected</button>
            </div>
        </div>

        @error('service_ids')<p class="mt-3 text-sm font-semibold text-brand-error">{{ $message }}</p>@enderror

        <div class="mt-4 overflow-x-auto">
            <table class="min-w-full text-xs">
                <thead class="bg-slate-50 text-left text-[11px] font-extrabold uppercase tracking-wider text-brand-muted">
                    <tr>
                        <th class="px-2 py-3"><input type="checkbox" onclick="document.querySelectorAll('.smm-select').forEach(cb => cb.checked = this.checked)" class="rounded text-brand-teal"></th>
                        <th class="px-2 py-3">Service ID</th>
                        <th class="px-2 py-3">Platform</th>
                        <th class="px-2 py-3">Category</th>
                        <th class="px-2 py-3">Service</th>
                        <th class="px-2 py-3">Our cost XAF/1k</th>
                        <th class="px-2 py-3">Customer price XAF/1k</th>
                        <th class="px-2 py-3">Min/Max</th>
                        <th class="px-2 py-3">Speed</th>
                        <th class="px-2 py-3">Score</th>
                        <th class="px-2 py-3">State</th>
                        <th class="px-2 py-3">Product</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($rows as $row)
                        <tr class="hover:bg-slate-50">
                            <td class="px-2 py-3"><input type="checkbox" name="service_ids[]" value="{{ $row['service_id'] }}" class="smm-select rounded text-brand-teal"></td>
                            <td class="px-2 py-3 font-mono font-bold">{{ $row['service_id'] }}</td>
                            <td class="px-2 py-3 font-semibold">{{ $row['brand_label'] }}</td>
                            <td class="px-2 py-3 text-brand-muted">{{ $row['group_label'] }}</td>
                            <td class="max-w-sm px-2 py-3">
                                <p class="font-bold text-brand-navy">{{ $row['name'] }}</p>
                                <p class="text-[11px] text-brand-muted">{{ $row['supplier_name'] }}</p>
                            </td>
                            <td class="px-2 py-3 font-mono">{{ number_format((float) $row['cost_xaf'], 2) }}</td>
                            <td class="px-2 py-3 font-mono font-bold">{{ number_format((float) $row['price_xaf'], 2) }}</td>
                            <td class="px-2 py-3 text-brand-muted">{{ number_format($row['min']) }} / {{ $row['max'] ? number_format($row['max']) : '∞' }}</td>
                            <td class="px-2 py-3 text-brand-muted">{{ $row['delivery_minutes'] !== null ? $row['delivery_minutes'].'m' : '—' }}</td>
                            <td class="px-2 py-3 font-bold">{{ $row['score'] }}</td>
                            <td class="px-2 py-3">
                                @php $badge = ['available' => 'bg-slate-100 text-slate-700', 'imported' => 'bg-emerald-100 text-emerald-700', 'approved' => 'bg-sky-100 text-sky-700', 'rejected' => 'bg-rose-100 text-rose-700'][$row['decision']] ?? 'bg-slate-100 text-slate-700'; @endphp
                                <span class="rounded-full px-2 py-1 font-extrabold {{ $badge }}">{{ ucfirst($row['decision']) }}</span>
                            </td>
                            <td class="px-2 py-3">
                                @if($row['product_id'])
                                    <a href="{{ route('admin.products.edit', $row['product_id']) }}" class="font-bold text-brand-teal hover:underline">#{{ $row['product_id'] }}</a>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="13" class="px-3 py-12 text-center text-brand-muted">No SMM services found. Check the supplier connection and filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-5">{{ $rows->links() }}</div>
    </form>
</div>

<script>
    document.querySelectorAll('[data-smm-action]').forEach((button) => {
        button.addEventListener('click', function () {
            document.getElementById('smm-action').value = this.dataset.smmAction;
        });
    });
</script>
@endsection
