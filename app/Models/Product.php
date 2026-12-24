<?php

namespace App\Models;

use App\Support\CountryFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Product extends Model
{
    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'type',
        'summary',
        'description',
        'terms',
        'price',
        'currency',
        'supplier_cost',
        'supplier',
        'supplier_product_id',
        'supplier_adapter',
        'meta',
        'image_path',
        'status',
        'is_active',
        'is_featured',
        'sort_order',
        'stock_quantity',
        'min_order',
        'max_order',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'price' => 'decimal:2',
            'supplier_cost' => 'decimal:2',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            if (empty($product->slug)) {
                $product->slug = Str::slug($product->name).'-'.Str::lower(Str::random(6));
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function isAvailable(): bool
    {
        return $this->is_active
            && $this->status === 'active'
            && ($this->stock_quantity === null || $this->stock_quantity > 0);
    }

    public function isActiveForPurchase(): bool
    {
        return $this->isAvailable()
            && ! $this->isCountrySpecificSmm()
            && ($this->type !== 'smm_service' || \App\Support\Features::smmEnabled())
            && ! ($this->type === 'smm_service' && in_array($this->supplier_adapter, \App\Support\SmmPanel::disabled(), true));
    }

    public function isCountrySpecificSmm(): bool
    {
        if ($this->type !== 'smm_service') {
            return false;
        }

        $parts = array_filter([
            (string) $this->name,
            (string) $this->summary,
            (string) $this->description,
            (string) json_encode($this->meta ?? []),
        ]);

        return CountryFilter::isCountrySpecific(implode(' ', $parts));
    }

    public function customerDescription(): ?string
    {
        return $this->sanitizeCustomerText($this->description);
    }

    public function customerTerms(): ?string
    {
        return $this->sanitizeCustomerText($this->terms);
    }

    private function sanitizeCustomerText(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $safe = [];
        foreach (preg_split('/\r\n|\r|\n/', $value) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^imported from\b/i', $line) || preg_match('/^(brand|service type|retail basis|minimum order|max(?:imum)? order|drip-feed|refill|cancel|start time|speed|supplier mode|supplier category|supplier rate|supplier)\s*:/i', $line)) {
                continue;
            }
            if (preg_match('/(justanotherpanel|boostify237|textverified|herosms|faussms)/i', $line)) {
                continue;
            }
            $safe[] = $line;
        }

        return $safe === [] ? null : implode("\n", $safe);
    }

    public function estimatedDelivery(): ?string
    {
        $estimate = \App\Support\SmmDeliveryEstimate::forProduct($this);
        if (! $estimate) {
            return null;
        }

        return implode(' · ', array_filter([
            $estimate['start_label'] ? 'Starts within '.$estimate['start_label'] : null,
            $estimate['speed_label'] ? ucfirst($estimate['speed_label']) : null,
        ])) ?: null;
    }

    /** Refill / guarantee wording read from the supplier service name, e.g. "[Refill: 30D]" or "No Refill". */
    public function refillInfo(): ?string
    {
        $name = (string) $this->name;

        if (preg_match('/\b(no|without)[\s-]*refill\b|\brefill\s*:\s*no\b/i', $name)) {
            return 'No refill guarantee';
        }
        if (preg_match('/refill\s*:?\s*lifetime|lifetime\s*(refill|guarantee)/i', $name)) {
            return 'Lifetime refill guarantee';
        }
        if (preg_match('/(?:refill|guarantee)\s*:?\s*(\d{1,4})\s*(d|days?|day)\b/i', $name, $m) || preg_match('/(\d{1,4})\s*(d|days?)\s*(?:refill|guarantee)/i', $name, $m)) {
            return (int) $m[1].'-day refill guarantee';
        }
        if (preg_match('/(?:refill|guarantee)\s*:?\s*(\d{1,3})\s*(m|months?)\b/i', $name, $m)) {
            return (int) $m[1].'-month refill guarantee';
        }

        return null;
    }

    public function pricingUnit(): string
    {
        return (string) (($this->meta['pricing_unit'] ?? null) ?: 'per_unit');
    }

    public function isPer1000(): bool
    {
        return $this->pricingUnit() === 'per_1000';
    }

    public function priceDecimals(): int
    {
        return $this->isPer1000() ? 2 : 0;
    }

    public function priceSuffix(): string
    {
        return $this->isPer1000() ? ' / 1,000' : '';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('status', 'active');
    }

    /** Active products customers can buy: excludes SMM services whose supplier is switched off. */
    public function scopeForSale(Builder $query): Builder
    {
        $disabled = \App\Support\SmmPanel::disabled();

        return $query->active()->when($disabled !== [], fn (Builder $query) => $query->where(
            fn (Builder $query) => $query->where('type', '!=', 'smm_service')->orWhereNull('supplier_adapter')->orWhereNotIn('supplier_adapter', $disabled)
        ));
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }
}
