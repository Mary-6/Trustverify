<?php

namespace App\Services\Suppliers;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Support\CountryFilter;
use App\Support\SmmWhitelist;
use App\Support\ServiceCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SmmCatalogImporter
{
    public function __construct(private SmmPanelSupplierAdapter $adapter) {}

    public function import(array $options = []): array
    {
        $brands = $this->requestedBrands((array) ($options['brands'] ?? []));
        $types = array_values(array_filter(array_map('trim', explode(',', (string) ($options['types'] ?? 'Default')))));
        $markup = (float) ($options['markup'] ?? 10);
        $usdXafRate = $this->adapter->xafPerRateUnit((float) ($options['usd_xaf_rate'] ?? 597.85));
        $statusOption = $options['status'] ?? 'active';
        $status = in_array($statusOption, ['active', 'draft', 'inactive', 'archived'], true) ? $statusOption : 'draft';
        $limit = max(0, (int) ($options['limit'] ?? 0));
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $reactivate = (bool) ($options['reactivate'] ?? false);
        $allowedServiceIds = array_key_exists('service_ids', $options)
            ? array_values(array_unique(array_filter(array_map('strval', (array) $options['service_ids']))))
            : null;

        $catalog = is_array($options['catalog'] ?? null) ? $options['catalog'] : $this->adapter->catalog();
        $matched = 0;
        $imported = 0;
        $matchedByBrand = [];
        $samples = [];
        $countrySpecific = 0;
        $categories = [];

        foreach ($catalog as $service) {
            $serviceId = $service['service'] ?? null;
            $supplierName = trim((string) ($service['name'] ?? ''));
            $rate = (float) ($service['rate'] ?? 0);
            $type = (string) ($service['type'] ?? 'Default');

            if (! $serviceId || $supplierName === '' || $rate <= 0) {
                continue;
            }

            if ($types !== [] && ! in_array($type, $types, true)) {
                continue;
            }

            if ($allowedServiceIds !== null && ! in_array((string) $serviceId, $allowedServiceIds, true)) {
                continue;
            }

            $brandKey = $this->brandFor($supplierName, $brands);
            if (! $brandKey) {
                continue;
            }

            if (CountryFilter::isCountrySpecific($supplierName.' '.(string) ($service['category'] ?? ''))) {
                $countrySpecific++;

                continue;
            }

            $brand = $brands[$brandKey];
            $matched++;
            $matchedByBrand[$brandKey] = ($matchedByBrand[$brandKey] ?? 0) + 1;

            $displayName = $this->cleanName($supplierName);
            if ($displayName === '') {
                $displayName = 'SMM Service '.$serviceId;
            }

            $price = $this->convertRate($rate, 1 + ($markup / 100), $usdXafRate);
            $supplierCost = $this->convertRate($rate, 1, $usdXafRate);
            if (bccomp($price, '0', 2) <= 0) {
                continue;
            }

            $min = max(1, (int) ($service['min'] ?? 1));
            $max = (int) ($service['max'] ?? 0);

            $sample = [
                'service_id' => (string) $serviceId,
                'brand' => $brandKey,
                'name' => Str::limit($displayName, 120, ''),
                'price_xaf_per_1000' => $price,
                'supplier_cost_xaf_per_1000' => $supplierCost,
                'min' => $min,
                'max' => $max > 0 ? $max : null,
            ];

            if ($limit > 0 && $imported >= $limit) {
                if (count($samples) < 10) {
                    $samples[] = $sample;
                }
                continue;
            }

            if (count($samples) < 10) {
                $samples[] = $sample;
            }

            if ($dryRun) {
                $imported++;
                continue;
            }

            $category = $categories[$brandKey] ??= Category::updateOrCreate(
                ['slug' => $brand['category_slug']],
                [
                    'name' => $brand['label'],
                    'type' => 'smm_service',
                    'description' => $brand['label'].' SMM services.',
                    'sort_order' => $brand['sort_order'],
                    'is_active' => true,
                ]
            );

            $existing = Product::where('supplier_adapter', $this->adapter->name())
                ->where('supplier_product_id', (string) $serviceId)
                ->first();

            $existingMeta = $existing?->meta ?? [];
            $adminDisabled = ! $reactivate && (bool) ($existingMeta['admin_disabled'] ?? false);
            $preserveDisabled = ! $reactivate && ($adminDisabled || ($existing !== null && $existing->status !== 'archived' && (! $existing->is_active || $existing->status !== 'active')));

            Product::updateOrCreate(
                [
                    'supplier_adapter' => $this->adapter->name(),
                    'supplier_product_id' => (string) $serviceId,
                ],
                [
                    'category_id' => $category->id,
                    'type' => 'smm_service',
                    'name' => Str::limit($displayName, 180, ''),
                    'summary' => Str::limit($displayName, 500, ''),
                    'description' => $this->description($service, $brand, $displayName),
                    'terms' => 'Delivery time, refill eligibility and cancellation rules depend on the selected service. Check the service details before ordering.',
                    'price' => ($preserveDisabled || ($existingMeta['price_locked'] ?? false)) && $existing ? $existing->price : $price,
                    'currency' => 'XAF',
                    'supplier_cost' => $supplierCost,
                    'supplier' => $this->adapter->name(),
                    'supplier_product_id' => (string) $serviceId,
                    'supplier_adapter' => $this->adapter->name(),
                    'meta' => [
                        'pricing_unit' => 'per_1000',
                        'supplier_service_name' => $supplierName,
                        'start_time' => $service['start_time'] ?? $service['startTime'] ?? null,
                        'supplier_category' => (string) ($service['category'] ?? ''),
                        'supplier_type' => $type,
                        'supplier_rate_usd' => $rate,
                        'usd_xaf_rate' => $usdXafRate,
                        'markup_percent' => $markup,
                        'dripfeed' => (bool) ($service['dripfeed'] ?? false),
                        'refill' => (bool) ($service['refill'] ?? false),
                        'cancel' => (bool) ($service['cancel'] ?? false),
                        'admin_disabled' => $adminDisabled,
                    ],
                    'status' => $preserveDisabled ? ($existing->status ?: 'draft') : $status,
                    'is_active' => ! $preserveDisabled,
                    'is_featured' => false,
                    'sort_order' => 0,
                    'stock_quantity' => null,
                    'min_order' => $min,
                    'max_order' => $max > 0 ? $max : null,
                ]
            );

            $imported++;
        }

        return [
            'catalog_count' => count($catalog),
            'matched' => $matched,
            'imported' => $imported,
            'matched_by_brand' => $matchedByBrand,
            'country_specific' => $countrySpecific,
            'samples' => $samples,
            'dry_run' => $dryRun,
        ];
    }

    public function sync(array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $catalog = $this->adapter->catalog();

        if ($catalog === []) {
            return [
                'catalog_count' => 0,
                'products' => 0,
                'missing' => 0,
                'candidates' => 0,
                'archived' => 0,
                'dry_run' => $dryRun,
                'error' => 'catalog_unavailable',
            ];
        }

        $availableIds = collect($catalog)
            ->map(fn ($service) => (string) ($service['service'] ?? ''))
            ->filter()
            ->flip();

        $products = Product::query()
            ->where('supplier_adapter', $this->adapter->name())
            ->whereNotNull('supplier_product_id')
            ->get(['id', 'supplier_product_id', 'status', 'is_active', 'name', 'summary', 'description', 'type', 'meta']);

        $missing = $products->reject(fn (Product $product) => $availableIds->has((string) $product->supplier_product_id));
        $countrySpecific = $products->filter(fn (Product $product) => $product->isCountrySpecificSmm());
        $archivable = fn (Product $product) => $product->is_active || $product->status !== 'archived';
        $toArchive = $missing->filter($archivable)
            ->merge($countrySpecific->filter($archivable))
            ->unique('id')
            ->values();

        if (! $dryRun && $toArchive->isNotEmpty()) {
            Product::query()
                ->whereIn('id', $toArchive->pluck('id'))
                ->update(['is_active' => false, 'status' => 'archived']);
        }

        return [
            'catalog_count' => count($catalog),
            'products' => $products->count(),
            'missing' => $missing->count(),
            'country_specific' => $countrySpecific->count(),
            'candidates' => $toArchive->count(),
            'archived' => $dryRun ? 0 : $toArchive->count(),
            'dry_run' => $dryRun,
        ];
    }

    public function candidates(array $options = [], ?array $catalog = null): array
    {
        $brands = $this->requestedBrands((array) ($options['brands'] ?? []));
        $types = array_values(array_filter(array_map('trim', explode(',', (string) ($options['types'] ?? 'Default')))));
        $markup = (float) ($options['markup'] ?? 10);
        $usdXafRate = $this->adapter->xafPerRateUnit((float) ($options['usd_xaf_rate'] ?? 597.85));
        $catalog = $catalog ?? $this->adapter->catalog();

        if ($catalog === []) {
            return [];
        }

        $existing = Product::where('supplier_adapter', $this->adapter->name())
            ->whereNotNull('supplier_product_id')
            ->get(['id', 'supplier_product_id', 'name', 'status', 'is_active', 'meta'])
            ->keyBy(fn (Product $product) => (string) $product->supplier_product_id);

        $rows = [];
        foreach ($catalog as $service) {
            $serviceId = $service['service'] ?? null;
            $supplierName = trim((string) ($service['name'] ?? ''));
            $rate = (float) ($service['rate'] ?? 0);
            $type = (string) ($service['type'] ?? 'Default');

            if (! $serviceId || $supplierName === '' || $rate <= 0) {
                continue;
            }
            if ($types !== [] && ! in_array($type, $types, true)) {
                continue;
            }

            $brandKey = $this->brandFor($supplierName, $brands);
            if (! $brandKey) {
                continue;
            }
            if (CountryFilter::isCountrySpecific($supplierName.' '.(string) ($service['category'] ?? ''))) {
                continue;
            }

            $displayName = $this->cleanName($supplierName);
            if ($displayName === '') {
                $displayName = 'SMM Service '.$serviceId;
            }

            $group = ServiceCatalogue::groupForServiceName($brandKey, $displayName.' '.(string) ($service['category'] ?? ''));
            $product = $existing->get((string) $serviceId);
            $meta = $product?->meta ?? [];
            $min = max(1, (int) ($service['min'] ?? 1));
            $max = (int) ($service['max'] ?? 0);

            $rows[] = [
                'service_id' => (string) $serviceId,
                'brand' => $brandKey,
                'brand_label' => $brands[$brandKey]['label'] ?? $brandKey,
                'brand_sort' => (int) ($brands[$brandKey]['sort_order'] ?? 999),
                'group' => $group,
                'group_label' => $group ? (ServiceCatalogue::groups($brandKey)[$group]['label'] ?? $group) : 'Uncategorized',
                'name' => Str::limit($displayName, 120, ''),
                'supplier_name' => $supplierName,
                'category' => (string) ($service['category'] ?? ''),
                'type' => $type,
                'rate_usd' => $rate,
                'cost_xaf' => $this->convertRate($rate, 1, $usdXafRate),
                'price_xaf' => $this->convertRate($rate, 1 + ($markup / 100), $usdXafRate),
                'min' => $min,
                'max' => $max > 0 ? $max : null,
                'start_time' => $service['start_time'] ?? $service['startTime'] ?? null,
                'delivery_minutes' => $this->deliveryMinutes($service['start_time'] ?? $service['startTime'] ?? null),
                'dripfeed' => (bool) ($service['dripfeed'] ?? false),
                'refill' => (bool) ($service['refill'] ?? false),
                'cancel' => (bool) ($service['cancel'] ?? false),
                'score' => $this->candidateScore($service),
                'product_id' => $product?->id,
                'product_status' => $product?->status,
                'product_active' => $product?->is_active,
                'admin_disabled' => (bool) ($meta['admin_disabled'] ?? false),
            ];
        }

        usort($rows, fn (array $a, array $b) => $a['brand_sort'] <=> $b['brand_sort']
            ?: $a['brand'] <=> $b['brand']
            ?: strcasecmp($a['group_label'], $b['group_label'])
            ?: $b['score'] <=> $a['score']
            ?: $a['rate_usd'] <=> $b['rate_usd']
            ?: (int) $a['service_id'] <=> (int) $b['service_id']);

        return $rows;
    }

    public function selectServiceIds(array $candidates, int $perGroup = 2, array $approved = [], array $rejected = []): array
    {
        $approved = array_values(array_unique(array_filter(array_map('strval', $approved))));
        $rejected = array_values(array_unique(array_filter(array_map('strval', $rejected))));
        $byGroup = [];
        $approvedRows = [];

        foreach ($candidates as $row) {
            $id = (string) $row['service_id'];
            if (in_array($id, $rejected, true)) {
                continue;
            }
            if (in_array($id, $approved, true)) {
                $approvedRows[$id] = $row;
                continue;
            }
            if (($row['group'] ?? null) === null) {
                continue;
            }

            $byGroup[$row['brand'].'|'.$row['group']][] = $row;
        }

        $selected = [];
        foreach ($byGroup as $rows) {
            foreach ($this->selectRowsForGroup($rows, $perGroup) as $id) {
                $selected[$id] = true;
            }
        }
        foreach (array_keys($approvedRows) as $id) {
            $selected[$id] = true;
        }

        return array_map('strval', array_keys($selected));
    }

    public function syncCurated(array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $perGroup = max(1, (int) ($options['per_group'] ?? 2));
        $approved = (array) ($options['approved_ids'] ?? []);
        $rejected = (array) ($options['rejected_ids'] ?? []);
        $catalog = is_array($options['catalog'] ?? null) ? $options['catalog'] : $this->adapter->catalog();

        if ($catalog === []) {
            return ['error' => 'catalog_unavailable', 'catalog_count' => 0, 'selected' => 0, 'archived' => 0, 'dry_run' => $dryRun, 'per_group' => $perGroup];
        }

        if ((bool) ($options['whitelist_only'] ?? false)) {
            return $this->syncWhitelist($options, $catalog, $approved, $rejected);
        }

        $candidates = $this->candidates($options, $catalog);
        if ($candidates === []) {
            return ['error' => 'no_matching_services', 'catalog_count' => count($catalog), 'selected' => 0, 'archived' => 0, 'dry_run' => $dryRun, 'per_group' => $perGroup];
        }

        $selected = $this->selectServiceIds($candidates, $perGroup, $approved, $rejected);
        if ($selected === []) {
            return ['error' => 'no_services_selected', 'catalog_count' => count($candidates), 'selected' => 0, 'archived' => 0, 'dry_run' => $dryRun, 'per_group' => $perGroup];
        }

        $importOptions = $options;
        $importOptions['catalog'] = $catalog;
        $importOptions['service_ids'] = $selected;
        $importOptions['limit'] = 0;
        $result = $this->import($importOptions);

        $archived = 0;
        if (! $dryRun && ($options['archive_unselected'] ?? true)) {
            $archived = $this->archiveUnselectedProducts($selected);
        }

        return $result + [
            'catalog_count' => count($catalog),
            'candidates' => count($candidates),
            'selected' => count($selected),
            'archived' => $archived,
            'per_group' => $perGroup,
        ];
    }

    public function curateExistingProducts(array $options = []): array
    {
        $perGroup = max(1, (int) ($options['per_group'] ?? 2));
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $products = Product::with('category')
            ->where('supplier_adapter', $this->adapter->name())
            ->where('type', 'smm_service')
            ->whereNotNull('supplier_product_id')
            ->get();

        $rows = [];
        foreach ($products as $product) {
            if ($product->isCountrySpecificSmm()) {
                continue;
            }

            $brand = ServiceCatalogue::brandForProduct($product);
            $group = ServiceCatalogue::groupForProduct($product);
            if (! $brand || ! $group || ! ServiceCatalogue::isPresentable($product)) {
                continue;
            }

            $meta = $product->meta ?? [];
            $service = [
                'name' => (string) $product->name,
                'category' => (string) ($meta['supplier_category'] ?? ''),
                'rate' => (float) ($meta['supplier_rate_usd'] ?? 0),
                'min' => (int) ($product->min_order ?? 1),
                'max' => (int) ($product->max_order ?? 0),
                'start_time' => $meta['start_time'] ?? null,
                'dripfeed' => (bool) ($meta['dripfeed'] ?? false),
                'refill' => (bool) ($meta['refill'] ?? false),
                'cancel' => (bool) ($meta['cancel'] ?? false),
            ];

            $rows[] = [
                'service_id' => (string) $product->supplier_product_id,
                'brand' => $brand,
                'group' => $group,
                'rate_usd' => $service['rate'],
                'score' => $this->candidateScore($service),
                'product_id' => $product->id,
            ];
        }

        if ($rows === []) {
            return ['catalog_count' => $products->count(), 'matched' => 0, 'selected' => 0, 'archived' => 0, 'dry_run' => $dryRun, 'per_group' => $perGroup];
        }

        $selected = $this->selectServiceIds($rows, $perGroup, [], []);
        $archived = 0;
        if (! $dryRun && $selected !== []) {
            $archived = Product::where('supplier_adapter', $this->adapter->name())
                ->whereNotNull('supplier_product_id')
                ->whereNotIn('supplier_product_id', $selected)
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('status', '!=', 'archived'))
                ->update(['is_active' => false, 'status' => 'archived']);
        }

        $activated = 0;
        if (! $dryRun && ($options['activate_selected'] ?? false) && $selected !== []) {
            $activated = Product::where('supplier_adapter', $this->adapter->name())
                ->whereIn('supplier_product_id', $selected)
                ->where(fn ($query) => $query->where('is_active', false)->orWhere('status', '!=', 'active'))
                ->get()
                ->filter(fn (Product $product) => ! (bool) (($product->meta ?? [])['admin_disabled'] ?? false) && ServiceCatalogue::isPresentable($product))
                ->each(fn (Product $product) => $product->update(['is_active' => true, 'status' => 'active']))
                ->count();
        }

        return [
            'catalog_count' => $products->count(),
            'matched' => count($rows),
            'selected' => count($selected),
            'selected_ids' => $selected,
            'archived' => $archived,
            'activated' => $activated,
            'dry_run' => $dryRun,
            'per_group' => $perGroup,
        ];
    }

    private function selectRowsForGroup(array $rows, int $perGroup): array
    {
        $rows = array_values($rows);
        if ($rows === []) {
            return [];
        }

        usort($rows, fn (array $a, array $b) => $b['score'] <=> $a['score'] ?: $a['rate_usd'] <=> $b['rate_usd'] ?: (int) $a['service_id'] <=> (int) $b['service_id']);

        $chosen = [];
        $add = function (array $row) use (&$chosen, $perGroup): void {
            if (count($chosen) < $perGroup && ! isset($chosen[(string) $row['service_id']])) {
                $chosen[(string) $row['service_id']] = $row;
            }
        };

        $add($rows[0]);

        $rest = array_slice($rows, 1);
        if ($rest !== [] && $perGroup > 1) {
            usort($rest, fn (array $a, array $b) => $a['rate_usd'] <=> $b['rate_usd'] ?: $b['score'] <=> $a['score'] ?: (int) $a['service_id'] <=> (int) $b['service_id']);
            $add($rest[0]);
        }

        foreach ($rows as $row) {
            $add($row);
        }

        return array_map('strval', array_keys($chosen));
    }

    private function candidateScore(array $service): int
    {
        $text = Str::lower((string) ($service['name'] ?? '').' '.(string) ($service['category'] ?? ''));
        $score = 0;

        if (preg_match('/\b(hq|high quality|premium|real|genuine|organic)\b/', $text)) {
            $score += 6;
        }
        if (preg_match('/\b(no drop|zero drop|non drop|stable)\b/', $text)) {
            $score += 3;
        }
        if (($service['refill'] ?? false) === true || preg_match('/refill:\s*(yes|lifetime|[0-9]+\s*d)/', $text)) {
            $score += 2;
        }
        if (($service['cancel'] ?? false) === true) {
            $score += 1;
        }
        if (preg_match('/\b(random|cheap|budget|economy|low cost)\b/', $text)) {
            $score -= 4;
        }
        if (preg_match('/\b(drop|drip|slow)\b/', $text) && ! preg_match('/\b(no drop|zero drop|non drop)\b/', $text)) {
            $score -= 3;
        }
        if (($service['refill'] ?? null) === false || preg_match('/\b(refill:\s*no|no refill|non refill|without refill)\b/', $text)) {
            $score -= 2;
        }

        $minutes = $this->deliveryMinutes($service['start_time'] ?? null);
        if ($minutes !== null) {
            if ($minutes <= 30) {
                $score += 3;
            } elseif ($minutes <= 120) {
                $score += 2;
            } elseif ($minutes <= 1440) {
                $score += 1;
            } elseif ($minutes > 10080) {
                $score -= 1;
            }
        }

        $min = (int) ($service['min'] ?? 1);
        $max = (int) ($service['max'] ?? 0);
        if ($min > 0 && $min <= 1000) {
            $score += 1;
        }
        if ($max === 0 || $max >= 10000) {
            $score += 1;
        }

        return $score;
    }

    private function deliveryMinutes(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $text = Str::lower(trim((string) $value));
        if (is_numeric($text)) {
            return (int) $text;
        }
        if (preg_match('/(\d+(?:\.\d+)?)\s*h/', $text, $matches)) {
            return (int) round(((float) $matches[1]) * 60);
        }
        if (preg_match('/(\d+(?:\.\d+)?)\s*m/', $text, $matches)) {
            return (int) round((float) $matches[1]);
        }

        return null;
    }

    private function syncWhitelist(array $options, array $catalog, array $approved, array $rejected): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $selected = array_values(array_diff(SmmWhitelist::normalize($approved), SmmWhitelist::normalize($rejected)));

        if ($selected === []) {
            return ['error' => 'whitelist_empty', 'catalog_count' => count($catalog), 'selected' => 0, 'deleted' => 0, 'retained_with_orders' => 0, 'dry_run' => $dryRun];
        }

        $importOptions = $options;
        $importOptions['catalog'] = $catalog;
        $importOptions['service_ids'] = $selected;
        $importOptions['limit'] = 0;
        $result = $this->import($importOptions);
        $prune = $this->pruneToWhitelist($selected, $dryRun);

        return $result + [
            'catalog_count' => count($catalog),
            'selected' => count($selected),
            'whitelist_only' => true,
            'deleted' => $prune['deleted'],
            'retained_with_orders' => $prune['retained_with_orders'],
            'archived' => 0,
        ];
    }

    /**
     * Permanently delete SMM panel products outside the whitelist. Products referenced by orders are
     * archived and flagged instead so historical orders keep their service information.
     */
    public function pruneToWhitelist(array $whitelist, bool $dryRun = false): array
    {
        $ids = SmmWhitelist::normalize($whitelist);
        if ($ids === []) {
            return ['error' => 'whitelist_empty', 'candidates' => 0, 'deleted' => 0, 'retained_with_orders' => 0, 'dry_run' => $dryRun];
        }

        $productIds = $this->panelProducts()
            ->where(fn ($query) => $query->whereNull('supplier_product_id')->orWhereNotIn('supplier_product_id', $ids))
            ->pluck('id');

        return $this->removeProducts($productIds->all(), $dryRun);
    }

    public function removeServiceIds(array $serviceIds, bool $dryRun = false): array
    {
        $ids = SmmWhitelist::normalize($serviceIds);
        $productIds = $ids === [] ? [] : $this->panelProducts()->whereIn('supplier_product_id', $ids)->pluck('id')->all();

        return $this->removeProducts($productIds, $dryRun);
    }

    private function removeProducts(array $productIds, bool $dryRun): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        $referenced = $productIds === []
            ? []
            : Order::whereIn('product_id', $productIds)->distinct()->pluck('product_id')->map(fn ($id) => (int) $id)->all();
        $deletable = array_values(array_diff($productIds, $referenced));

        if (! $dryRun) {
            DB::transaction(function () use ($deletable, $referenced) {
                foreach (array_chunk($deletable, 500) as $chunk) {
                    Product::whereIn('id', $chunk)->delete();
                }

                Product::whereIn('id', $referenced)->get()->each(function (Product $product) {
                    $product->forceFill([
                        'is_active' => false,
                        'status' => 'archived',
                        'meta' => array_merge($product->meta ?? [], ['removed_from_catalogue' => true, 'admin_disabled' => true]),
                    ])->save();
                });
            });
        }

        return [
            'candidates' => count($productIds),
            'deleted' => count($deletable),
            'retained_with_orders' => count($referenced),
            'dry_run' => $dryRun,
        ];
    }

    private function panelProducts()
    {
        return Product::query()->where(fn ($query) => $query
            ->where('supplier_adapter', $this->adapter->name())
            ->orWhere('supplier', $this->adapter->name()));
    }

    private function archiveUnselectedProducts(array $selectedIds): int
    {
        $selected = array_values(array_unique(array_filter(array_map('strval', $selectedIds))));
        if ($selected === []) {
            return 0;
        }

        return Product::where('supplier_adapter', $this->adapter->name())
            ->whereNotNull('supplier_product_id')
            ->whereNotIn('supplier_product_id', $selected)
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('status', '!=', 'archived'))
            ->update(['is_active' => false, 'status' => 'archived']);
    }

    private function brands(): array
    {
        return [
            'instagram' => ['label' => 'Instagram', 'category_slug' => 'instagram', 'sort_order' => 1, 'needles' => ['instagram']],
            'tiktok' => ['label' => 'TikTok', 'category_slug' => 'tiktok', 'sort_order' => 2, 'needles' => ['tiktok']],
            'facebook' => ['label' => 'Facebook', 'category_slug' => 'facebook', 'sort_order' => 3, 'needles' => ['facebook']],
            'youtube' => ['label' => 'YouTube', 'category_slug' => 'youtube', 'sort_order' => 4, 'needles' => ['youtube']],
            'telegram' => ['label' => 'Telegram', 'category_slug' => 'telegram', 'sort_order' => 5, 'needles' => ['telegram']],
            'x-twitter' => ['label' => 'X / Twitter', 'category_slug' => 'x-twitter', 'sort_order' => 6, 'needles' => ['twitter', 'x - twitter']],
            'snapchat' => ['label' => 'Snapchat', 'category_slug' => 'snapchat', 'sort_order' => 7, 'needles' => ['snapchat']],
            'whatsapp' => ['label' => 'WhatsApp', 'category_slug' => 'whatsapp', 'sort_order' => 8, 'needles' => ['whatsapp']],
            'linkedin' => ['label' => 'LinkedIn', 'category_slug' => 'linkedin', 'sort_order' => 9, 'needles' => ['linkedin']],
        ];
    }

    private function requestedBrands(array $input): array
    {
        $brands = $this->brands();
        $input = array_values(array_filter(array_map(fn ($brand) => Str::lower(trim((string) $brand)), $input)));

        if ($input === []) {
            return $brands;
        }

        $aliases = [];
        foreach ($input as $value) {
            $aliases[] = Str::slug($value);
            if (in_array($value, ['twitter', 'x'], true)) {
                $aliases[] = 'x-twitter';
            }
        }

        return array_filter($brands, function ($brand, $key) use ($aliases) {
            return in_array($key, $aliases, true) || in_array($brand['category_slug'], $aliases, true) || in_array(Str::slug($brand['label']), $aliases, true);
        }, ARRAY_FILTER_USE_BOTH);
    }

    private function brandFor(string $name, array $brands): ?string
    {
        $haystack = Str::lower($name);
        foreach ($brands as $key => $brand) {
            foreach ($brand['needles'] as $needle) {
                if (str_contains($haystack, Str::lower($needle))) {
                    return $key;
                }
            }
        }

        return null;
    }

    private function cleanName(string $name): string
    {
        $clean = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}]/u', ' ', $name) ?? $name;
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    public function repriceExisting(float $markup, bool $dryRun = false): array
    {
        $multiplier = 1 + ($markup / 100);
        $repriced = 0;
        $skipped = 0;

        Product::where('supplier_adapter', $this->adapter->name())
            ->where('is_active', true)
            ->get()
            ->each(function (Product $product) use ($markup, $multiplier, $dryRun, &$repriced, &$skipped) {
                $meta = $product->meta ?? [];
                $rate = (float) ($meta['supplier_rate_usd'] ?? 0);

                if ($rate <= 0 || ($meta['admin_disabled'] ?? false) || ($meta['price_locked'] ?? false)) {
                    $skipped++;

                    return;
                }

                $usdXafRate = (float) ($meta['usd_xaf_rate'] ?? 597.85);
                $repriced++;

                if (! $dryRun) {
                    $product->forceFill([
                        'price' => $this->convertRate($rate, $multiplier, $usdXafRate),
                        'supplier_cost' => $this->convertRate($rate, 1, $usdXafRate),
                        'meta' => array_merge($meta, ['markup_percent' => $markup]),
                    ])->save();
                }
            });

        return ['repriced' => $repriced, 'skipped' => $skipped, 'markup' => $markup, 'dry_run' => $dryRun];
    }

    private function convertRate(float $rateUsd, float $multiplier, float $usdXafRate): string
    {
        $rate = number_format($rateUsd, 6, '.', '');
        $multiplier = number_format($multiplier, 6, '.', '');
        $usdXaf = number_format($usdXafRate, 6, '.', '');

        return bcadd(bcmul(bcmul($rate, $multiplier, 6), $usdXaf, 6), '0', 2);
    }

    private function description(array $service, array $brand, string $displayName): string
    {
        return $brand['label'].' '.$displayName.' service. Delivery time, refill eligibility and cancellation rules depend on the selected service and are shown before ordering.';
    }
}
