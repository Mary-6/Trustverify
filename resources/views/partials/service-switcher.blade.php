@if(\App\Support\Features::smmEnabled())
    @php
        $serviceOptions = [
            'virtual_number' => [
                'label' => 'SMS Verification Numbers',
                'hint' => 'Get virtual phone numbers to receive SMS verification codes for supported applications.',
                'url' => route('services.index', ['service' => 'virtual_number']),
            ],
            'smm_service' => [
                'label' => 'Social Media Services',
                'hint' => 'Grow your social media presence with services such as followers, likes, views, subscribers, comments and shares.',
                'url' => route('services.index', ['service' => 'smm_service']),
            ],
        ];
        $activeOption = $serviceOptions[$current] ?? $serviceOptions['virtual_number'];
    @endphp
    <div class="mt-8 w-full rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:max-w-xl sm:p-5" data-service-picker>
        <label for="service-picker" class="block text-sm font-extrabold text-brand-navy">What do you need?</label>
        <select id="service-picker" aria-describedby="service-picker-hint" onchange="window.location.href = this.value" class="mt-2 w-full cursor-pointer rounded-xl border-slate-300 bg-white py-3 pl-4 pr-10 text-base font-bold text-brand-navy focus:border-brand-teal focus:ring-brand-teal">
            @foreach($serviceOptions as $slug => $option)
                <option value="{{ $option['url'] }}" @selected($current === $slug)>{{ $option['label'] }}</option>
            @endforeach
        </select>
        <p id="service-picker-hint" class="mt-2 text-sm leading-6 text-brand-muted">{{ $activeOption['hint'] }}</p>
    </div>
@endif
