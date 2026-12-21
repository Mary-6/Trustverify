@extends('layouts.account')

@section('title', 'Order '.$order->order_number.' | TrustVerifySMS')

@section('content')
@php
    $delivery = $order->delivery_data ?? [];
    $progress = $progress ?? null;
    $canRequestRefill = $canRequestRefill ?? false;
    $canRequestCancel = $canRequestCancel ?? false;
    $tracker = $tracker ?? null;
    $statusLabels = \App\Support\OrderStatus::LABELS;
@endphp

<div class="space-y-6">
    <a href="{{ route('dashboard.orders.index') }}" class="inline-flex items-center gap-2 text-sm font-bold text-brand-teal hover:text-brand-gold">
        <span aria-hidden="true">←</span> My Orders
    </a>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Order details</p>
            <h1 class="mt-2 text-3xl font-extrabold text-brand-navy">{{ $order->order_number }}</h1>
            <p class="mt-1 text-brand-muted">Placed {{ $order->created_at->diffForHumans() }}</p>
        </div>
        <span class="rounded-full bg-brand-teal-soft px-4 py-2 text-sm font-extrabold text-brand-navy">{{ $statusLabels[$order->status] ?? str_replace('_', ' ', $order->status) }}</span>
    </div>

    <div class="grid gap-6 lg:grid-cols-[1fr_360px]">
        <div class="space-y-6">
            @if($tracker)
                <div class="rounded-2xl border border-slate-200 bg-white p-6" data-order-tracker>
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-extrabold text-brand-navy">Order tracking</h2>
                        @unless($order->isTerminal())
                            <span class="text-xs font-bold text-brand-muted">Updates automatically</span>
                        @endunless
                    </div>
                    <ol class="mt-5">
                        @foreach($tracker as $step)
                            @php
                                $circle = match ($step['state']) {
                                    'done' => 'bg-brand-success text-white',
                                    'failed' => 'bg-brand-error text-white',
                                    'current' => 'bg-brand-teal text-white ring-4 ring-brand-teal/20',
                                    default => 'bg-slate-100 text-slate-400',
                                };
                            @endphp
                            <li class="relative flex gap-4 pb-6 last:pb-0" data-step="{{ $step['key'] }}" data-state="{{ $step['state'] }}">
                                @unless($loop->last)
                                    <span class="absolute left-4 top-9 -ml-px h-[calc(100%-2.25rem)] w-0.5 {{ $step['state'] === 'done' ? 'bg-brand-success' : 'bg-slate-200' }}" aria-hidden="true"></span>
                                @endunless
                                <span class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-extrabold {{ $circle }}">
                                    @if($step['state'] === 'done')
                                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-8 8a1 1 0 01-1.4 0l-4-4a1 1 0 111.4-1.4L8 12.6l7.3-7.3a1 1 0 011.4 0z" clip-rule="evenodd"/></svg>
                                    @elseif($step['state'] === 'failed')
                                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M4.3 4.3a1 1 0 011.4 0L10 8.6l4.3-4.3a1 1 0 111.4 1.4L11.4 10l4.3 4.3a1 1 0 01-1.4 1.4L10 11.4l-4.3 4.3a1 1 0 01-1.4-1.4L8.6 10 4.3 5.7a1 1 0 010-1.4z" clip-rule="evenodd"/></svg>
                                    @elseif($step['state'] === 'current')
                                        <span class="h-2.5 w-2.5 animate-pulse rounded-full bg-white"></span>
                                    @else
                                        {{ $loop->iteration }}
                                    @endif
                                </span>
                                <div class="min-w-0 pt-1">
                                    <p class="text-sm font-extrabold {{ $step['state'] === 'upcoming' ? 'text-slate-400' : ($step['state'] === 'failed' ? 'text-brand-error' : 'text-brand-navy') }}">{{ $step['label'] }}</p>
                                    <p class="mt-0.5 text-sm {{ $step['state'] === 'upcoming' ? 'text-slate-400' : 'text-brand-muted' }}">{{ $step['detail'] }}</p>
                                    @if($step['at'] && $step['state'] !== 'upcoming')
                                        <p class="mt-0.5 text-xs text-brand-muted">{{ $step['at']->format('M j, H:i') }}</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
                @unless($order->isTerminal())
                    <script>
                        (() => {
                            const url = @json(route('dashboard.orders.status', $order));
                            const known = @json([$order->status, $order->supplier_status, $progress['delivered'] ?? null]);
                            const poll = async () => {
                                try {
                                    const res = await fetch(url, { headers: { Accept: 'application/json' } });
                                    if (res.ok) {
                                        const data = await res.json();
                                        if (data.status !== known[0] || data.supplier_status !== known[1] || (data.progress?.delivered ?? null) !== known[2]) {
                                            window.location.reload();
                                            return;
                                        }
                                    }
                                } catch (e) {}
                                setTimeout(poll, 60000);
                            };
                            setTimeout(poll, 60000);
                        })();
                    </script>
                @endunless
            @endif

            <div class="rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="font-extrabold text-brand-navy">Summary</h2>
                <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div><dt class="text-xs font-bold uppercase text-brand-muted">Product</dt><dd class="mt-1 font-semibold">{{ $order->product_name }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-brand-muted">Type</dt><dd class="mt-1 font-semibold">{{ $order->type === 'smm_service' ? 'Social media service' : ($order->type === 'virtual_number' ? 'SMS verification number' : str_replace('_', ' ', $order->type)) }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-brand-muted">Quantity</dt><dd class="mt-1 font-semibold">{{ number_format((float) $order->quantity) }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-brand-muted">Total</dt><dd class="mt-1 font-semibold">{{ number_format((float) $order->total_price, 0) }} {{ $order->currency }}</dd></div>
                </dl>
            </div>

            @php($refundAmount = $delivery['refund_amount'] ?? $delivery['partial_refund'] ?? null)
            @if($order->type === 'smm_service' && $refundAmount !== null)
                @php($qty = (int) $order->quantity)
                @php($left = is_numeric($delivery['remains'] ?? null) ? min($qty, max(0, (int) $delivery['remains'])) : $qty)
                @php($done = $qty - $left)
                <div class="rounded-2xl border border-purple-200 bg-purple-50 p-6 dark:border-purple-400/30 dark:bg-purple-500/10" data-refund-summary>
                    <h2 class="font-extrabold text-brand-navy">{{ $done > 0 ? 'Partially delivered' : 'Refunded' }}</h2>
                    @if($done > 0)
                        <p class="mt-2 text-sm leading-6 text-brand-text">Your order was partially delivered. {{ number_format($done) }} of {{ number_format($qty) }} units were delivered successfully. The remaining {{ number_format($left) }} units have been refunded to your wallet.</p>
                    @else
                        <p class="mt-2 text-sm leading-6 text-brand-text">This order could not be delivered, so the full amount was refunded to your wallet.</p>
                    @endif
                    <dl class="mt-4 grid gap-4 sm:grid-cols-3">
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Delivered</dt><dd class="mt-1 text-lg font-extrabold text-brand-navy">{{ number_format($done) }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Not delivered</dt><dd class="mt-1 text-lg font-extrabold text-brand-navy">{{ number_format($left) }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Refunded to wallet</dt><dd class="mt-1 text-lg font-extrabold text-purple-700 dark:text-purple-300">{{ number_format((float) $refundAmount, 2) }} {{ $order->currency }}</dd></div>
                    </dl>
                </div>
            @endif

            @if($order->type === 'smm_service' && $progress)
                <div class="rounded-2xl border border-brand-teal/30 bg-brand-teal-soft p-6">
                    <h2 class="font-extrabold text-brand-navy">Delivery progress</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-3">
                        <div><p class="text-xs font-bold uppercase text-brand-muted">Start count</p><p class="mt-1 text-lg font-extrabold text-brand-navy">{{ isset($progress['start_count']) ? number_format((float) $progress['start_count']) : '—' }}</p></div>
                        <div><p class="text-xs font-bold uppercase text-brand-muted">Remaining</p><p class="mt-1 text-lg font-extrabold text-brand-navy">{{ isset($progress['remains']) ? number_format((float) $progress['remains']) : '—' }}</p></div>
                        <div><p class="text-xs font-bold uppercase text-brand-muted">Delivered</p><p class="mt-1 text-lg font-extrabold text-brand-navy">{{ isset($progress['delivered']) ? number_format((float) $progress['delivered']) : '—' }}</p></div>
                    </div>
                    @if(isset($progress['percent']))
                        <div class="mt-5">
                            <div class="flex items-center justify-between text-xs font-bold text-brand-muted">
                                <span>Progress</span>
                                <span>{{ rtrim(rtrim(number_format((float) $progress['percent'], 1), '0'), '.') }}%</span>
                            </div>
                            <div class="mt-2 h-3 overflow-hidden rounded-full bg-white">
                                <div class="h-full rounded-full bg-brand-teal" style="width: {{ min(100, (float) $progress['percent']) }}%"></div>
                            </div>
                        </div>
                    @endif
                </div>
            @elseif($order->type === 'virtual_number' && ! empty($delivery['sms_code']))
                <div class="rounded-2xl border border-brand-teal/30 bg-brand-teal-soft p-6">
                    <h2 class="font-extrabold text-brand-navy">Verification code</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div><p class="text-xs font-bold uppercase text-brand-muted">Number</p><p class="mt-1 text-lg font-extrabold text-brand-navy">{{ $delivery['number'] ?? '—' }}</p></div>
                        <div><p class="text-xs font-bold uppercase text-brand-muted">Code</p><p class="mt-1 text-lg font-extrabold text-brand-teal">{{ $delivery['sms_code'] }}</p></div>
                    </div>
                    @if(! empty($delivery['sms_content']))
                        <p class="mt-4 rounded-xl bg-white p-4 text-sm text-brand-muted">{{ $delivery['sms_content'] }}</p>
                    @endif
                </div>
            @endif

            @if(($delivery['refill_id'] ?? null) || ($delivery['refill_status'] ?? null))
                <div class="rounded-2xl border border-brand-gold/30 bg-brand-gold/10 p-5 text-sm">
                    <p class="font-extrabold text-brand-navy">Refill</p>
                    <p class="mt-1 text-brand-muted">{{ $delivery['refill_status'] ?? 'requested' }}</p>
                </div>
            @endif
            @if(($delivery['cancel_status'] ?? null) || ($delivery['cancel_result'] ?? null))
                <div class="rounded-2xl border border-brand-error/30 bg-brand-error/10 p-5 text-sm">
                    <p class="font-extrabold text-brand-navy">Cancellation</p>
                    <p class="mt-1 text-brand-muted">{{ $delivery['cancel_status'] ?? 'requested' }}</p>
                </div>
            @endif

            <div class="rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="font-extrabold text-brand-navy">Status history</h2>
                <ol class="mt-4 space-y-4">
                    @forelse($order->histories as $history)
                        <li class="flex gap-3">
                            <span class="mt-1 h-2.5 w-2.5 rounded-full bg-brand-teal"></span>
                            <div>
                                <p class="text-sm font-bold text-brand-navy">{{ str_replace('_', ' ', $history->status) }}</p>
                                <p class="text-xs text-brand-muted">{{ $history->created_at->diffForHumans() }}</p>
                            </div>
                        </li>
                    @empty
                        <li class="text-sm text-brand-muted">No history recorded.</li>
                    @endforelse
                </ol>
            </div>
        </div>

        <aside class="space-y-6">
            @if($canRequestCancel || $canRequestRefill || $order->product)
                <div class="rounded-2xl border border-slate-200 bg-white p-6">
                    <h2 class="font-extrabold text-brand-navy">Order actions</h2>
                    <div class="mt-4 space-y-3">
                        @if($canRequestCancel)
                            <form method="POST" action="{{ route('dashboard.orders.cancel', $order) }}" onsubmit="return confirm('Request cancellation for {{ $order->order_number }}?');">
                                @csrf
                                <button class="w-full rounded-xl bg-brand-navy px-4 py-3 text-sm font-extrabold text-white hover:bg-brand-navy-light">Request cancellation</button>
                            </form>
                        @endif
                        @if($canRequestRefill)
                            <form method="POST" action="{{ route('dashboard.orders.refill', $order) }}" onsubmit="return confirm('Request a refill for {{ $order->order_number }}?');">
                                @csrf
                                <button class="w-full rounded-xl bg-brand-teal px-4 py-3 text-sm font-extrabold text-brand-navy hover:bg-brand-gold">Request refill</button>
                            </form>
                        @endif
                        @if($order->product)
                            <a href="{{ route('services.show', $order->product) }}" class="block rounded-xl border border-brand-teal/40 px-4 py-3 text-center text-sm font-extrabold text-brand-teal hover:bg-brand-teal-soft">Order again</a>
                        @endif
                    </div>
                </div>
            @endif

            <div class="rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="font-extrabold text-brand-navy">Need help?</h2>
                <p class="mt-2 text-sm text-brand-muted">If this order is delayed or failed, open a ticket and include {{ $order->order_number }}.</p>
                <a href="{{ route('dashboard.tickets.index') }}" class="mt-4 inline-flex rounded-xl bg-brand-navy px-4 py-2 text-sm font-bold text-white">Support</a>
            </div>
        </aside>
    </div>
</div>
@endsection
