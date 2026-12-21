@extends('layouts.site')

@section('title', 'Social Media Services – Coming Soon | TrustVerifySMS')
@section('description', 'Social media services for Instagram, Facebook, TikTok, YouTube, Telegram, WhatsApp and X are coming soon to TrustVerifySMS.')

@section('content')
<section class="mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
    <p class="text-sm font-bold uppercase tracking-wider text-brand-teal">Social Media Services</p>
    <div class="mt-4">
        @include('partials.smm-coming-soon')
    </div>
</section>
@endsection
