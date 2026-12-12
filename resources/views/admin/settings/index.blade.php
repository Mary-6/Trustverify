@extends('layouts.admin')

@section('title', 'Admin Settings | TrustVerifySMS')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div>
        <h1 class="text-3xl font-extrabold text-brand-navy">Settings</h1>
        <p class="mt-1 text-brand-muted">General, pricing, payment and supplier controls.</p>
    </div>

    <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6">
        @csrf @method('PATCH')
        <div class="rounded-2xl border border-slate-200 bg-white p-6">
            <h2 class="font-extrabold text-brand-navy">General</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <div><label class="text-sm font-bold text-brand-text">Site name</label><input name="site_name" value="{{ old('site_name', $settings['general']['site_name']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3"></div>
                <div><label class="text-sm font-bold text-brand-text">Support email</label><input name="support_email" type="email" value="{{ old('support_email', $settings['general']['support_email']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3"></div>
                <div><label class="text-sm font-bold text-brand-text">Primary currency</label><input name="primary_currency" value="{{ old('primary_currency', $settings['general']['primary_currency']) }}" maxlength="3" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3"></div>
                <div><label class="text-sm font-bold text-brand-text">Contact phone</label><input name="contact_phone" value="{{ old('contact_phone', $settings['general']['contact_phone']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3" placeholder="Official business phone"></div>
                <div class="sm:col-span-2"><label class="text-sm font-bold text-brand-text">Business address</label><textarea name="contact_address" rows="3" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3">{{ old('contact_address', $settings['general']['contact_address']) }}</textarea></div>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6">
            <h2 class="font-extrabold text-brand-navy">Pricing</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div><label class="text-sm font-bold text-brand-text">Global markup %</label><input name="global_markup_percent" type="number" step="0.01" min="0" value="{{ old('global_markup_percent', $settings['pricing']['global_markup_percent']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3"></div>
                <div><label class="text-sm font-bold text-brand-text">Global fixed markup</label><input name="global_markup_fixed" type="number" step="0.01" min="0" value="{{ old('global_markup_fixed', $settings['pricing']['global_markup_fixed']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3"></div>
                <div><label class="text-sm font-bold text-brand-text">SMM markup %</label><input name="jap_markup_percent" type="number" step="0.01" min="0" value="{{ old('jap_markup_percent', $settings['pricing']['jap_markup_percent']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3"></div>
                <div><label class="text-sm font-bold text-brand-text">TextVerified markup %</label><input name="textverified_markup_percent" type="number" step="0.01" min="0" value="{{ old('textverified_markup_percent', $settings['pricing']['textverified_markup_percent']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3"></div>
                <div><label class="text-sm font-bold text-brand-text">TextVerified WhatsApp markup %</label><input name="textverified_whatsapp_markup_percent" type="number" step="0.01" min="0" value="{{ old('textverified_whatsapp_markup_percent', $settings['pricing']['textverified_whatsapp_markup_percent']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3"></div>
                <div><label class="text-sm font-bold text-brand-text">HeroSMS markup %</label><input name="herosms_markup_percent" type="number" step="0.01" min="0" value="{{ old('herosms_markup_percent', $settings['pricing']['herosms_markup_percent']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3"></div>
            </div>
            <p class="mt-2 text-xs text-brand-muted">TextVerified and HeroSMS use their own markup percentages; other suppliers use global markup. Selling price = supplier cost × (1 + markup ÷ 100), so 100% = ×2, 200% = ×3, 250% = ×3.5, 2300% = ×24.</p>
            <label class="mt-5 flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                <input type="hidden" name="smm_enabled" value="0">
                <input type="checkbox" name="smm_enabled" value="1" @checked(old('smm_enabled', $settings['pricing']['smm_enabled'])) class="mt-1 rounded border-slate-300 text-brand-navy">
                <span>
                    <span class="block text-sm font-extrabold text-brand-navy">Sell SMM services</span>
                    <span class="block text-xs text-brand-muted">When off, customers see the SMM “Coming soon” page, SMM prices are hidden and SMM orders are blocked. Your JAP services and prices stay saved.</span>
                </span>
            </label>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6">
            <h2 class="font-extrabold text-brand-navy">Payments</h2>
            <div class="mt-4">
                <label class="text-sm font-bold text-brand-text">Enabled methods (comma separated)</label>
                <input name="payment_methods" value="{{ old('payment_methods', $settings['payments']['methods']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3" placeholder="mtn_momo">
                <p class="mt-2 text-xs text-brand-muted">Only <code>mtn_momo</code> is active while other methods are coming soon. Gateway credentials remain environment variables.</p>
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="text-sm font-bold text-brand-text" for="min_deposit">Minimum deposit (XAF)</label>
                    <input id="min_deposit" name="min_deposit" type="number" step="1" min="1" value="{{ old('min_deposit', $settings['payments']['min_deposit']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3">
                    @error('min_deposit')<p class="mt-1 text-sm text-brand-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="text-sm font-bold text-brand-text" for="max_deposit">Maximum deposit (XAF)</label>
                    <input id="max_deposit" name="max_deposit" type="number" step="1" min="1" value="{{ old('max_deposit', $settings['payments']['max_deposit']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3">
                    @error('max_deposit')<p class="mt-1 text-sm text-brand-error">{{ $message }}</p>@enderror
                </div>
                <p class="text-xs text-brand-muted sm:col-span-2">Each deposit must be between these amounts, for every payment method.</p>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6">
            <h2 class="font-extrabold text-brand-navy">Referrals</h2>
            <div class="mt-4">
                <label class="text-sm font-bold text-brand-text">First-deposit reward (XAF)</label>
                <input name="referral_reward_amount" type="number" step="1" min="0" value="{{ old('referral_reward_amount', $settings['referrals']['reward_amount']) }}" class="mt-2 w-full rounded-xl border-slate-300 px-4 py-3">
                <p class="mt-2 text-xs text-brand-muted">Set to 0 to disable automatic referral rewards. Rewards are credited once per referred customer after their first successful wallet deposit.</p>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6">
            <h2 class="font-extrabold text-brand-navy">Supplier</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <label class="flex items-center gap-3 rounded-xl border border-slate-200 p-4 text-sm font-semibold"><input type="checkbox" name="manual_fulfillment_enabled" value="1" {{ old('manual_fulfillment_enabled', $settings['supplier']['manual_fulfillment_enabled']) ? 'checked' : '' }} class="rounded text-brand-teal"> Manual fulfillment</label>
                <label class="flex items-center gap-3 rounded-xl border border-slate-200 p-4 text-sm font-semibold"><input type="checkbox" name="boostify237_enabled" value="1" {{ old('boostify237_enabled', $settings['supplier']['boostify237_enabled']) ? 'checked' : '' }} class="rounded text-brand-teal"> Boostify237 (SMM)</label>
                <label class="flex items-center gap-3 rounded-xl border border-slate-200 p-4 text-sm font-semibold"><input type="checkbox" name="justanotherpanel_enabled" value="1" {{ old('justanotherpanel_enabled', $settings['supplier']['justanotherpanel_enabled']) ? 'checked' : '' }} class="rounded text-brand-teal"> JustAnotherPanel</label>
                <label class="flex items-center gap-3 rounded-xl border border-slate-200 p-4 text-sm font-semibold"><input type="checkbox" name="textverified_enabled" value="1" {{ old('textverified_enabled', $settings['supplier']['textverified_enabled']) ? 'checked' : '' }} class="rounded text-brand-teal"> TextVerified</label>
                <label class="flex items-center gap-3 rounded-xl border border-slate-200 p-4 text-sm font-semibold"><input type="checkbox" name="herosms_enabled" value="1" {{ old('herosms_enabled', $settings['supplier']['herosms_enabled']) ? 'checked' : '' }} class="rounded text-brand-teal"> HeroSMS</label>
            </div>
            <p class="mt-3 text-xs text-brand-muted">These toggles control whether each supplier can receive new orders. API credentials stay in server environment variables.</p>
        </div>

        <button class="rounded-xl bg-brand-teal px-6 py-3 text-sm font-extrabold text-brand-navy hover:bg-brand-gold">Save settings</button>
    </form>
</div>
@endsection
