<?php

namespace App\Support;

use App\Services\Suppliers\Boostify237SupplierAdapter;
use App\Services\Suppliers\SmmPanelSupplierAdapter;

class SmmPanel
{
    public const ADAPTERS = ['boostify237'];

    public static function active(): string
    {
        return 'boostify237';
    }

    public static function adapter(): SmmPanelSupplierAdapter
    {
        return app(Boostify237SupplierAdapter::class);
    }

    public static function isPanel(?string $adapter): bool
    {
        return in_array($adapter, self::ADAPTERS, true);
    }
}
