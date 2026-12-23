@php
    $delivery = $order->delivery_data ?? [];
    $progress = $progress ?? [];
    $link = $order->payload['link'] ?? null;
    $updatedAt = $order->last_synced_at ?? $order->updated_at;
    $fmt = fn ($v) => isset($v) ? number_format((float) $v) : null;
    $percent = $progress['percent'] ?? ($order->status === \App\Models\Order::STATUS_COMPLETED ? 100 : null);
@endphp
<div class="rounded-2xl border border-slate-200 bg-white p-6" data-live-details>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="font-extrabold text-brand-navy">Live order tracking</h2>
        <span class="rounded-full bg-brand-teal-soft px-3 py-1 text-xs font-extrabold text-brand-navy" data-live-status-label>{{ \App\Support\OrderStatus::label($order->status) }}</span>
    </div>
    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
        <div><dt class="text-xs font-bold uppercase text-brand-muted">Order ID</dt><dd class="mt-1 font-extrabold text-brand-navy">{{ $order->order_number }}</dd></div>
        <div class="sm:col-span-2"><dt class="text-xs font-bold uppercase text-brand-muted">Service</dt><dd class="mt-1 font-semibold text-brand-text">{{ $order->product_name }}</dd></div>
        <div class="sm:col-span-2 lg:col-span-3 min-w-0"><dt class="text-xs font-bold uppercase text-brand-muted">Target link</dt><dd class="mt-1 break-all font-semibold text-brand-text">@if($link)<a href="{{ $link }}" target="_blank" rel="noopener nofollow" class="text-brand-teal hover:text-brand-gold">{{ $link }}</a>@else — @endif</dd></div>
        <div><dt class="text-xs font-bold uppercase text-brand-muted">Ordered quantity</dt><dd class="mt-1 text-lg font-extrabold text-brand-navy">{{ number_format((float) $order->quantity) }}</dd></div>
        <div><dt class="text-xs font-bold uppercase text-brand-muted">Start count</dt><dd class="mt-1 text-lg font-extrabold text-brand-navy">{{ $fmt($progress['start_count'] ?? null) ?? '—' }}</dd></div>
        <div><dt class="text-xs font-bold uppercase text-brand-muted">Delivered</dt><dd class="mt-1 text-lg font-extrabold text-brand-navy" data-live-delivered>{{ $fmt($progress['delivered'] ?? null) ?? '—' }}</dd></div>
        <div><dt class="text-xs font-bold uppercase text-brand-muted">Remaining</dt><dd class="mt-1 text-lg font-extrabold text-brand-navy">{{ $fmt($progress['remains'] ?? null) ?? '—' }}</dd></div>
        <div><dt class="text-xs font-bold uppercase text-brand-muted">Order date</dt><dd class="mt-1 font-semibold text-brand-text">{{ $order->created_at->format('M j, Y H:i') }}</dd></div>
        <div><dt class="text-xs font-bold uppercase text-brand-muted">Total paid</dt><dd class="mt-1 font-semibold text-brand-text">{{ number_format((float) $order->total_price, 0) }} {{ $order->currency }}</dd></div>
        <div class="sm:col-span-2"><dt class="text-xs font-bold uppercase text-brand-muted">Estimated delivery</dt><dd class="mt-1 font-semibold text-brand-text">
            @if($order->isTerminal())
                {{ $order->completed_at ? 'Finished '.$order->completed_at->format('M j, H:i') : 'Closed' }}
            @elseif($order->expected_complete_by)
                By {{ $order->expected_complete_by->format('M j, H:i') }} (estimate, not guaranteed)
            @elseif($order->expected_start_by)
                Starts by {{ $order->expected_start_by->format('M j, H:i') }} (estimate, not guaranteed)
            @else
                Not provided for this service
            @endif
        </dd></div>
        <div><dt class="text-xs font-bold uppercase text-brand-muted">Last updated</dt><dd class="mt-1 font-semibold text-brand-text" data-live-updated>{{ $updatedAt?->diffForHumans() }}<span class="block text-xs font-normal text-brand-muted">{{ $updatedAt?->format('M j, H:i:s') }}</span></dd></div>
    </dl>
    @if($percent !== null)
        <div class="mt-5">
            <div class="flex items-center justify-between text-xs font-bold text-brand-muted"><span>Delivery progress</span><span>{{ rtrim(rtrim(number_format((float) $percent, 1), '0'), '.') }}%</span></div>
            <div class="mt-2 h-3 overflow-hidden rounded-full bg-slate-100 dark:bg-white/10"><div class="h-full rounded-full bg-brand-teal transition-all duration-700" style="width: {{ min(100, (float) $percent) }}%"></div></div>
        </div>
    @elseif(! $order->isTerminal())
        <p class="mt-5 text-xs text-brand-muted">Delivered and remaining counts appear here as soon as delivery data is confirmed.</p>
    @endif
    @if(! $order->isTerminal() && $order->sync_error)
        <p class="mt-4 rounded-xl bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 dark:bg-amber-500/10 dark:text-amber-200">Tracking data is temporarily delayed. Your order is safe; we show the latest confirmed information and will update it automatically.</p>
    @endif
</div>

@if($tracker)
<div class="rounded-2xl border border-slate-200 bg-white p-6" data-order-tracker>
    <div class="flex items-center justify-between gap-3">
        <h2 class="font-extrabold text-brand-navy">Order tracking</h2>
        @unless($order->isTerminal())
            <span class="flex items-center gap-1.5 text-xs font-bold text-brand-muted"><span class="h-2 w-2 animate-pulse rounded-full bg-brand-success"></span>Updates automatically</span>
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
@endif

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

