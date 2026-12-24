<?php

namespace App\Support;

use App\Services\Suppliers\Boostify237SupplierAdapter;
use App\Services\Suppliers\JustAnotherPanelSupplierAdapter;
use App\Services\Suppliers\SmmCatalogImporter;
use App\Services\Suppliers\SmmPanelSupplierAdapter;

class SmmPanel
{
    public const ADAPTERS = ['boostify237', 'justanotherpanel'];

    public const LABELS = [
        'boostify237' => 'Boostify237',
        'justanotherpanel' => 'JustAnotherPanel',
    ];

    /** The primary panel; it keeps the original un-prefixed SMM settings keys. */
    public static function active(): string
    {
        return 'boostify237';
    }

    public static function adapter(?string $panel = null): SmmPanelSupplierAdapter
    {
        return match ($panel ?? self::active()) {
            'justanotherpanel' => app(JustAnotherPanelSupplierAdapter::class),
            default => app(Boostify237SupplierAdapter::class),
        };
    }

    public static function importer(?string $panel = null): SmmCatalogImporter
    {
        return new SmmCatalogImporter(self::adapter($panel));
    }

    public static function normalize(?string $panel): string
    {
        return self::isPanel($panel) ? $panel : self::active();
    }

    public static function label(?string $panel): string
    {
        return self::LABELS[$panel] ?? (string) $panel;
    }

    public static function settingKey(string $panel, string $key): string
    {
        return $panel === self::active() ? 'smm.'.$key : 'smm.'.$panel.'.'.$key;
    }

    public static function enabled(string $panel): bool
    {
        return (bool) app(\App\Services\SettingsService::class)->get('supplier.'.$panel.'_enabled', true);
    }

    /** @return list<string> */
    public static function disabled(): array
    {
        return array_values(array_filter(self::ADAPTERS, fn (string $panel) => ! self::enabled($panel)));
    }

    public static function isPanel(?string $adapter): bool
    {
        return in_array($adapter, self::ADAPTERS, true);
    }
}
