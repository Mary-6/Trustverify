<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerificationRepriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_reprice_applies_supplier_multipliers_and_keeps_locked_prices(): void
    {
        $category = Category::create(['name' => 'Numbers', 'slug' => 'numbers', 'type' => 'virtual_number', 'is_active' => true]);
        $make = fn (string $supplier, string $id, float $cost, array $meta = []) => Product::create([
            'category_id' => $category->id, 'name' => $supplier.' '.$id, 'slug' => $supplier.'-'.$id, 'type' => 'virtual_number',
            'price' => 1, 'currency' => 'XAF', 'supplier_cost' => $cost, 'supplier' => $supplier, 'supplier_adapter' => $supplier,
            'supplier_product_id' => $id, 'status' => 'active', 'is_active' => true, 'meta' => $meta,
        ]);

        $hero = $make('herosms', 'fb:37', 14.95);
        $tv = $make('textverified', 'facebook', 448.38);
        $tvWhatsapp = $make('textverified', 'whatsapp', 896.77);
        $locked = $make('herosms', 'wa:37', 100, ['price_locked' => true]);
        $locked->forceFill(['price' => 999])->save();

        $this->artisan('suppliers:verification-reprice')->assertSuccessful();

        $this->assertSame('358.80', $hero->fresh()->price);
        $this->assertSame('1569.33', $tv->fresh()->price);
        $this->assertSame('2690.31', $tvWhatsapp->fresh()->price);
        $this->assertSame('999.00', $locked->fresh()->price);
        $this->assertEquals(2300, $hero->fresh()->meta['markup_percent']);
    }
}
