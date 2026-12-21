<?php

namespace App\Support;

use App\Services\SettingsService;

class BusinessInfo
{
    public const ONLINE_ADDRESS = 'Online business based in Cameroon, serving customers internationally.';

    public const DESCRIPTION = 'TrustVerifySMS is an online digital services platform serving customers in Cameroon and internationally.';

    public static function get(): array
    {
        $settings = app(SettingsService::class);
        $address = trim((string) $settings->get('general.contact_address'));

        return [
            'name' => 'TrustVerifySMS',
            'country' => 'Cameroon',
            'website' => 'https://trustverifysms.com',
            'website_label' => 'trustverifysms.com',
            'email' => $settings->get('general.support_email') ?: 'support@trustverifysms.com',
            'phone' => trim((string) $settings->get('general.contact_phone')) ?: null,
            'whatsapp' => trim((string) $settings->get('general.contact_whatsapp')) ?: null,
            'address' => $address !== '' ? $address : null,
            'address_display' => $address !== '' ? $address : self::ONLINE_ADDRESS,
            'hours' => trim((string) $settings->get('general.business_hours')) ?: null,
        ];
    }

    public static function whatsappUrl(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);

        return $digits !== '' ? 'https://wa.me/'.$digits : null;
    }
}
