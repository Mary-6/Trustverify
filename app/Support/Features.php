<?php

namespace App\Support;

use App\Services\SettingsService;

class Features
{
    public static function smmEnabled(): bool
    {
        return once(fn () => (bool) app(SettingsService::class)->get('features.smm_enabled', config('features.smm_enabled', false)));
    }

    public static function newOrderUrl(): string
    {
        return self::smmEnabled() ? route('services.index') : route('verification.index');
    }
}
