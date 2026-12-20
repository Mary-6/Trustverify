<?php

namespace App\Support;

use App\Services\SettingsService;

class DepositFees
{
    public const METHODS = [
        'mtn_momo' => 'MTN Mobile Money',
        'orange_money' => 'Orange Money',
    ];

    public const TYPES = ['fixed', 'percent'];

    /** @return array<string, array{type: string, value: float}> */
    public static function all(): array
    {
        $saved = (array) app(SettingsService::class)->get('payments.fees', []);

        return collect(self::METHODS)->mapWithKeys(function ($label, $method) use ($saved) {
            $row = (array) ($saved[$method] ?? []);
            $type = in_array($row['type'] ?? null, self::TYPES, true) ? $row['type'] : 'percent';

            return [$method => ['type' => $type, 'value' => max(0, (float) ($row['value'] ?? 0))]];
        })->all();
    }

    public static function rule(string $method): array
    {
        return self::all()[$method] ?? ['type' => 'percent', 'value' => 0.0];
    }

    /** Fee is rounded up to a whole XAF because Mobile Money only accepts integer amounts. */
    public static function quote(string $method, int $amount): array
    {
        $rule = self::rule($method);
        $fee = $rule['type'] === 'fixed'
            ? (int) ceil($rule['value'])
            : (int) ceil(round($amount * $rule['value'] / 100, 4));
        $fee = max(0, $fee);

        return [
            'amount' => $amount,
            'fee' => $fee,
            'total' => $amount + $fee,
            'type' => $rule['type'],
            'value' => $rule['value'],
        ];
    }

    public static function describe(array $rule): string
    {
        if ($rule['value'] <= 0) {
            return 'No fee';
        }

        return $rule['type'] === 'fixed'
            ? number_format($rule['value']).' XAF per deposit'
            : rtrim(rtrim(number_format($rule['value'], 2), '0'), '.').'% of the deposit ('.rtrim(rtrim(number_format($rule['value'] * 10, 2), '0'), '.').' XAF per 1,000)';
    }
}
