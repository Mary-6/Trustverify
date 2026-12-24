<?php

namespace App\Services\Suppliers;

class JustAnotherPanelSupplierAdapter extends SmmPanelSupplierAdapter
{
    public function name(): string
    {
        return 'justanotherpanel';
    }

    public function label(): string
    {
        return 'JustAnotherPanel';
    }

    /** JAP rates are quoted in USD per 1,000. */
    public function xafPerRateUnit(float $usdXafRate): float
    {
        return $usdXafRate;
    }

    protected function configKey(): string
    {
        return 'justanotherpanel';
    }

    protected function idempotencyPrefix(): string
    {
        return 'tvsjap';
    }
}
