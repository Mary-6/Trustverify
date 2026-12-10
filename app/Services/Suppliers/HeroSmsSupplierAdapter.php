<?php

namespace App\Services\Suppliers;

use App\Models\Order;
use App\Models\Product;
use App\Models\SupplierLog;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Http;

class HeroSmsSupplierAdapter implements SupplierAdapter, CancelsVerification
{
    public function name(): string
    {
        return 'herosms';
    }

    public function supports(Product $product): bool
    {
        $forHeroSms = ($product->supplier === 'herosms' || $product->supplier_adapter === 'herosms')
            && $product->type === 'virtual_number';

        return $forHeroSms && $this->isConfigured();
    }

    public function isConfigured(): bool
    {
        return filter_var(config('herosms.enabled'), FILTER_VALIDATE_BOOLEAN)
            && ! empty($this->apiKey())
            && ! empty($this->baseUrl())
            && $this->settingEnabled('herosms');
    }

    public function accountBalance(): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $response = Http::timeout($this->timeout())
            ->withHeaders([
                'Accept' => 'application/json',
                'User-Agent' => 'TrustVerifySMS/1.0 (+https://trustverifysms.com)',
            ])
            ->get($this->handlerUrl(), [
                'action' => 'getBalance',
                'api_key' => (string) $this->apiKey(),
            ]);

        if (! $response->successful()) {
            return null;
        }

        $payload = $response->json();
        if (is_array($payload)) {
            $balance = $payload['balance'] ?? $payload['amount'] ?? $payload['ACCESS_BALANCE'] ?? null;
            if (is_numeric($balance)) {
                return [
                    'balance' => (float) $balance,
                    'currency' => strtoupper((string) ($payload['currency'] ?? 'USD')),
                ];
            }
        }

        $body = trim($response->body());
        if (preg_match('/ACCESS_BALANCE\s*:\s*([0-9]+(?:\.[0-9]+)?)/i', $body, $matches) || is_numeric($body)) {
            $amount = $matches[1] ?? $body;

            return ['balance' => (float) $amount, 'currency' => 'USD'];
        }

