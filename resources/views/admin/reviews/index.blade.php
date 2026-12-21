@extends('layouts.admin')

@section('title', 'Customer reviews | Admin')

@section('content')
@php
    $styles = ['pending' => 'bg-amber-100 text-amber-800', 'approved' => 'bg-emerald-100 text-emerald-800', 'rejected' => 'bg-red-100 text-red-700', 'hidden' => 'bg-slate-200 text-slate-700'];
    $tabs = ['' => 'All', 'pending' => 'Waiting', 'approved' => 'Published', 'hidden' => 'Hidden', 'rejected' => 'Rejected'];
@endphp
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold text-brand-navy sm:text-3xl">Customer reviews</h1>
        <p class="mt-1 text-sm text-brand-muted">Only approved reviews appear on the home page. Every review is linked to a completed order.</p>
    </div>

    <nav class="flex flex-wrap gap-2" aria-label="Review status">
        @foreach($tabs as $key => $label)
            @php($count = $key === '' ? $counts->sum() : ($counts[$key] ?? 0))
            <a href="{{ route('admin.reviews.index', array_filter(['status' => $key])) }}" class="rounded-full border px-4 py-2 text-sm font-bold {{ (string) $status === $key ? 'border-brand-teal bg-brand-teal-soft text-brand-navy' : 'border-slate-200 bg-white text-brand-muted hover:text-brand-navy' }}">{{ $label }} <span class="ml-1 text-xs">{{ number_format($count) }}</span></a>
        @endforeach
    </nav>

    <div class="space-y-3">
        @forelse($reviews as $review)
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-amber-400" aria-label="{{ $review->rating }} out of 5">{{ str_repeat('★', $review->rating) }}<span class="text-slate-300">{{ str_repeat('★', 5 - $review->rating) }}</span></span>
                            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $styles[$review->status] ?? '' }}">{{ ucfirst($review->status) }}</span>
                            @if($review->is_sample)<span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">Sample review</span>@endif
                        </div>
                        <p class="mt-2 whitespace-pre-line text-sm text-brand-text">{{ $review->body }}</p>
                        <p class="mt-2 text-xs text-brand-muted">
                            Shown as <strong>{{ $review->display_name }}</strong> ·
                            @if($review->user)<a href="{{ route('admin.customers.show', $review->user) }}" class="font-semibold text-brand-teal">{{ $review->user->email }}</a>@endif ·
                            @if($review->order)<a href="{{ route('admin.orders.show', $review->order) }}" class="font-semibold text-brand-teal">{{ $review->order->order_number }}</a> ({{ \App\Support\OrderStatus::label($review->order->status) }})@else no order @endif ·
                            {{ $review->created_at->format('M j, Y H:i') }}
                        </p>
                    </div>
                    <div class="flex shrink-0 flex-wrap gap-2">
                        @foreach(['approved' => ['Approve', 'bg-emerald-600 text-white hover:bg-emerald-700'], 'hidden' => ['Hide', 'border border-slate-200 text-brand-navy hover:border-brand-teal'], 'rejected' => ['Reject', 'border border-red-200 text-red-700 hover:bg-red-50']] as $action => [$label, $class])
                            @continue($review->status === $action)
                            <form method="POST" action="{{ route('admin.reviews.update', $review) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $action }}"><button class="rounded-lg px-3 py-1.5 text-xs font-bold {{ $class }}">{{ $label }}</button></form>
                        @endforeach
                        <form method="POST" action="{{ route('admin.reviews.destroy', $review) }}" onsubmit="return confirm('Remove this review permanently?');">@csrf @method('DELETE')<button class="rounded-lg px-3 py-1.5 text-xs font-bold text-red-700 hover:bg-red-50">Remove</button></form>
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-brand-muted">No reviews yet.</div>
        @endforelse
    </div>
    <div>{{ $reviews->links() }}</div>
</div>
@endsection
