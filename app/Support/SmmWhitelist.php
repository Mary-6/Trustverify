<?php

namespace App\Support;

use App\Services\SettingsService;

class JapWhitelist
{
    public static function enabled(): bool
    {
        return (bool) app(SettingsService::class)->get('jap.whitelist_only', false);
    }

    public static function ids(): array
    {
        return self::normalize(app(SettingsService::class)->get('jap.approved_service_ids', []));
    }

    public static function rejected(): array
    {
        return self::normalize(app(SettingsService::class)->get('jap.rejected_service_ids', []));
    }

    public static function normalize(mixed $ids): array
    {
        if (is_string($ids)) {
            $ids = preg_split('/[\s,;]+/', $ids) ?: [];
        }

        return array_values(array_unique(array_filter(
            array_map(fn ($id) => trim((string) $id), (array) $ids),
            fn (string $id) => $id !== ''
        )));
    }
}