        return null;
    }

    public function placeOrder(Order $order): SupplierResult
    {
        if ((int) $order->quantity !== 1) {
            return SupplierResult::failed('HeroSMS adapter supports one number per order.', true);
        }

        $product = $order->product;
        $config = $this->productConfig($product);
        $service = $config['service'] ?? $config['service_name'] ?? $product?->supplier_product_id ?? $order->payload['service'] ?? null;
        $country = $config['country_id'] ?? $config['country'] ?? $this->orderCountry($order);

        if (! $service || ! $country) {
            return SupplierResult::failed('HeroSMS service and country mapping are required for this product.', true);
        }

        if ($this->isAllCountryProduct($product) && ! in_array((string) $country, $this->allowedCountries($product), true)) {
            return SupplierResult::failed('HeroSMS country is not available for this product.', true);
        }

        $payload = array_filter([
            'service' => (string) $service,
            'country' => (string) $country,
            'amount' => 1,
            'verificationType' => 'sms',
            'maxPrice' => isset($config['max_price']) && is_numeric($config['max_price']) ? (float) $config['max_price'] : null,
        ], fn ($value) => $value !== null);

        $response = $this->request('POST', '/activations', $payload, [], $order->id, 'activation.create');
        if (! $response->successful()) {
            return SupplierResult::failed('HeroSMS activation request failed.', $response->clientError(), ['http_status' => $response->status()]);
        }

        $data = $response->json() ?? [];
        $activation = null;

        if (isset($data['data']) && is_array($data['data'])) {
            $activation = isset($data['data']['id']) || isset($data['data']['activationId']) ? $data['data'] : ($data['data'][0] ?? null);
        } elseif (isset($data['id']) || isset($data['activationId'])) {
            $activation = $data;
        }

        if (is_array($activation)) {
            $activation['id'] ??= $activation['activationId'] ?? null;
            $activation['phone'] ??= $activation['phoneNumber'] ?? null;
            $activation['expiredAt'] ??= $activation['activationEndTime'] ?? null;
        }

        if (! is_array($activation) || empty($activation['id'])) {
            return SupplierResult::failed('HeroSMS activation response did not include an activation id.', false);
        }

        return SupplierResult::success((string) $activation['id'], [
            'status' => 'processing',
            'supplier_status' => $activation['status'] ?? null,
            'state' => $activation['status'] ?? 'WAIT',
            'delivery' => $this->delivery($activation, $service, $country),
        ], 'HeroSMS activation created.');
    }

    public function orderStatus(Order $order): SupplierResult
    {
        if (! $order->supplier_reference) {
            return SupplierResult::unavailable('HeroSMS supplier reference is missing.');
        }

        $response = $this->request('GET', '/activations/'.rawurlencode($order->supplier_reference).'/otp/last', [], [], $order->id, 'activation.otp_last');

        if ($response->status() === 404 || $response->status() === 400) {
            $title = (string) (($response->json() ?? [])['title'] ?? '');
            if (str_contains(strtoupper((string) $title), 'NOT_ACTIVE')) {
                return SupplierResult::success($order->supplier_reference, [
                    'status' => 'cancelled',
                    'supplier_status' => $title,
                    'state' => $title,
                ], 'HeroSMS activation is no longer active.');
            }

            return SupplierResult::success($order->supplier_reference, [
                'status' => 'processing',
                'supplier_status' => 'WAITING_SMS',
                'state' => 'WAITING_SMS',
            ], 'HeroSMS is waiting for SMS.');
        }

        if (! $response->successful()) {
            return SupplierResult::failed('HeroSMS status request failed.', false, ['http_status' => $response->status()]);
        }

        $payload = $response->json() ?? [];
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $smsCode = $data['smsCode'] ?? null;
        $smsText = $data['smsText'] ?? null;

        if (! $smsCode && $smsText && preg_match('/\b\d{4,8}\b/', (string) $smsText, $matches)) {
            $smsCode = $matches[0];
        }

        if (! $smsCode && ! $smsText) {
            return SupplierResult::success($order->supplier_reference, [
                'status' => 'processing',
                'supplier_status' => 'WAITING_SMS',
                'state' => 'WAITING_SMS',
            ], 'HeroSMS is waiting for SMS.');
        }

        $finish = $this->request('POST', '/activations/'.rawurlencode($order->supplier_reference).'/finish', [], [], $order->id, 'activation.finish');
        $finishPayload = $finish->json() ?? [];
        $finishStatus = $finishPayload['data']['status'] ?? $finishPayload['status'] ?? null;

        return SupplierResult::success($order->supplier_reference, [
            'status' => 'completed',
            'supplier_status' => 'SMS_RECEIVED',
            'state' => 'SMS_RECEIVED',
            'delivery' => array_filter([
                'sms_code' => $smsCode,
                'sms_text' => $smsText,
                'sms_content' => $smsText,
                'phone_from' => $data['phoneFrom'] ?? $data['from'] ?? null,
                'finish_status' => $finishStatus,
            ], fn ($value) => $value !== null && $value !== ''),
        ], 'HeroSMS SMS received.');
    }

    public function cancelVerification(Order $order): bool
    {
        if (! $order->supplier_reference || ! $this->isConfigured()) {
            return false;
        }

        $response = Http::timeout($this->timeout())
            ->withHeaders(['User-Agent' => 'TrustVerifySMS/1.0 (+https://trustverifysms.com)'])
            ->get($this->handlerUrl(), [
                'action' => 'setStatus',
                'id' => (string) $order->supplier_reference,
                'status' => 8,
                'api_key' => (string) $this->apiKey(),
            ]);

        $body = trim($response->body());

        SupplierLog::create([
            'order_id' => $order->id,
            'supplier' => $this->name(),
            'adapter' => $this->name(),
            'action' => 'activation.cancel',
            'endpoint' => 'handler_api.php?action=setStatus',
            'request_payload' => ['id' => (string) $order->supplier_reference, 'status' => 8],
            'response_payload' => ['raw' => substr($body, 0, 1000)],
            'http_status' => $response->status(),
            'status' => $response->successful() ? 'success' : 'failed',
            'error_message' => $response->successful() ? null : substr($body, 0, 1000),
        ]);

        return $response->successful() && str_contains(strtoupper($body), 'ACCESS_CANCEL');
    }

    public function catalog(): array
    {
        try {
            $response = $this->request('GET', '/activations/offers/sms', [], [], null, 'catalog');
        } catch (\Throwable) {
            return [];
        }

        if (! $response->successful()) {
            return [];
        }

        return $this->normalizeOffers($response->json() ?? []);
    }

    public function serviceCatalog(): array
    {
        $payload = $this->handlerGet('getServicesList');
        $data = $payload['data'] ?? $payload['services'] ?? $payload;
        $services = [];

        foreach ((array) $data as $service) {
            if (! is_array($service) || ! isset($service['code'])) {
                continue;
            }

            $services[(string) $service['code']] = (string) ($service['name'] ?? $service['code']);
        }

        return $services;
    }

    public function countryCatalog(): array
    {
        $payload = $this->handlerGet('getCountries');
        $data = $payload['data'] ?? $payload['countries'] ?? $payload;
        $countries = [];

        foreach ((array) $data as $country) {
            if (! is_array($country) || ! isset($country['id'])) {
                continue;
            }

            $name = $country['eng'] ?? $country['name'] ?? null;
            if (! $name) {
                continue;
            }

            $countries[(string) $country['id']] = [
                'id' => (int) $country['id'],
                'name' => (string) $name,
                'visible' => array_key_exists('visible', $country) ? (bool) $country['visible'] : true,
            ];
        }

        return $countries;
    }

    private function handlerGet(string $action): array
    {
        $response = Http::timeout($this->timeout())
            ->withHeaders([
                'Accept' => 'application/json',
                'User-Agent' => 'TrustVerifySMS/1.0 (+https://trustverifysms.com)',
            ])
            ->get($this->handlerUrl(), [
                'action' => $action,
                'api_key' => (string) $this->apiKey(),
            ]);

        if (! $response->successful()) {
            return [];
        }

        $payload = $response->json();

        return is_array($payload) ? $payload : [];
    }

    private function handlerUrl(): string
    {
        $value = $this->setting('handler_url') ?: config('herosms.handler_url');

        return rtrim((string) $value, '/');
    }

    private function normalizeOffers(array $payload): array
    {
        $data = $payload['data'] ?? $payload;
        if (! is_array($data)) {
            return [];
        }

        $offers = [];

        foreach ($data as $service => $countries) {
            if (! is_string($service) || ! is_array($countries) || array_is_list($countries)) {
                continue;
            }

            foreach ($countries as $country => $offer) {
                if (! is_array($offer)) {
                    continue;
                }

                $offers[] = $this->offerSummary($service, (string) $country, $offer);
            }
        }

        foreach ($data as $offer) {
            if (! is_array($offer) || array_is_list($offer)) {
                continue;
            }

            $service = $offer['service'] ?? $offer['serviceCode'] ?? $offer['service_id'] ?? null;
            $country = $offer['country'] ?? $offer['countryId'] ?? $offer['country_id'] ?? null;
            if ($service && $country) {
                $offers[] = $this->offerSummary((string) $service, (string) $country, $offer);
            }
        }

        return $offers;
    }

    private function offerSummary(string $service, string $country, array $offer): array
    {
        return [
            'service' => $service,
            'country' => $country,
            'price' => $offer['prices']['default'] ?? $offer['price'] ?? $offer['cost'] ?? null,
            'prices' => $offer['prices'] ?? [],
            'counts' => $offer['counts'] ?? [],
            'currency' => $offer['currency'] ?? null,
            'country_phone_code' => $offer['countryPhoneCode'] ?? null,
            'raw' => $offer,
        ];
    }

    private function request(string $method, string $endpoint, array $payload = [], array $query = [], ?int $orderId = null, string $action = 'request')
    {
        $started = microtime(true);
        $url = $this->url($endpoint);
        $response = Http::withHeaders([
                'Authorization' => 'ApiKey '.(string) $this->apiKey(),
                'Accept' => 'application/json',
            ])
            ->timeout($this->timeout())
            ->send($method, $url, $method === 'GET' ? ['query' => $query] : ['json' => $payload]);

        SupplierLog::create([
            'order_id' => $orderId,
            'supplier' => $this->name(),
            'adapter' => $this->name(),
            'action' => $action,
            'endpoint' => $endpoint,
            'request_payload' => $payload + $query,
            'response_payload' => $this->responsePayload($response, $endpoint),
            'http_status' => $response->status(),
            'status' => $response->successful() ? 'success' : 'failed',
            'error_message' => $response->successful() ? null : substr($response->body(), 0, 1000),
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);

        return $response;
    }

    private function responsePayload($response, string $endpoint): array
    {
        $json = $response->json();

        if (is_array($json) && str_contains($endpoint, 'offers')) {
            $data = $json['data'] ?? null;

            return [
                'truncated' => true,
                'data_count' => is_array($data) ? count($data) : null,
                'keys' => array_slice(array_keys($json), 0, 20),
            ];
        }

        return is_array($json) ? $json : ['raw' => substr($response->body(), 0, 4000)];
    }

    private function setting(string $key, mixed $default = null): mixed
    {
        return app(SettingsService::class)->get('supplier.herosms.'.$key, $default);
    }

    private function apiKey(): ?string
    {
        $value = $this->setting('api_key');
        if ($value !== null && $value !== '') {
            return (string) $value;
        }

        $fallback = config('herosms.api_key');

        return $fallback !== null && $fallback !== '' ? (string) $fallback : null;
    }

    private function baseUrl(): string
    {
        $value = $this->setting('base_url') ?: config('herosms.base_url');

        return rtrim((string) $value, '/');
    }

    private function timeout(): int
    {
        return max(5, min(120, (int) ($this->setting('timeout') ?: config('herosms.timeout', 30))));
    }

    private function settingEnabled(string $provider, bool $default = true): bool
    {
        return (bool) app(SettingsService::class)->get('supplier.'.$provider.'_enabled', $default);
    }

    private function url(string $endpoint): string
    {
        if (str_starts_with($endpoint, 'http://') || str_starts_with($endpoint, 'https://')) {
            return $endpoint;
        }

        return $this->baseUrl().'/'.ltrim($endpoint, '/');
    }

    private function orderCountry(Order $order): ?string
    {
        $payload = $order->payload ?? [];
        $country = $payload['verification']['country'] ?? $payload['country'] ?? $payload['country_code'] ?? null;

        return $country === null || $country === '' ? null : (string) $country;
    }

    private function isAllCountryProduct(?Product $product): bool
    {
        $meta = $product?->meta ?? [];

        return ($meta['country_scope'] ?? null) === 'all' || (isset($meta['countries']) && is_array($meta['countries']));
    }

    private function allowedCountries(?Product $product): array
    {
        $meta = $product?->meta ?? [];
        $countries = $meta['countries'] ?? $meta['country_codes'] ?? [];

        if ($countries === [] ) {
            return [];
        }

        if (array_is_list($countries)) {
            return array_values(array_unique(array_map('strval', $countries)));
        }

        return array_values(array_unique(array_map('strval', array_keys($countries))));
    }

    private function productConfig(?Product $product): array
    {
        $meta = $product?->meta ?? [];

        return $meta['herosms'] ?? $meta;
    }

    private function delivery(array $activation, mixed $service, mixed $country): array
    {
        $phone = $activation['phone'] ?? null;
        $phone = $phone === null || $phone === '' ? null : '+'.ltrim((string) $phone, '+');
        $expiresAt = $activation['expiredAt'] ?? $activation['expirationDate'] ?? null;

        return array_filter([
            'number' => $phone,
            'phone_number' => $phone,
            'ends_at' => $expiresAt,
            'activation_id' => $activation['id'] ?? null,
            'service' => $service,
            'country_id' => $country,
            'expired_at' => $expiresAt,
            'activation_cost' => $activation['activationCost'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    }
}
