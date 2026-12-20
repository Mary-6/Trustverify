@php
    $userCards = [
        ['total', 'Registered users', '', 'text-brand-navy', 'All customer accounts'],
        ['active', 'Active users', 'active', 'text-emerald-700', 'Signed in, ordered or used wallet in 30 days'],
        ['inactive', 'Inactive users', 'inactive', 'text-slate-600', 'No activity in 30 days'],
        ['today', 'New today', 'today', 'text-brand-navy', 'Registered today'],
        ['week', 'New this week', 'week', 'text-brand-navy', 'Since Monday'],
        ['month', 'New this month', 'month', 'text-brand-navy', now()->format('F Y')],
    ];
@endphp
<section data-user-stats data-url="{{ route('admin.customers.stats') }}" class="space-y-3">
    <div class="flex flex-wrap items-end justify-between gap-2">
        <h2 class="text-lg font-extrabold text-brand-navy">Users overview</h2>
        <p class="text-xs font-semibold text-brand-muted">Updated <span data-user-stat="updated_at">{{ $userStats['updated_at'] }}</span> · refreshes every minute</p>
    </div>
    <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
        @foreach($userCards as [$key, $label, $filter, $tone, $hint])
            <a href="{{ route('admin.customers.index', array_filter(['filter' => $filter])) }}" class="block min-w-0 rounded-2xl border bg-white p-4 shadow-sm transition hover:border-brand-teal/60 {{ ($activeFilter ?? null) === $filter && isset($activeFilter) ? 'border-brand-teal ring-2 ring-brand-teal/30' : 'border-slate-200' }}">
                <p class="truncate text-xs font-bold uppercase tracking-wider text-brand-muted">{{ $label }}</p>
                <p class="mt-2 text-xl font-extrabold {{ $tone }} sm:text-2xl" data-user-stat="{{ $key }}">{{ number_format($userStats[$key]) }}</p>
                <p class="mt-1 truncate text-xs font-semibold text-brand-muted" title="{{ $hint }}">{{ $hint }}</p>
            </a>
        @endforeach
    </div>
</section>
<script>
    (() => {
        const box = document.querySelector('[data-user-stats]');
        if (!box) return;
        const refresh = async () => {
            try {
                const res = await fetch(box.dataset.url, { headers: { Accept: 'application/json' } });
                if (res.ok) {
                    const data = await res.json();
                    box.querySelectorAll('[data-user-stat]').forEach((el) => {
                        const value = data[el.dataset.userStat];
                        if (value !== undefined) el.textContent = typeof value === 'number' ? value.toLocaleString('en-US') : value;
                    });
                }
            } catch (e) {}
        };
        setInterval(refresh, 60000);
    })();
</script>
