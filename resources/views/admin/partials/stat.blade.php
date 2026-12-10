<a href="{{ $href ?? '#' }}" class="block rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-brand-teal/60 hover:shadow-md sm:p-5">
    <p class="text-xs font-bold uppercase tracking-wider text-brand-muted">{{ $label }}</p>
    <p class="mt-2 truncate text-xl font-extrabold tracking-tight {{ $tone ?? 'text-brand-navy' }} sm:text-2xl">{{ $value }}</p>
    @isset($hint)<p class="mt-1 truncate text-xs font-semibold text-brand-muted">{{ $hint }}</p>@endisset
</a>
