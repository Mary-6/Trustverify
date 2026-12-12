<?php

namespace App\Support;

use App\Services\SettingsService;
use App\Services\Suppliers\Boostify237SupplierAdapter;
use App\Services\Suppliers\JustAnotherPanelSupplierAdapter;

class SmmPanel
{
    public const ADAPTERS = ['boostify237', 'justanotherpanel'];

    public static function active(): string
    {
        $panel = (string) app(SettingsService::class)->get('smm.panel', 'boostify237');

        return in_array($panel, self::ADAPTERS, true) ? $panel : 'boostify237';
    }

    public static function adapter(): JustAnotherPanelSupplierAdapter
    {
        return self::active() === 'justanotherpanel'
            ? app(JustAnotherPanelSupplierAdapter::class)
            : app(Boostify237SupplierAdapter::class);
    }

    public static function isPanel(?string $adapter): bool
    {
        return in_array($adapter, self::ADAPTERS, true);
    }
}
