<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Integer minor-unit money helpers. Never uses binary floating point for amounts.
 */
final class Money
{
    /**
     * Convert a user supplied decimal string (e.g. "1250.50") into integer minor units.
     */
    public static function toMinor(string|int|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        $value = trim((string) $value);

        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $value, $matches)) {
            throw new InvalidArgumentException("Invalid monetary amount [{$value}].");
        }

        $minor = ((int) $matches[2]) * 100 + (int) str_pad($matches[3] ?? '0', 2, '0');

        return $matches[1] === '-' ? -$minor : $minor;
    }

    /**
     * Convert minor units into a plain decimal string suitable for form inputs.
     */
    public static function toDecimal(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);

        return $sign.intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Format minor units for display, e.g. "BDT 12,500.00".
     */
    public static function format(int $minor, ?string $currency = null): string
    {
        $currency ??= (string) setting('company.currency', 'BDT');
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);

        return trim($currency.' '.$sign.number_format(intdiv($minor, 100)).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT));
    }

    /**
     * Compute round_half_up(value * numerator / denominator) with integer arithmetic.
     */
    public static function mulDiv(int $value, int $numerator, int $denominator): int
    {
        if ($denominator === 0) {
            throw new InvalidArgumentException('Denominator cannot be zero.');
        }

        $product = $value * $numerator;
        $negative = ($product < 0) !== ($denominator < 0);
        $product = abs($product);
        $denominator = abs($denominator);

        $quotient = intdiv($product, $denominator);

        if (($product % $denominator) * 2 >= $denominator) {
            $quotient++;
        }

        return $negative ? -$quotient : $quotient;
    }

    /**
     * Apply a basis-point percentage (100 bps = 1%) to an amount.
     */
    public static function percentage(int $amount, int $basisPoints): int
    {
        return self::mulDiv($amount, $basisPoints, 10000);
    }

    /**
     * Convert a percentage string such as "12.5" into basis points.
     */
    public static function percentToBps(string|int|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', trim((string) $value), $matches)) {
            throw new InvalidArgumentException("Invalid percentage [{$value}].");
        }

        return ((int) $matches[1]) * 100 + (int) str_pad($matches[2] ?? '0', 2, '0');
    }

    public static function bpsToPercent(int $bps): string
    {
        return rtrim(rtrim(intdiv($bps, 100).'.'.str_pad((string) ($bps % 100), 2, '0', STR_PAD_LEFT), '0'), '.');
    }
}
