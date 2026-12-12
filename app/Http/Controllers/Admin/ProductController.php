<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Support\ServiceCatalogue;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public const SUPPLIERS = [
        'herosms' => 'HeroSMS',
        'textverified' => 'TextVerified',
        'boostify237' => 'Boostify237',
        'justanotherpanel' => 'JAP',
        'manual' => 'Manual',
    ];

    public function index(Request $request)
    {
        $group = in_array($request->query('group'), ['app', 'country'], true) ? $request->query('group') : 'none';
        $status = (string) $request->query('status', '');
        $hideUnavailable = $request->has('status') || $request->has('q') ? $request->boolean('hide_unavailable') : true;

        $query = Product::with('category')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($nested) => $nested->where('name', 'like', $term)->orWhere('meta->country_name', 'like', $term));
            })
            ->when($request->filled('country'), function ($q) use ($request) {
                $country = trim((string) $request->string('country'));
                $q->where(fn ($nested) => $nested->where('meta->country', strtoupper($country))->orWhere('meta->country_name', 'like', '%'.$country.'%'));
            })
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('app'), function ($q) use ($request) {
                $app = (string) $request->string('app');
                $label = $app === 'twitter' ? 'Twitter' : $app;
                $q->where(fn ($nested) => $nested->where('meta->app', $app)->orWhere('name', 'like', '%'.$label.'%'));
            })
            ->when($request->filled('supplier'), fn ($q) => $q->where('supplier_adapter', $request->string('supplier')))
            ->when($status === 'unavailable', fn ($q) => $q->where('meta->unavailable', true))
            ->when($status !== '' && $status !== 'unavailable', fn ($q) => $q->where('status', $status))
            ->when($hideUnavailable && $status === '', fn ($q) => $q->where('status', '!=', 'archived')->where(fn ($nested) => $nested->whereNull('meta->unavailable')->orWhere('meta->unavailable', false)));

        match ($group) {
            'app' => $query->orderBy('meta->app')->orderBy('meta->country_name')->orderBy('name'),
            'country' => $query->orderBy('meta->country_name')->orderBy('meta->app')->orderBy('name'),
            default => $query->latest('id'),
        };

        $products = $query->paginate(50)->withQueryString();

        $base = Product::query();
        $summary = [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('is_active', true)->where('status', 'active')->count(),
            'unavailable' => (clone $base)->where('meta->unavailable', true)->count(),
            'locked' => (clone $base)->where('meta->price_locked', true)->count(),
            'last_sync' => (clone $base)->whereIn('supplier_adapter', ['herosms', 'textverified', 'justanotherpanel', 'boostify237'])->max('updated_at'),
        ];

        return view('admin.products.index', [
            'products' => $products,
            'group' => $group,
            'hideUnavailable' => $hideUnavailable,
            'summary' => $summary,
            'apps' => ['whatsapp' => 'WhatsApp', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'telegram' => 'Telegram', 'snapchat' => 'Snapchat', 'twitter' => 'X / Twitter'],
            'suppliers' => self::SUPPLIERS,
        ]);
    }

    public function updatePrice(Request $request, Product $product)
    {
        $data = $request->validate([
            'price' => ['nullable', 'numeric', 'min:0', 'required_without:reset'],
            'reset' => ['nullable', 'boolean'],
        ]);

        $meta = $product->meta ?? [];

        if ($request->boolean('reset')) {
            $markup = (float) ($meta['markup_percent'] ?? 100);
            $price = $this->priceFromMarkup($product, $markup);
            abort_if($price === null, 422, 'This product has no supplier cost to calculate from.');
            $meta['price_locked'] = false;
            $product->forceFill(['price' => $price, 'meta' => $meta])->save();

            return back()->with('status', $product->name.' price reset to supplier cost + '.$markup.'%.');
        }

        $meta['price_locked'] = true;
        $product->forceFill(['price' => $data['price'], 'meta' => $meta])->save();

        return back()->with('status', $product->name.' price updated to '.number_format((float) $data['price'], 2).' '.$product->currency.'.');
    }

    public function toggle(Product $product)
    {
        $enable = ! ($product->is_active && $product->status === 'active');
        abort_if($enable && ($product->meta['unavailable'] ?? false), 422, 'This product is unavailable from the supplier.');

        $product->forceFill([
            'is_active' => $enable,
            'status' => $enable ? 'active' : 'inactive',
            'meta' => array_merge($product->meta ?? [], ['admin_disabled' => ! $enable]),
        ])->save();

        return back()->with('status', $product->name.($enable ? ' activated.' : ' deactivated.'));
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:products,id'],
            'action' => ['required', 'in:activate,deactivate,markup,reset'],
            'markup' => ['nullable', 'numeric', 'min:0', 'max:10000', 'required_if:action,markup'],
        ]);

        $updated = 0;
        foreach (Product::whereIn('id', $data['ids'])->get() as $product) {
            $meta = $product->meta ?? [];

            if ($data['action'] === 'activate' || $data['action'] === 'deactivate') {
                $enable = $data['action'] === 'activate';
                if ($enable && ($meta['unavailable'] ?? false)) {
                    continue;
                }
                $product->forceFill([
                    'is_active' => $enable,
                    'status' => $enable ? 'active' : 'inactive',
                    'meta' => array_merge($meta, ['admin_disabled' => ! $enable]),
                ])->save();
                $updated++;

                continue;
            }

            $markup = $data['action'] === 'markup' ? (float) $data['markup'] : (float) ($meta['markup_percent'] ?? 100);
            $price = $this->priceFromMarkup($product, $markup);
            if ($price === null) {
                continue;
            }

            $product->forceFill([
                'price' => $price,
                'meta' => array_merge($meta, [
                    'markup_percent' => $markup,
                    'price_locked' => $data['action'] === 'markup',
                ]),
            ])->save();
            $updated++;
        }

        return back()->with('status', $updated.' product'.($updated === 1 ? '' : 's').' updated.');
    }

    public function create()
    {
        return view('admin.products.form', [
            'product' => new Product(),
            'categories' => Category::active()->get(),
            'smmGroups' => [],
            'smmGroup' => null,
        ]);
    }

    public function store(Request $request)
    {
        Product::create($this->validated($request));

        return redirect()->route('admin.products.index')->with('status', 'Product created.');
    }

    public function edit(Product $product)
    {
        return view('admin.products.form', [
            'product' => $product,
            'categories' => Category::active()->get(),
            'smmGroups' => $this->smmGroupsFor($product),
            'smmGroup' => $product->meta['smm_group'] ?? null,
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $product->update($this->validated($request, $product));

        return redirect()->route('admin.products.index')->with('status', 'Product updated.');
    }

    public function destroy(Product $product)
    {
        $product->update(['is_active' => false, 'status' => 'archived']);

        return back()->with('status', 'Product archived.');
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', 'in:smm_service,virtual_number'],
            'summary' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'terms' => ['nullable', 'string', 'max:10000'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'pricing_unit' => ['nullable', 'in:per_unit,per_1000'],
            'supplier_cost' => ['nullable', 'numeric', 'min:0'],
            'supplier' => ['nullable', 'string', 'max:40'],
            'supplier_product_id' => ['nullable', 'string', 'max:120'],
            'supplier_adapter' => ['nullable', 'in:manual,textverified,herosms,justanotherpanel,boostify237'],
            'supplier_service_name' => ['nullable', 'string', 'max:160'],
            'supplier_capability' => ['nullable', 'string', 'max:50'],
            'supplier_area_codes' => ['nullable', 'string', 'max:500'],
            'supplier_carriers' => ['nullable', 'string', 'max:500'],
            'supplier_service_not_listed_name' => ['nullable', 'string', 'max:160'],
            'supplier_max_price' => ['nullable', 'numeric', 'min:0'],
            'supplier_country_id' => ['nullable', 'string', 'max:40'],
            'smm_group' => ['nullable', 'string', 'max:80'],
            'status' => ['required', 'in:draft,active,inactive,archived'],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'sort_order' => ['nullable', 'integer'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'min_order' => ['nullable', 'integer', 'min:1'],
            'max_order' => ['nullable', 'integer', 'min:1'],
        ]);

        $data['is_active'] = $request->boolean('is_active');
        $data['is_featured'] = $request->boolean('is_featured');

        $meta = $product?->meta ?? [];
        foreach (['service_name', 'capability', 'area_codes', 'carriers', 'service_not_listed_name', 'max_price', 'country_id', 'pricing_unit', 'smm_group', 'smm_platform'] as $key) {
            unset($meta[$key]);
        }

        $serviceName = trim((string) $request->input('supplier_service_name', ''));
        if ($serviceName !== '') {
            $meta['service_name'] = $serviceName;
        }

        $capability = trim((string) $request->input('supplier_capability', ''));
        if ($capability !== '') {
            $meta['capability'] = $capability;
        }

        $areaCodes = $this->csvToList($request->input('supplier_area_codes'));
        if ($areaCodes) {
            $meta['area_codes'] = $areaCodes;
        }

        $carriers = $this->csvToList($request->input('supplier_carriers'));
        if ($carriers) {
            $meta['carriers'] = $carriers;
        }

        $serviceNotListed = trim((string) $request->input('supplier_service_not_listed_name', ''));
        if ($serviceNotListed !== '') {
            $meta['service_not_listed_name'] = $serviceNotListed;
        }

        if ($request->filled('supplier_max_price')) {
            $meta['max_price'] = (float) $request->input('supplier_max_price');
        }

        $countryId = trim((string) $request->input('supplier_country_id', ''));
        if ($countryId !== '') {
            $meta['country_id'] = $countryId;
        }

        $pricingUnit = trim((string) $request->input('pricing_unit', ''));
        if ($pricingUnit !== '') {
            $meta['pricing_unit'] = $pricingUnit;
        }

        $categoryId = $data['category_id'] ?? $product?->category_id;
        $brandSlug = $categoryId ? Category::find($categoryId)?->slug : null;
        $allowedGroups = is_string($brandSlug) && isset(ServiceCatalogue::brands()[$brandSlug])
            ? ServiceCatalogue::groups($brandSlug)
            : [];
        $smmGroup = trim((string) $request->input('smm_group', ''));
        if ($smmGroup !== '' && isset($allowedGroups[$smmGroup])) {
            $meta['smm_group'] = $smmGroup;
        }

        if ($product && isset($data['price']) && bccomp((string) $data['price'], (string) $product->price, 2) !== 0) {
            $meta['price_locked'] = true;
        }

        $data['meta'] = $meta ?: null;

        return $data;
    }

    private function priceFromMarkup(Product $product, float $markup): ?string
    {
        if ($product->supplier_cost === null || (float) $product->supplier_cost <= 0) {
            return null;
        }

        return bcadd(bcmul((string) $product->supplier_cost, (string) (1 + $markup / 100), 4), '0.005', 2);
    }

    private function smmGroupsFor(Product $product): array
    {
        $brand = $product->category?->slug;

        return is_string($brand) && isset(ServiceCatalogue::brands()[$brand])
            ? ServiceCatalogue::groups($brand)
            : [];
    }

    private function csvToList(mixed $value): array
    {
        if (is_array($value)) {
            $value = implode(',', $value);
        }

        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $value) ?: [])));
    }
}
