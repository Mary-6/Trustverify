@extends('layouts.account')

@section('title', 'My Reviews | TrustVerifySMS')

@section('content')
@php
    $statusStyles = ['pending' => 'bg-amber-100 text-amber-800', 'approved' => 'bg-emerald-100 text-emerald-800', 'rejected' => 'bg-red-100 text-red-700', 'hidden' => 'bg-slate-200 text-slate-700'];
    $statusLabels = ['pending' => 'Waiting for approval', 'approved' => 'Published', 'rejected' => 'Not published', 'hidden' => 'Hidden'];
@endphp
<div class="space-y-6">
    <div>
        <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Reviews</p>
        <h1 class="mt-2 text-3xl font-extrabold text-brand-navy">Share your experience</h1>
        <p class="mt-1 max-w-2xl text-brand-muted">Review one of your completed orders. Our team checks every review before it appears on the website.</p>
    </div>

    <div class="grid gap-6 lg:grid-cols-[1.1fr_0.9fr]">
        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-extrabold text-brand-navy">Write a review</h2>
            @if($orders->isEmpty())
                <p class="mt-3 text-sm text-brand-muted">You can leave a review once one of your orders is completed. Every completed order can be reviewed once.</p>
                <a href="{{ \App\Support\Features::newOrderUrl() }}" class="mt-4 inline-flex rounded-xl bg-brand-navy px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-navy-light">Place an order</a>
            @else
                @if($errors->any())
                    <div class="mt-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm font-semibold text-brand-error">{{ $errors->first() }}</div>
                @endif
                <form method="POST" action="{{ route('dashboard.reviews.store') }}" class="mt-4 space-y-5">
                    @csrf
                    <div>
                        <label for="order_id" class="text-sm font-bold text-brand-text">Order</label>
                        <select id="order_id" name="order_id" required class="mt-2 w-full min-w-0 max-w-full truncate rounded-xl border-slate-300 px-4 py-3 text-sm">
                            @foreach($orders as $order)
                                <option value="{{ $order->id }}" @selected(old('order_id') == $order->id)>{{ $order->order_number }} · {{ \Illuminate\Support\Str::limit($order->product_name, 60) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <fieldset>
                        <legend class="text-sm font-bold text-brand-text">Rating</legend>
                        <div class="mt-2 flex flex-row-reverse justify-end gap-1" data-rating>
                            @for($i = 5; $i >= 1; $i--)
                                <input type="radio" id="rating-{{ $i }}" name="rating" value="{{ $i }}" class="peer sr-only" @checked((int) old('rating', 5) === $i) required>
                                <label for="rating-{{ $i }}" title="{{ $i }} star{{ $i > 1 ? 's' : '' }}" class="cursor-pointer text-3xl leading-none text-slate-300 transition hover:text-amber-400 peer-hover:text-amber-400 peer-checked:text-amber-400 [&:has(~input:checked)]:text-amber-400">★<span class="sr-only">{{ $i }} star{{ $i > 1 ? 's' : '' }}</span></label>
                            @endfor
                        </div>
                    </fieldset>
                    <div>
                        <label for="body" class="text-sm font-bold text-brand-text">Your review</label>
                        <textarea id="body" name="body" rows="5" minlength="10" maxlength="1000" required placeholder="How was the service, the delivery time and the support?" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3 text-sm">{{ old('body') }}</textarea>
                    </div>
                    <p class="text-xs text-brand-muted">Your review will be shown as <strong>{{ $displayName }}</strong> with the date.</p>
                    <button class="w-full rounded-xl bg-brand-navy px-5 py-3 text-sm font-extrabold text-white hover:bg-brand-navy-light sm:w-auto">Submit review</button>
                </form>
            @endif
        </div>

        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white shadow-sm">
            <h2 class="border-b border-slate-100 px-5 py-4 text-lg font-extrabold text-brand-navy">Your reviews</h2>
            <ul class="divide-y divide-slate-100">
                @forelse($reviews as $review)
                    <li class="px-5 py-4">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-amber-400" aria-label="{{ $review->rating }} out of 5">{{ str_repeat('★', $review->rating) }}<span class="text-slate-300">{{ str_repeat('★', 5 - $review->rating) }}</span></span>
                            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $statusStyles[$review->status] ?? '' }}">{{ $statusLabels[$review->status] ?? $review->status }}</span>
                        </div>
                        <p class="mt-2 text-sm text-brand-text">{{ $review->body }}</p>
                        <p class="mt-1 text-xs text-brand-muted">{{ $review->order?->order_number }} · {{ $review->created_at->format('M j, Y') }}</p>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-sm text-brand-muted">You haven't written a review yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
