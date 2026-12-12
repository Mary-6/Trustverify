<?php

namespace App\Services\Suppliers;

use App\Models\Product;
use InvalidArgumentException;

class SupplierManager
{
    public function adapterFor(?Product $product = null): SupplierAdapter
    {
        $supplier = $product?->supplier;
        $name = $product?->supplier_adapter ?: (in_array($supplier, ['textverified', 'herosms', 'justanotherpanel', 'boostify237'], true) ? $supplier : 'manual');

        return $this->adapter($name);
    }

    public function adapter(string $name): SupplierAdapter
    {
        return match ($name) {
            'manual' => app(ManualSupplierAdapter::class),
            'textverified' => app(TextVerifiedSupplierAdapter::class),
            'herosms' => app(HeroSmsSupplierAdapter::class),
            'justanotherpanel' => app(JustAnotherPanelSupplierAdapter::class),
            'boostify237' => app(Boostify237SupplierAdapter::class),
            default => throw new InvalidArgumentException("Unsupported supplier adapter [{$name}]."),
        };
    }
}
