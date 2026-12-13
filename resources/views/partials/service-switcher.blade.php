@if(\App\Support\Features::smmEnabled())
    @php
        $tabs = [
            'virtual_number' => ['label' => 'Verification numbers', 'hint' => 'Get a number and receive an SMS code'],
            'smm_service' => ['label' => 'SMM services', 'hint' => 'Followers, likes, views and more'],
        ];
    @endphp
    <nav aria-label="Choose a service" class="mt-8 grid grid-cols-2 gap-2 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-sm sm:max-w-xl">
        @foreach($tabs as $slug => $tab)
            <a href="{{ route('services.index', ['service' => $slug]) }}" @if($current === $slug) aria-current="page" @endif class="rounded-xl px-3 py-2.5 text-center transition {{ $current === $slug ? 'bg-brand-navy text-white shadow-sm' : 'text-brand-navy hover:bg-brand-bg' }}">
                <span class="block text-sm font-extrabold">{{ $tab['label'] }}</span>
                <span class="mt-0.5 hidden text-xs sm:block {{ $current === $slug ? 'text-white/70' : 'text-brand-muted' }}">{{ $tab['hint'] }}</span>
            </a>
        @endforeach
    </nav>
@endif
