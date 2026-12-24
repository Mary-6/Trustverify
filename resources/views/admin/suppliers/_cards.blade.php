@foreach($providers as $provider)
    <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h3 class="text-lg font-extrabold text-brand-navy dark:text-white">{{ $provider['label'] }}</h3>
                <p class="mt-1 text-xs font-bold uppercase tracking-wider text-brand-muted">{{ $provider['type'] }}</p>
            </div>
            @php
                $connectionLabels = ['connected' => 'Connected', 'balance_unavailable' => 'Balance unavailable', 'connection_failed' => 'Connection failed', 'not_configured' => 'Not configured', 'disabled' => 'Disabled', 'not_tested' => 'Not tested'];
                $connectionStyles = ['connected' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-200', 'balance_unavailable' => 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-200', 'connection_failed' => 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-200', 'not_configured' => 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-200', 'disabled' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-200', 'not_tested' => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'];
            @endphp
            <span class="shrink-0 rounded-full px-3 py-1 text-xs font-extrabold {{ $connectionStyles[$provider['connection_status']] ?? $connectionStyles['not_tested'] }}">
                {{ $connectionLabels[$provider['connection_status']] ?? 'Not tested' }}
            </span>
        </div>

        <div class="mt-4 rounded-2xl bg-slate-50 p-3 dark:bg-slate-900/60">
            <p class="text-xs font-bold uppercase tracking-wider text-brand-muted">Account balance</p>
            <p class="mt-2 text-xl font-extrabold text-brand-navy dark:text-white">
                @if($provider['balance'] !== null)
                    {{ number_format($provider['balance'], 2) }} {{ $provider['balance_currency'] }}
                @elseif($provider['active'])
                    Balance unavailable
                @else
                    —
                @endif
            </p>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-3 text-sm">
            <div class="rounded-2xl border border-slate-100 p-3 dark:border-slate-800">
                <p class="text-xs font-bold uppercase text-brand-muted">Services</p>
                <p class="mt-1 text-lg font-extrabold text-brand-navy dark:text-white">{{ number_format($provider['services']) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-100 p-3 dark:border-slate-800">
                <p class="text-xs font-bold uppercase text-brand-muted">Orders</p>
                <p class="mt-1 text-lg font-extrabold text-brand-navy dark:text-white">{{ number_format($provider['orders']) }}</p>
            </div>
        </div>

        <div class="mt-4 grid gap-2 text-xs sm:grid-cols-3 [&>*]:min-w-0">
            <div class="rounded-2xl border border-slate-100 p-3 dark:border-slate-800">
                <p class="text-xs font-bold uppercase text-brand-muted">Last successful</p>
                @if($provider['last_successful_request'])
                    <p class="mt-1 font-extrabold text-brand-navy dark:text-white">{{ $provider['last_successful_request']['action'] }} · HTTP {{ $provider['last_successful_request']['http_status'] ?? '—' }}</p>
                    <p class="mt-1 text-xs text-brand-muted">{{ $provider['last_successful_request']['ago'] }}</p>
                @else
                    <p class="mt-1 text-brand-muted">No successful request yet.</p>
                @endif
            </div>
            <div class="rounded-2xl border border-slate-100 p-3 dark:border-slate-800">
                <p class="text-xs font-bold uppercase text-brand-muted">Last sync</p>
                @if($provider['last_sync'])
                    <p class="mt-1 font-extrabold text-brand-navy dark:text-white">{{ $provider['last_sync']['ago'] }}</p>
                @else
                    <p class="mt-1 text-brand-muted">Never synced.</p>
                @endif
            </div>
            <div class="rounded-2xl border border-slate-100 p-3 dark:border-slate-800">
                <p class="text-xs font-bold uppercase text-brand-muted">Last error</p>
                @if($provider['last_error'])
                    <p class="mt-1 truncate font-extrabold text-red-600 dark:text-red-300" title="{{ $provider['last_error']['error_message'] ?? '' }}">{{ Str::limit($provider['last_error']['error_message'] ?? 'Request failed', 80) }}</p>
                    <p class="mt-1 text-xs text-brand-muted">{{ $provider['last_error']['ago'] }}</p>
                @else
                    <p class="mt-1 text-brand-muted">No errors logged.</p>
                @endif
            </div>
        </div>

        <div class="mt-4 flex flex-wrap gap-2">
            @if($provider['can_test'])
                <form method="POST" action="{{ route('admin.suppliers.test', $provider['key']) }}">
                    @csrf
                    <button class="rounded-xl bg-brand-navy px-3 py-2 text-xs font-extrabold text-white transition hover:bg-brand-teal dark:bg-slate-800 dark:hover:bg-slate-700">Test connection</button>
                </form>
            @endif
            @if($provider['can_sync'])
                <form method="POST" action="{{ route('admin.suppliers.sync', $provider['key']) }}">
                    @csrf
                    <button class="rounded-xl bg-brand-teal px-3 py-2 text-xs font-extrabold text-brand-navy transition hover:bg-brand-gold">Sync services</button>
                </form>
            @endif
            @if(\App\Support\SmmPanel::isPanel($provider['key']))
                <a href="{{ route('admin.suppliers.panel', $provider['key']) }}" class="rounded-xl bg-brand-navy px-3 py-2 text-xs font-extrabold text-white transition hover:bg-brand-teal">Open dashboard</a>
            @endif
            <a href="{{ route('admin.service-management.index', ['supplier' => $provider['key']]) }}" class="rounded-xl border border-slate-200 px-2.5 py-1.5 text-xs font-extrabold text-brand-navy transition hover:border-brand-teal hover:text-brand-teal dark:border-slate-700 dark:text-white">Manage services</a>
            <a href="{{ $provider['key'] === 'herosms' ? route('admin.suppliers.settings', 'herosms') : route('admin.settings.index') }}" class="rounded-xl border border-slate-200 px-2.5 py-1.5 text-xs font-extrabold text-brand-navy transition hover:border-brand-teal hover:text-brand-teal dark:border-slate-700 dark:text-white">Configure</a>
            <a href="{{ route('admin.supplier-logs.index') }}" class="rounded-xl border border-slate-200 px-2.5 py-1.5 text-xs font-extrabold text-brand-navy transition hover:border-brand-teal hover:text-brand-teal dark:border-slate-700 dark:text-white">Logs</a>
            <form method="POST" action="{{ route('admin.providers.toggle', $provider['key']) }}" onsubmit="return confirm('{{ $provider['enabled'] ? 'Deactivate' : 'Activate' }} {{ $provider['label'] }}?')">
                @csrf
                <button class="rounded-xl px-3 py-2 text-xs font-extrabold {{ $provider['enabled'] ? 'bg-amber-100 text-amber-800 hover:bg-amber-200 dark:bg-amber-500/15 dark:text-amber-200' : 'bg-emerald-600 text-white hover:bg-emerald-700' }}">
                    {{ $provider['enabled'] ? 'Deactivate' : 'Activate' }}
                </button>
            </form>
        </div>
    </div>
@endforeach
