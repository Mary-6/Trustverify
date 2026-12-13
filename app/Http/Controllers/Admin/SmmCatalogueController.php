<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\SettingsService;
use App\Services\Suppliers\JustAnotherPanelCatalogImporter;
use App\Support\JapWhitelist;
use App\Support\ServiceCatalogue;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class JapCatalogueController extends Controller
{
    public function index(Request $request, JustAnotherPanelCatalogImporter $importer, SettingsService $settings)
    {
        $approved = $this->decisionIds($settings, 'jap.approved_service_ids');
        $rejected = $this->decisionIds($settings, 'jap.rejected_service_ids');
        $markup = (float) $settings->get('pricing.jap_markup_percent', 50);

        $candidates = $importer->candidates([
            'brands' => array_keys(ServiceCatalogue::brands()),
            'types' => 'Default',
            'markup' => $markup,
            'usd_xaf_rate' => 597.85,
        ]);

        $rows = collect($candidates)->map(function (array $row) use ($approved, $rejected) {
            $id = (string) $row['service_id'];
            $row['group_key'] = $row['group'] ? $row['brand'].':'.$row['group'] : '';
            $row['decision'] = in_array($id, $rejected, true)
                ? 'rejected'
                : (in_array($id, $approved, true) ? 'approved' : ($row['product_id'] ? 'imported' : 'available'));

            return $row;
        })->values();

        $query = Str::lower(trim((string) $request->query('q', '')));
        if ($query !== '') {
            $rows = $rows->filter(fn (array $row) => str_contains(Str::lower($row['name'].' '.$row['supplier_name'].' '.$row['service_id'].' '.$row['category']), $query));
        }

        if ($request->filled('brand')) {
            $rows = $rows->where('brand', (string) $request->query('brand'));
        }
        if ($request->filled('group')) {
            $rows = $rows->where('group_key', (string) $request->query('group'));
        }
        if ($request->filled('decision')) {
            $rows = $rows->where('decision', (string) $request->query('decision'));
        }

        $sort = (string) $request->query('sort', 'quality');
        $rows = match ($sort) {
            'price' => $rows->sortBy('rate_usd')->values(),
            'name' => $rows->sortBy('name')->values(),
            default => $rows->values(),
        };

        $groupOptions = collect($candidates)
            ->filter(fn (array $row) => ! empty($row['group']))
            ->map(fn (array $row) => ['key' => $row['brand'].':'.$row['group'], 'label' => $row['brand_label'].' · '.$row['group_label']])
            ->unique('key')
            ->sortBy('label')
            ->values();

        return view('admin.service-management.jap-catalogue', [
            'rows' => $this->paginator($rows, $request),
            'brands' => ServiceCatalogue::brands(),
            'groupOptions' => $groupOptions,
            'approvedIds' => $approved,
            'rejectedIds' => $rejected,
            'perGroup' => max(1, (int) $settings->get('jap.catalogue_per_group', 2)),
            'whitelistOnly' => JapWhitelist::enabled(),
            'filters' => $request->only(['q', 'brand', 'group', 'decision', 'sort']),
        ]);
    }

    public function actions(Request $request, JustAnotherPanelCatalogImporter $importer, SettingsService $settings)
    {
        $data = $request->validate([
            'action' => ['required', 'in:import,approve,reject'],
            'service_ids' => ['required', 'array', 'min:1', 'max:500'],
            'service_ids.*' => ['string', 'max:40'],
        ]);

        $ids = array_values(array_unique(array_filter(array_map('strval', $data['service_ids']))));
        $action = (string) $data['action'];
        $markup = (float) $settings->get('pricing.jap_markup_percent', 50);

        if ($action === 'import') {
            $result = $importer->import([
                'brands' => array_keys(ServiceCatalogue::brands()),
                'types' => 'Default',
                'service_ids' => $ids,
                'markup' => $markup,
                'usd_xaf_rate' => 597.85,
                'status' => 'active',
                'limit' => 0,
            ]);
            $this->rememberDecision($settings, $ids, 'approved');

            return back()->with('status', 'Imported '.($result['imported'] ?? 0).' SMM service'.(($result['imported'] ?? 0) === 1 ? '' : 's').'.');
        }

        if ($action === 'approve') {
            $this->rememberDecision($settings, $ids, 'approved');

            return back()->with('status', 'Approved '.count($ids).' SMM service'.(count($ids) === 1 ? '' : 's').'.');
        }

        $this->rememberDecision($settings, $ids, 'rejected');
        if (JapWhitelist::enabled()) {
            $removed = $importer->removeServiceIds($ids);

            return back()->with('status', 'Rejected '.count($ids).' SMM service'.(count($ids) === 1 ? '' : 's').'; deleted '.$removed['deleted'].' product'.($removed['deleted'] === 1 ? '' : 's').', kept '.$removed['retained_with_orders'].' archived for order history.');
        }
        $archived = Product::where('supplier_adapter', \App\Support\SmmPanel::active())
            ->whereIn('supplier_product_id', $ids)
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('status', '!=', 'archived'))
            ->update(['is_active' => false, 'status' => 'archived']);

        return back()->with('status', 'Rejected '.count($ids).' SMM service'.(count($ids) === 1 ? '' : 's').'; archived '.$archived.' existing product'.($archived === 1 ? '' : 's').'.');
    }

    private function paginator($rows, Request $request): LengthAwarePaginator
    {
        $perPage = 50;
        $page = max(1, $request->integer('page', 1));
        $items = $rows->forPage($page, $perPage)->values();

        return new LengthAwarePaginator($items, $rows->count(), $perPage, $page, [
            'path' => route('admin.service-management.jap-catalogue.index'),
            'query' => $request->query(),
        ]);
    }

    private function decisionIds(SettingsService $settings, string $key): array
    {
        $value = $settings->get($key, []);

        return is_array($value) ? array_values(array_unique(array_filter(array_map('strval', $value)))) : [];
    }

    private function rememberDecision(SettingsService $settings, array $ids, string $decision): void
    {
        $approved = $this->decisionIds($settings, 'jap.approved_service_ids');
        $rejected = $this->decisionIds($settings, 'jap.rejected_service_ids');

        if ($decision === 'approved') {
            $approved = array_values(array_unique(array_merge($approved, $ids)));
            $rejected = array_values(array_diff($rejected, $ids));
        } else {
            $rejected = array_values(array_unique(array_merge($rejected, $ids)));
            $approved = array_values(array_diff($approved, $ids));
        }

        $settings->set('jap.approved_service_ids', $approved, 'json', 'supplier');
        $settings->set('jap.rejected_service_ids', $rejected, 'json', 'supplier');
    }
}
