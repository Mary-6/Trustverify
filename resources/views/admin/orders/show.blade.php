@extends('layouts.admin')

@section('title', 'Order '.$order->order_number.' | Admin')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Admin order</p>
            <h1 class="mt-2 text-3xl font-extrabold text-brand-navy">{{ $order->order_number }}</h1>
            <p class="mt-1 text-brand-muted">Customer: {{ $order->user?->email }}</p>
        </div>
        <span class="rounded-full px-4 py-2 text-sm font-extrabold {{ \App\Support\OrderStatus::style($order->status) }}">{{ \App\Support\OrderStatus::label($order->status) }} <span class="font-mono text-xs opacity-70">({{ $order->status }})</span></span>
    </div>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
        <div class="min-w-0 space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="font-extrabold text-brand-navy">Order summary</h2>
                <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div><dt class="text-xs font-bold uppercase text-brand-muted">Product</dt><dd class="mt-1 break-words font-semibold">{{ $order->product_name }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-brand-muted">Type</dt><dd class="mt-1 font-semibold">{{ str_replace('_', ' ', $order->type) }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-brand-muted">Quantity</dt><dd class="mt-1 font-semibold">{{ $order->quantity }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-brand-muted">Total</dt><dd class="mt-1 font-semibold">{{ number_format((float) $order->total_price, 0) }} {{ $order->currency }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-brand-muted">Supplier cost</dt><dd class="mt-1 font-semibold">{{ $order->supplier_cost ? number_format((float) $order->supplier_cost, 0) : '—' }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-brand-muted">Idempotency key</dt><dd class="mt-1 break-all font-mono text-xs">{{ $order->idempotency_key }}</dd></div>
                </dl>
                @if($order->payload)
                    <h3 class="mt-6 font-bold text-brand-navy">Payload</h3>
                    <pre class="mt-2 overflow-x-auto rounded-xl bg-brand-bg p-4 text-xs">{{ json_encode($order->payload, JSON_PRETTY_PRINT) }}</pre>
                @endif
                @if($order->delivery_data)
                    <h3 class="mt-6 font-bold text-brand-navy">Delivery data</h3>
                    <pre class="mt-2 overflow-x-auto rounded-xl bg-brand-bg p-4 text-xs">{{ json_encode($order->delivery_data, JSON_PRETTY_PRINT) }}</pre>
                @endif
            </div>

            @if($order->type === 'smm_service')
                @php($delay = $order->delayReason())
                <div class="rounded-2xl border {{ $delay || $order->sync_error ? 'border-amber-200' : 'border-slate-200' }} bg-white p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="font-extrabold text-brand-navy">Supplier tracking</h2>
                        @if($order->supplier_reference && ! $order->isTerminal())
                            <form method="POST" action="{{ route('admin.smm-orders.refresh', $order) }}">@csrf<button class="rounded-xl bg-brand-navy px-3 py-2 text-xs font-extrabold text-white">Refresh status now</button></form>
                        @endif
                    </div>
                    @if($delay)
                        <p class="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-sm font-bold text-amber-800">Delayed: {{ $delay }}</p>
                    @endif
                    @if($order->sync_error)
                        <p class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-sm font-bold text-red-700">Last sync error ({{ $order->sync_failures }} in a row): {{ $order->sync_error }}</p>
                    @endif
                    @php($fmt = fn ($date) => $date ? $date->format('M j, Y H:i:s') : '—')
                    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Supplier order ID</dt><dd class="mt-1 font-mono font-semibold">{{ $order->supplier_reference ?: '—' }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Supplier status</dt><dd class="mt-1 font-semibold">{{ $order->supplier_status ?: '—' }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Last synced</dt><dd class="mt-1 font-semibold">{{ $order->last_synced_at ? $order->last_synced_at->diffForHumans() : 'Never' }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Customer placed</dt><dd class="mt-1">{{ $fmt($order->created_at) }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Sent to supplier</dt><dd class="mt-1">{{ $fmt($order->submitted_at) }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Supplier started</dt><dd class="mt-1">{{ $fmt($order->processing_started_at) }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Delivery started</dt><dd class="mt-1">{{ $fmt($order->in_progress_at) }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Expected start by</dt><dd class="mt-1">{{ $fmt($order->expected_start_by) }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Expected complete by</dt><dd class="mt-1">{{ $fmt($order->expected_complete_by) }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Start count</dt><dd class="mt-1">{{ isset($progress['start_count']) ? number_format($progress['start_count']) : '—' }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Delivered</dt><dd class="mt-1">{{ isset($progress['delivered']) ? number_format($progress['delivered']).' of '.number_format((float) $order->quantity).(isset($progress['percent']) ? ' ('.$progress['percent'].'%)' : '') : '—' }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-brand-muted">Remaining</dt><dd class="mt-1">{{ isset($progress['remains']) ? number_format($progress['remains']) : '—' }}</dd></div>
                    </dl>
                    <h3 class="mt-6 font-bold text-brand-navy">Latest supplier response</h3>
                    <pre class="mt-2 max-h-64 overflow-auto rounded-xl bg-brand-bg p-4 text-xs">{{ $order->supplier_response ? json_encode($order->supplier_response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : 'No response stored yet.' }}</pre>
                    @if($supplierLogs->isNotEmpty())
                        <h3 class="mt-6 font-bold text-brand-navy">Supplier API calls</h3>
                        <div class="mt-2 overflow-x-auto">
                            <table class="w-full min-w-[560px] text-xs">
                                <thead class="text-left uppercase text-brand-muted"><tr><th class="py-2">Time</th><th class="py-2">Action</th><th class="py-2">HTTP</th><th class="py-2">Result</th><th class="py-2">Response</th></tr></thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($supplierLogs as $log)
                                        <tr class="align-top">
                                            <td class="whitespace-nowrap py-2 pr-3 text-brand-muted">{{ $log->created_at->format('M j H:i:s') }}</td>
                                            <td class="py-2 pr-3 font-semibold">{{ $log->action }}</td>
                                            <td class="py-2 pr-3">{{ $log->http_status ?: '—' }}{{ $log->duration_ms ? ' · '.$log->duration_ms.'ms' : '' }}</td>
                                            <td class="py-2 pr-3 {{ $log->status === 'success' ? 'text-emerald-700' : 'text-red-600' }}">{{ $log->status }}{{ $log->error_message ? ': '.\Illuminate\Support\Str::limit($log->error_message, 80) : '' }}</td>
                                            <td class="max-w-[260px] break-all py-2 font-mono">{{ \Illuminate\Support\Str::limit(is_string($log->response_payload) ? $log->response_payload : json_encode($log->response_payload), 220) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif

            <div class="rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="font-extrabold text-brand-navy">Status history</h2>
                <ol class="mt-4 space-y-4">
                    @foreach($order->histories as $history)
                        <li class="flex gap-3"><span class="mt-1 h-2.5 w-2.5 rounded-full bg-brand-teal"></span><div><p class="text-sm font-bold">{{ str_replace('_', ' ', $history->status) }}</p><p class="text-xs text-brand-muted">{{ $history->created_at->diffForHumans() }}</p></div></li>
                    @endforeach
                </ol>
            </div>
        </div>

        <aside class="space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="font-extrabold text-brand-navy">Update order</h2>
                <form method="POST" action="{{ route('admin.orders.update', $order) }}" class="mt-4 space-y-4">
                    @csrf @method('PATCH')
                    <div>
                        <label class="text-sm font-bold text-brand-text" for="status">Status</label>
                        <select id="status" name="status" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3">
                            @foreach(\App\Support\OrderStatus::ALL as $status)
                                <option value="{{ $status }}" @selected($order->status === $status)>{{ $status }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div><label class="text-sm font-bold text-brand-text" for="supplier_reference">Supplier reference</label><input id="supplier_reference" name="supplier_reference" value="{{ old('supplier_reference', $order->supplier_reference) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3"></div>
                    <div><label class="text-sm font-bold text-brand-text" for="supplier_status">Supplier status</label><input id="supplier_status" name="supplier_status" value="{{ old('supplier_status', $order->supplier_status) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3"></div>
                    <button class="w-full rounded-xl bg-brand-navy px-5 py-3 text-sm font-extrabold text-white hover:bg-brand-navy-light">Save changes</button>
                </form>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="font-extrabold text-brand-navy">Supplier actions</h2>
                <div class="mt-4 grid gap-3">
                    <form method="POST" action="{{ route('admin.orders.update', $order) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="resubmit"><button class="w-full rounded-xl bg-brand-teal px-4 py-2 text-sm font-extrabold text-brand-navy">Resubmit to supplier</button></form>
                    <form method="POST" action="{{ route('admin.orders.update', $order) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="sync_status"><button class="w-full rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-brand-navy">Sync supplier status</button></form>
                    @if(! in_array($order->status, ['completed', 'refunded']))
                        <form method="POST" action="{{ route('admin.orders.update', $order) }}" onsubmit="return confirm('Refund this order amount to the customer wallet?')">@csrf @method('PATCH')<input type="hidden" name="action" value="refund"><button class="w-full rounded-xl bg-brand-error px-4 py-2 text-sm font-extrabold text-white">Refund wallet</button></form>
                    @endif
                </div>
            </div>
        </aside>
    </div>
</div>
@endsection
