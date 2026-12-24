<?php

namespace App\Services;

use App\Models\SupplierLog;
use App\Services\Suppliers\HeroSmsCatalogImporter;
use App\Services\Suppliers\SmmCatalogImporter;
use App\Services\Suppliers\SupplierManager;
use App\Services\Suppliers\TextVerifiedCatalogImporter;
use App\Support\SmmPanel;
use App\Support\SmmWhitelist;
use Throwable;

class SupplierOperationsService
{
    public function __construct(
        private SupplierManager $suppliers,
        private SettingsService $settings,
    ) {}

    public function test(string $provider): array
    {
        $started = microtime(true);

        if ($provider === 'manual') {
            return $this->result($provider, 'failed', 'Manual fulfillment has no supplier API to test.');
        }

        $adapter = $this->suppliers->adapter($provider);
        $configured = method_exists($adapter, 'isConfigured') ? $adapter->isConfigured() : true;
        $enabled = (bool) $this->settings->get('supplier.'.$provider.'_enabled', true);

        if (! $configured || ! $enabled) {
            $this->log('connection.test', $provider, 'failed', 'Supplier is not configured or disabled.', null, ['provider' => $provider], $started);

            return $this->result($provider, 'failed', 'Supplier is not configured or disabled.');
        }

        try {
            if ($provider === 'herosms') {
                $catalog = $adapter->catalog();
                $count = count($catalog);
                $ok = $count > 0;
                $this->log('connection.test', $provider, $ok ? 'success' : 'failed', $ok ? 'HeroSMS catalogue request succeeded.' : 'HeroSMS catalogue returned no offers.', null, ['catalog_count' => $count], $started);

                return $this->result($provider, $ok ? 'connected' : 'failed', $ok ? 'HeroSMS API connection verified.' : 'HeroSMS API returned no catalogue offers.', null, null, $count);
            }

            $balance = method_exists($adapter, 'accountBalance') ? $adapter->accountBalance() : null;
            $ok = is_array($balance) && isset($balance['balance']) && is_numeric($balance['balance']);
            $this->log('connection.test', $provider, $ok ? 'success' : 'failed', $ok ? 'Supplier account request succeeded.' : 'Supplier account request did not return a valid balance.', null, ['balance' => $balance], $started);

            return $this->result(
                $provider,
                $ok ? 'connected' : 'failed',
                $ok ? 'Supplier API connection verified.' : 'Supplier account request failed or returned an invalid response.',
                $ok ? (float) $balance['balance'] : null,
                $ok ? strtoupper((string) ($balance['currency'] ?? 'USD')) : null,
                null
            );
        } catch (Throwable $e) {
            $this->log('connection.test', $provider, 'failed', 'Supplier request failed: '.$e->getMessage(), null, [], $started);

            return $this->result($provider, 'failed', 'Supplier request failed.');
        }
    }

    public function sync(string $provider): array
    {
        $started = microtime(true);

        try {
            $result = match ($provider) {
                'boostify237', 'justanotherpanel' => $this->syncSmmPanel($provider),
                'textverified' => $this->syncTextVerified(),
                'herosms' => $this->syncHeroSms(),
                default => ['error' => 'unsupported_supplier'],
            };
        } catch (Throwable $e) {
            $this->log('catalog.sync', $provider, 'failed', 'Supplier sync failed: '.$e->getMessage(), null, [], $started);

            return ['provider' => $provider, 'status' => 'failed', 'message' => 'Supplier sync failed.'];
        }

        $ok = ! isset($result['error']);
        $this->log('catalog.sync', $provider, $ok ? 'success' : 'failed', $ok ? 'Supplier service sync completed.' : (string) ($result['error'] ?? 'Supplier sync failed.'), null, $result, $started);

        return ['provider' => $provider] + $result + ['status' => $ok ? 'success' : 'failed'];
    }

