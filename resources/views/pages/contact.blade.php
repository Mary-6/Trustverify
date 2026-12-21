@extends('layouts.site')

@section('title', 'Contact TrustVerifySMS')
@section('description', 'Contact TrustVerifySMS support for orders, payments, verification services and account help.')

@section('content')
<section class="bg-gradient-to-br from-brand-navy to-brand-navy-light text-white">
    <div class="mx-auto max-w-5xl px-4 py-14 sm:px-6 lg:px-8">
        <p class="text-sm font-extrabold uppercase tracking-[0.24em] text-brand-gold">Contact</p>
        <h1 class="mt-4 text-4xl font-black tracking-tight sm:text-5xl">We are here to help.</h1>
        <p class="mt-4 max-w-3xl text-slate-200">Send us a message for order issues, payment questions, verification help or account support. Include your order ID when asking about an order.</p>
    </div>
</section>

<section class="mx-auto max-w-5xl px-4 py-14 sm:px-6 lg:px-8">
    @php($whatsappUrl = \App\Support\BusinessInfo::whatsappUrl($contact['whatsapp']))
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <h2 class="text-2xl font-extrabold text-brand-navy">Business information</h2>
        <p class="mt-2 text-sm leading-6 text-brand-muted">{{ \App\Support\BusinessInfo::DESCRIPTION }}</p>
        <dl class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <div><dt class="text-xs font-bold uppercase tracking-wider text-brand-muted">Business name</dt><dd class="mt-1 font-semibold text-brand-navy">{{ $contact['name'] }}</dd></div>
            <div><dt class="text-xs font-bold uppercase tracking-wider text-brand-muted">Country</dt><dd class="mt-1 font-semibold text-brand-navy">{{ $contact['country'] }}</dd></div>
            <div><dt class="text-xs font-bold uppercase tracking-wider text-brand-muted">Business location</dt><dd class="mt-1 whitespace-pre-line font-semibold text-brand-navy">{{ $contact['address_display'] }}</dd></div>
            <div><dt class="text-xs font-bold uppercase tracking-wider text-brand-muted">Support email</dt><dd class="mt-1 break-all font-semibold"><a href="mailto:{{ $contact['email'] }}" class="text-brand-teal hover:text-brand-gold">{{ $contact['email'] }}</a></dd></div>
            <div><dt class="text-xs font-bold uppercase tracking-wider text-brand-muted">Official website</dt><dd class="mt-1 font-semibold"><a href="{{ $contact['website'] }}" class="text-brand-teal hover:text-brand-gold">{{ $contact['website_label'] }}</a></dd></div>
            @if($contact['phone'])
                <div><dt class="text-xs font-bold uppercase tracking-wider text-brand-muted">Support phone</dt><dd class="mt-1 font-semibold"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact['phone']) }}" class="text-brand-teal hover:text-brand-gold">{{ $contact['phone'] }}</a></dd></div>
            @endif
            @if($whatsappUrl)
                <div><dt class="text-xs font-bold uppercase tracking-wider text-brand-muted">WhatsApp</dt><dd class="mt-1 font-semibold"><a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="text-brand-teal hover:text-brand-gold">{{ $contact['whatsapp'] }}</a></dd></div>
            @endif
            <div><dt class="text-xs font-bold uppercase tracking-wider text-brand-muted">Operating hours</dt><dd class="mt-1 font-semibold text-brand-navy">{{ $contact['hours'] ?: 'Orders and deposits work 24/7. Support replies by email and live chat.' }}</dd></div>
        </dl>
    </div>

    <div class="mt-6 rounded-3xl border border-brand-teal/40 bg-brand-teal-soft p-6 shadow-sm">
        <h2 class="text-lg font-extrabold text-brand-navy">Customer support</h2>
        <p class="mt-2 text-sm leading-6 text-brand-muted">For inquiries, technical assistance or help with our services, please contact our support team{{ $whatsappUrl ? ' on WhatsApp at '.$contact['whatsapp'].',' : '' }} through live chat, by email at {{ $contact['email'] }} or with the form below.</p>
        @if($whatsappUrl)
            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="mt-4 inline-flex items-center gap-2 rounded-xl bg-[#128C4A] px-5 py-2.5 text-sm font-bold text-white hover:bg-[#0E7A3F]"><img src="https://cdn.simpleicons.org/whatsapp/ffffff" alt="" class="h-4 w-4">Chat on WhatsApp</a>
        @endif
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-[0.9fr_1.1fr]">
        <div class="space-y-5">
            <a href="{{ route('support') }}" class="block rounded-3xl border border-slate-200 bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:shadow-2xl">
                <h2 class="text-lg font-extrabold text-brand-navy">Support centre</h2>
                <p class="mt-3 text-sm leading-6 text-brand-muted">Read help articles, common questions and contact instructions.</p>
                <p class="mt-4 text-sm font-extrabold text-brand-teal">Open support centre →</p>
            </a>
            <a href="{{ route('register') }}" class="block rounded-3xl border border-brand-teal/40 bg-brand-teal-soft p-6 shadow-sm transition hover:-translate-y-1 hover:shadow-2xl">
                <h2 class="text-lg font-extrabold text-brand-navy">Need an account?</h2>
                <p class="mt-3 text-sm leading-6 text-brand-muted">Create an account to place orders, manage your wallet and open support tickets.</p>
                <p class="mt-4 text-sm font-extrabold text-brand-teal">Create account →</p>
            </a>
        </div>

        <form method="POST" action="{{ route('contact.store') }}" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            @csrf
            <h2 class="text-2xl font-extrabold text-brand-navy">Send us a message</h2>
            <p class="mt-2 text-sm text-brand-muted">We use these details only to reply to your message.</p>

            @if($errors->any())
                <div class="mt-5 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm font-semibold text-red-700">
                    Please check the form and try again.
                </div>
            @endif

            <div class="mt-6 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="name" class="text-sm font-bold text-brand-text">Full name</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" required autocomplete="name" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3 text-sm focus:border-brand-teal focus:ring-brand-teal">
                    @error('name')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="email" class="text-sm font-bold text-brand-text">Email address</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3 text-sm focus:border-brand-teal focus:ring-brand-teal">
                    @error('email')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="phone" class="text-sm font-bold text-brand-text">Phone number <span class="font-semibold text-brand-muted">(optional)</span></label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3 text-sm focus:border-brand-teal focus:ring-brand-teal">
                    @error('phone')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="subject" class="text-sm font-bold text-brand-text">Subject</label>
                    <input id="subject" name="subject" type="text" value="{{ old('subject') }}" required class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3 text-sm focus:border-brand-teal focus:ring-brand-teal">
                    @error('subject')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="message" class="text-sm font-bold text-brand-text">Message</label>
                    <textarea id="message" name="message" rows="6" required class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3 text-sm focus:border-brand-teal focus:ring-brand-teal">{{ old('message') }}</textarea>
                    @error('message')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>

            <button type="submit" class="mt-6 inline-flex w-full items-center justify-center rounded-xl bg-brand-teal px-6 py-3 text-sm font-extrabold text-brand-navy transition hover:bg-brand-gold sm:w-auto">Send Message</button>
        </form>
    </div>
</section>
@endsection
