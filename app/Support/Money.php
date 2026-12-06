<?php

namespace App\Support;

/**
 * Integer minor-unit (cents/paisa) money formatting helper.
 *
 * Monetary values are stored and calculated exclusively in integer minor units
 * to avoid IEEE-754 floating-point rounding bugs in invoices and commissions.
 */
final class Money
{
    public static function format(int $cents, string $currency = 'USD'): string
    {
        $code = strtoupper($currency);
        $symbol = match ($code) {
            'BDT' => '৳',
            'EUR' => '€',
            'GBP' => '£',
            default => '$',
        };

        $negative = $cents < 0;
        $abs = abs($cents);
        $major = intdiv($abs, 100);
        $minor = $abs % 100;

        $formatted = number_format($major).'.'.str_pad((string) $minor, 2, '0', STR_PAD_LEFT);

        return ($negative ? '-' : '').$symbol.$formatted;
    }

    public static function formatWithCode(int $cents, string $currency = 'USD'): string
    {
        return self::format($cents, $currency).' '.strtoupper($currency);
    }

    /**
     * Parse a decimal dollar/taka string (e.g. "49.00") into integer minor units.
     */
    public static function parseToCents(string|int|float $amount): int
    {
        $normalized = preg_replace('/[^0-9.]/', '', (string) $amount) ?? '0';

        if ($normalized === '' || ! is_numeric($normalized)) {
            return 0;
        }

        return max(0, (int) round(((float) $normalized) * 100));
    }
}
