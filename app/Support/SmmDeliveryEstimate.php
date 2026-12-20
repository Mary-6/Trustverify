<?php

namespace App\Support;

use App\Models\Product;

/**
 * Reads the start time and speed that the supplier publishes in the service name,
 * e.g. "[Start Time: 0 - 3 Hrs] [Speed: Up to 5K/D]". These are supplier estimates, not guarantees.
 */
class SmmDeliveryEstimate
{
    public static function forProduct(?Product $product): ?array
    {
        if (! $product || $product->type !== 'smm_service') {
            return null;
        }

        $meta = $product->meta ?? [];
        $source = implode(' ', array_filter([
            (string) ($meta['start_time'] ?? ''),
            (string) ($meta['supplier_service_name'] ?? ''),
            (string) ($meta['service_name'] ?? ''),
            (string) $product->name,
        ]));

        return self::parse($source);
    }

    public static function parse(string $text): ?array
    {
        $start = null;
        if (preg_match('/start\s*time\s*[:\-]?\s*(instant|immediate)/i', $text)) {
            $start = [0, 15];
        } elseif (preg_match('/start\s*time\s*[:\-]?\s*(?:up\s*to\s*)?(\d+(?:\.\d+)?)\s*(?:(?:-|to)\s*(\d+(?:\.\d+)?))?\s*(m(?:in(?:ute)?s?)?|h(?:rs?|ours?)?|d(?:ays?)?)\b/i', $text, $m)) {
            $unit = self::unitMinutes($m[3]);
            $low = (float) $m[1];
            $high = isset($m[2]) && $m[2] !== '' ? (float) $m[2] : null;
            $start = $high === null ? [0, (int) round($low * $unit)] : [(int) round($low * $unit), (int) round($high * $unit)];
        }

        $speed = null;
        if (preg_match('/speed\s*[:\-]?\s*(?:up\s*to\s*)?(\d+(?:\.\d+)?)\s*([km])?\s*\/\s*(?:d|day)\b/i', $text, $m)) {
            $multiplier = match (strtolower($m[2] ?? '')) {
                'k' => 1000,
                'm' => 1000000,
                default => 1,
            };
            $speed = (int) round((float) $m[1] * $multiplier);
        }

        if ($start === null && ! $speed) {
            return null;
        }

        return [
            'start_min_minutes' => $start[0] ?? null,
            'start_max_minutes' => $start[1] ?? null,
            'speed_per_day' => $speed ?: null,
            'start_label' => $start ? self::rangeLabel($start[0], $start[1]) : null,
            'speed_label' => $speed ? 'up to '.number_format($speed).' per day' : null,
        ];
    }

    /** Minutes the supplier needs to deliver $quantity once started, or null when no speed is published. */
    public static function deliveryMinutes(?array $estimate, int $quantity): ?int
    {
        $speed = (int) ($estimate['speed_per_day'] ?? 0);

        return $speed > 0 && $quantity > 0 ? (int) max(1, ceil($quantity / $speed * 1440)) : null;
    }

    public static function summary(?array $estimate, int $quantity): ?string
    {
        if (! $estimate) {
            return null;
        }

        $parts = [];
        if ($estimate['start_label']) {
            $parts[] = 'Starts within '.$estimate['start_label'];
        }
        $delivery = self::deliveryMinutes($estimate, $quantity);
        if ($delivery !== null) {
            $parts[] = 'delivers '.number_format($quantity).' in about '.self::duration($delivery).' once started';
        }

        return $parts ? ucfirst(implode(', ', $parts)).' (supplier estimate, not guaranteed).' : null;
    }

    public static function duration(int $minutes): string
    {
        return match (true) {
            $minutes < 60 => $minutes.' min',
            $minutes < 1440 => self::plural((int) ceil($minutes / 60), 'hour'),
            default => self::plural((int) ceil($minutes / 1440), 'day'),
        };
    }

    private static function rangeLabel(int $low, int $high): string
    {
        if ($high < 60) {
            return $low > 0 ? $low.'–'.$high.' min' : $high.' min';
        }
        if ($high % 1440 === 0 && $low % 1440 === 0) {
            return ($low > 0 ? ($low / 1440).'–' : '').self::plural($high / 1440, 'day');
        }
        $lowHours = round($low / 60, 1);
        $highHours = round($high / 60, 1);

        return ($lowHours > 0 ? rtrim(rtrim(number_format($lowHours, 1), '0'), '.').'–' : '').self::plural($highHours, 'hour');
    }

    private static function plural(float|int $value, string $unit): string
    {
        $text = rtrim(rtrim(number_format((float) $value, 1), '0'), '.');

        return $text.' '.$unit.((float) $value === 1.0 ? '' : 's');
    }

    private static function unitMinutes(string $unit): int
    {
        return match (strtolower($unit[0])) {
            'm' => 1,
            'd' => 1440,
            default => 60,
        };
    }
}
