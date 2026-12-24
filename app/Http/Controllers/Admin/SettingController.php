<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index(SettingsService $settings)
    {
        return view('admin.settings.index', [
            'settings' => [
                'general' => [
                    'site_name' => $settings->get('general.site_name', config('app.name')),
                    'support_email' => $settings->get('general.support_email'),
                    'deposit_alert_emails' => $settings->get('notifications.deposit_alert_emails'),
                    'contact_phone' => $settings->get('general.contact_phone'),
                    'contact_address' => $settings->get('general.contact_address'),
                    'contact_whatsapp' => $settings->get('general.contact_whatsapp'),
                    'business_hours' => $settings->get('general.business_hours'),
                    'primary_currency' => $settings->get('general.primary_currency', 'XAF'),
                ],
                'pricing' => [
                    'global_markup_percent' => $settings->get('pricing.global_markup_percent', 30),
                    'global_markup_fixed' => $settings->get('pricing.global_markup_fixed', 0),
                    'smm_markup_percent' => $settings->get('pricing.smm_markup_percent', 50),
                    'smm_enabled' => \App\Support\Features::smmEnabled(),
                    'textverified_markup_percent' => $settings->get('pricing.textverified_markup_percent', 250),
                    'textverified_whatsapp_markup_percent' => $settings->get('pricing.textverified_whatsapp_markup_percent', 200),
                    'herosms_markup_percent' => $settings->get('pricing.herosms_markup_percent', 2300),
                ],
                'payments' => [
                    'methods' => implode(', ', (array) $settings->get('payments.methods', ['mtn_momo'])),
                    'min_deposit' => $settings->get('payments.min_deposit', 1000),
                    'max_deposit' => $settings->get('payments.max_deposit', 5000000),
                    'fees' => \App\Support\DepositFees::all(),
                ],
                'referrals' => [
                    'reward_amount' => $settings->get('referrals.reward_amount', 0),
                ],
                'supplier' => [
                    'manual_fulfillment_enabled' => $settings->get('supplier.manual_fulfillment_enabled', true),
                    'textverified_enabled' => $settings->get('supplier.textverified_enabled', true),
                    'herosms_enabled' => $settings->get('supplier.herosms_enabled', true),
                    'boostify237_enabled' => $settings->get('supplier.boostify237_enabled', true),
                    'justanotherpanel_enabled' => $settings->get('supplier.justanotherpanel_enabled', true),
                ],
            ],
        ]);
    }

    public function update(Request $request, SettingsService $settings)
    {
        $data = $request->validate([
            'site_name' => ['nullable', 'string', 'max:120'],
            'support_email' => ['nullable', 'email', 'max:120'],
            'deposit_alert_emails' => ['nullable', 'string', 'max:500', function ($attribute, $value, $fail) {
                foreach (preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $email) {
                    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $fail('"'.$email.'" is not a valid email address.');
                    }
                }
            }],
            'contact_phone' => ['nullable', 'string', 'max:80'],
            'contact_address' => ['nullable', 'string', 'max:500'],
            'contact_whatsapp' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9 ()-]{6,40}$/'],
            'business_hours' => ['nullable', 'string', 'max:200'],
            'primary_currency' => ['nullable', 'string', 'size:3'],
            'global_markup_percent' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'global_markup_fixed' => ['nullable', 'numeric', 'min:0'],
            'smm_markup_percent' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'smm_enabled' => ['nullable', 'boolean'],
            'textverified_markup_percent' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'herosms_markup_percent' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'textverified_whatsapp_markup_percent' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'payment_methods' => ['nullable', 'string', 'max:500'],
            'min_deposit' => ['nullable', 'integer', 'min:1'],
            'max_deposit' => ['nullable', 'integer', 'min:1', 'gte:min_deposit'],
            'fees' => ['nullable', 'array'],
            'fees.*.type' => ['required_with:fees', 'in:fixed,percent'],
            'fees.*.value' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'referral_reward_amount' => ['nullable', 'numeric', 'min:0'],
            'manual_fulfillment_enabled' => ['nullable', 'boolean'],
            'textverified_enabled' => ['nullable', 'boolean'],
            'herosms_enabled' => ['nullable', 'boolean'],
            'boostify237_enabled' => ['nullable', 'boolean'],
            'justanotherpanel_enabled' => ['nullable', 'boolean'],
        ]);

        $settings->set('general.site_name', $data['site_name'] ?? config('app.name'), 'string', 'general');
        $settings->set('general.support_email', $data['support_email'] ?? null, 'string', 'general');
        $settings->set('notifications.deposit_alert_emails', $data['deposit_alert_emails'] ?? null, 'string', 'notifications');
        $settings->set('general.contact_phone', $data['contact_phone'] ?? null, 'string', 'general');
        $settings->set('general.contact_address', $data['contact_address'] ?? null, 'string', 'general');
        $settings->set('general.contact_whatsapp', $data['contact_whatsapp'] ?? null, 'string', 'general');
        $settings->set('general.business_hours', $data['business_hours'] ?? null, 'string', 'general');
        $settings->set('general.primary_currency', strtoupper($data['primary_currency'] ?? 'XAF'), 'string', 'general');
        $settings->set('pricing.global_markup_percent', $data['global_markup_percent'] ?? 30, 'integer', 'pricing');
        $settings->set('pricing.global_markup_fixed', $data['global_markup_fixed'] ?? 0, 'integer', 'pricing');
        $settings->set('features.smm_enabled', $request->boolean('smm_enabled'), 'boolean', 'features');
        $settings->set('pricing.smm_markup_percent', $data['smm_markup_percent'] ?? $settings->get('pricing.smm_markup_percent', 50), 'string', 'pricing');
        $settings->set('pricing.textverified_markup_percent', $data['textverified_markup_percent'] ?? $settings->get('pricing.textverified_markup_percent', 250), 'string', 'pricing');
        $settings->set('pricing.textverified_whatsapp_markup_percent', $data['textverified_whatsapp_markup_percent'] ?? $settings->get('pricing.textverified_whatsapp_markup_percent', 200), 'string', 'pricing');
        $settings->set('pricing.herosms_markup_percent', $data['herosms_markup_percent'] ?? $settings->get('pricing.herosms_markup_percent', 2300), 'string', 'pricing');

        $methods = array_values(array_filter(array_map('trim', explode(',', (string) ($data['payment_methods'] ?? '')))));
        $settings->set('payments.methods', $methods, 'json', 'payments');
        $settings->set('payments.min_deposit', $data['min_deposit'] ?? $settings->get('payments.min_deposit', 1000), 'integer', 'payments');
        $settings->set('payments.max_deposit', $data['max_deposit'] ?? $settings->get('payments.max_deposit', 5000000), 'integer', 'payments');
        if (isset($data['fees'])) {
            $fees = [];
            foreach (\App\Support\DepositFees::METHODS as $method => $label) {
                $row = $data['fees'][$method] ?? [];
                $type = ($row['type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
                $value = max(0, (float) ($row['value'] ?? 0));
                if ($type === 'percent' && $value > 50) {
                    return back()->withErrors(['fees.'.$method.'.value' => 'A percentage fee cannot be more than 50%.'])->withInput();
                }
                $fees[$method] = ['type' => $type, 'value' => $value];
            }
            $settings->set('payments.fees', $fees, 'json', 'payments');
        }
        $settings->set('referrals.reward_amount', $data['referral_reward_amount'] ?? 0, 'integer', 'referrals');
        $settings->set('supplier.manual_fulfillment_enabled', $request->boolean('manual_fulfillment_enabled'), 'boolean', 'supplier');
        $settings->set('supplier.textverified_enabled', $request->boolean('textverified_enabled'), 'boolean', 'supplier');
        $settings->set('supplier.herosms_enabled', $request->boolean('herosms_enabled'), 'boolean', 'supplier');
        $settings->set('supplier.boostify237_enabled', $request->boolean('boostify237_enabled'), 'boolean', 'supplier');
        $settings->set('supplier.justanotherpanel_enabled', $request->boolean('justanotherpanel_enabled'), 'boolean', 'supplier');

        return back()->with('status', 'Settings saved.');
    }
}
