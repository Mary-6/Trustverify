<?php

namespace App\Services\Suppliers;

class Boostify237SupplierAdapter extends JustAnotherPanelSupplierAdapter
{
    public function name(): string
    {
        return 'boostify237';
    }

    public function label(): string
    {
        return 'Boostify237';
    }

    public function xafPerRateUnit(float $usdXafRate): float
    {
        return (float) config('boostify237.xaf_per_rate_unit', 1);
    }

    protected function configKey(): string
    {
        return 'boostify237';
    }

    protected function idempotencyPrefix(): string
    {
        return 'tvsb237';
    }
}