    private function syncSmmPanel(string $panel): array
    {
        if ($panel !== SmmPanel::active()) {
            return $this->syncSecondaryPanel($panel);
        }

        return app(SmmCatalogImporter::class)->syncCurated([
            'brands' => ['instagram', 'tiktok', 'facebook', 'youtube', 'telegram', 'x-twitter', 'whatsapp'],
            'types' => 'Default',
            'markup' => (float) $this->settings->get('pricing.smm_markup_percent', 50),
            'usd_xaf_rate' => 597.85,
            'status' => 'active',
            'per_group' => max(1, (int) $this->settings->get('smm.catalogue_per_group', 2)),
            'approved_ids' => (array) $this->settings->get('smm.approved_service_ids', []),
            'rejected_ids' => (array) $this->settings->get('smm.rejected_service_ids', []),
            'whitelist_only' => (bool) $this->settings->get('smm.whitelist_only', false),
        ]);
    }

    /**
     * Secondary panels never auto-select services: only the IDs the admin approved are imported and
     * repriced, and products whose service disappeared from the panel are archived.
     */
    private function syncSecondaryPanel(string $panel): array
    {
        $importer = SmmPanel::importer($panel);
        $approved = array_values(array_diff(
            SmmWhitelist::normalize($this->settings->get(SmmPanel::settingKey($panel, 'approved_service_ids'), [])),
            SmmWhitelist::normalize($this->settings->get(SmmPanel::settingKey($panel, 'rejected_service_ids'), []))
        ));
        $catalog = SmmPanel::adapter($panel)->catalog();
        if ($catalog === []) {
            return ['error' => 'catalog_unavailable', 'catalog_count' => 0, 'selected' => 0, 'imported' => 0, 'archived' => 0];
        }

        $imported = ['imported' => 0];
        if ($approved !== []) {
            $imported = $importer->import([
                'brands' => ['instagram', 'tiktok', 'facebook', 'youtube', 'telegram', 'x-twitter', 'whatsapp', 'snapchat'],
                'types' => 'Default',
                'service_ids' => $approved,
                'catalog' => $catalog,
                'markup' => (float) $this->settings->get('pricing.smm_markup_percent', 50),
                'usd_xaf_rate' => 597.85,
                'status' => 'active',
                'limit' => 0,
            ]);
        }
        $cleanup = $importer->sync();

        return [
            'catalog_count' => count($catalog),
            'selected' => count($approved),
            'imported' => (int) ($imported['imported'] ?? 0),
            'archived' => (int) ($cleanup['archived'] ?? 0),
        ];
    }

    private function syncTextVerified(): array
    {
        return app(TextVerifiedCatalogImporter::class)->sync([
            'markup' => (float) $this->settings->get('pricing.textverified_markup_percent', 250),
            'markup_overrides' => ['whatsapp' => (float) $this->settings->get('pricing.textverified_whatsapp_markup_percent', 200)],
            'usd_xaf_rate' => 597.85,
            'status' => 'active',
        ]);
    }

    private function syncHeroSms(): array
    {
        return app(HeroSmsCatalogImporter::class)->sync([
            'markup' => (float) $this->settings->get('pricing.herosms_markup_percent', 2300),
            'usd_xaf_rate' => 597.85,
            'status' => 'active',
        ]);
    }

    private function result(string $provider, string $status, string $message, ?float $balance = null, ?string $currency = null, ?int $catalogCount = null): array
    {
        return [
            'provider' => $provider,
            'status' => $status,
            'message' => $message,
            'balance' => $balance,
            'balance_currency' => $currency,
            'catalog_count' => $catalogCount,
            'tested_at' => now()->toDateTimeString(),
        ];
    }

    private function log(string $action, string $provider, string $status, string $message, ?int $httpStatus, array $payload, float $started): void
    {
        SupplierLog::create([
            'supplier' => $provider,
            'adapter' => $provider,
            'action' => $action,
            'endpoint' => $action,
            'request_payload' => ['provider' => $provider],
            'response_payload' => $payload + ['message' => $message],
            'http_status' => $httpStatus,
            'status' => $status === 'failed' ? 'failed' : 'success',
            'error_message' => $status === 'failed' ? $message : null,
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);
    }
}
