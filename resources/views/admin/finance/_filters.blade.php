<form method="GET" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-5">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Customer email, name or reference" class="rounded-xl border-slate-300 px-3 py-2 text-sm lg:col-span-2">
    @isset($types)
        <select name="type" class="rounded-xl border-slate-300 px-3 py-2 text-sm">
            <option value="">All types</option>
            @foreach($types as $key => $label)<option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>@endforeach
        </select>
    @endisset
    <input type="date" name="from" value="{{ request('from') }}" class="rounded-xl border-slate-300 px-3 py-2 text-sm" aria-label="From date">
    <input type="date" name="to" value="{{ request('to') }}" class="rounded-xl border-slate-300 px-3 py-2 text-sm" aria-label="To date">
    <div class="flex gap-2 sm:col-span-2 lg:col-span-5 lg:justify-end">
        <a href="{{ url()->current() }}" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-brand-muted">Reset</a>
        <button class="rounded-xl bg-brand-navy px-5 py-2 text-sm font-bold text-white">Apply</button>
    </div>
</form>
