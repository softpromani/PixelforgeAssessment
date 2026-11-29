<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Exact integer money arithmetic in nanodollars (1 USD = 1,000,000,000 nanodollars).
 *
 * Avoids all IEEE-754 floating-point drift and preserves full 9-decimal-place
 * precision matching Pixelforge's exact USD decimal strings.
 */
final class Money
{
    public const int NANODOLLARS_PER_DOLLAR = 1_000_000_000;

    public const int NANODOLLARS_PER_CENT = 10_000_000;

    /**
     * Convert a decimal USD string (e.g. "0.169080000" or "25.50") to exact nanodollars.
     */
    public static function usdToNanodollars(string|int $amount): int
    {
        $normalized = trim((string) $amount);

        if (! preg_match('/^(-)?(\d+)(?:\.(\d+))?$/', $normalized, $matches)) {
            throw new InvalidArgumentException("Invalid USD decimal string: {$amount}");
        }

        $negative = ($matches[1] ?? '') === '-';
        $whole = (int) $matches[2];
        $fraction = $matches[3] ?? '';

        if (strlen($fraction) > 9) {
            $fraction = substr($fraction, 0, 9);
        }

        $fractionPadded = str_pad($fraction, 9, '0', STR_PAD_RIGHT);
        $nanodollars = ($whole * self::NANODOLLARS_PER_DOLLAR) + (int) $fractionPadded;

        return $negative ? -$nanodollars : $nanodollars;
    }

    /**
     * Convert a per-1M-tokens USD rate (e.g. "12.50") into nanodollars per single token.
     *
     * Since 1 token at $1.00 / 1M = $0.000001 = 1,000 nanodollars,
     * multiplying the per-1M USD rate by 1,000 yields exact nanodollars per token.
     */
    public static function ratePer1MToNanodollarsPerToken(string $ratePer1M): int
    {
        $rateNano = self::usdToNanodollars($ratePer1M);

        return intdiv($rateNano, 1_000_000);
    }

    /**
     * Calculate exact token cost in nanodollars for a token count and per-1M USD rate.
     */
    public static function tokenCostNanodollars(int $tokenCount, string $ratePer1M): int
    {
        if ($tokenCount <= 0) {
            return 0;
        }

        return $tokenCount * self::ratePer1MToNanodollarsPerToken($ratePer1M);
    }

    /**
     * Apply a percentage markup (e.g. 25%) using exact integer arithmetic (half-up).
     */
    public static function applyMarkup(int $providerNanodollars, int $markupPercent): int
    {
        if ($providerNanodollars <= 0 || $markupPercent === 0) {
            return $providerNanodollars;
        }

        $numerator = $providerNanodollars * (100 + $markupPercent);

        return intdiv($numerator + 50, 100);
    }

    /**
     * Format nanodollars as an exact 9-decimal-place USD string matching GET /v1/usage.
     */
    public static function toExactUsd(int $nanodollars): string
    {
        $sign = $nanodollars < 0 ? '-' : '';
        $abs = abs($nanodollars);
        $whole = intdiv($abs, self::NANODOLLARS_PER_DOLLAR);
        $fraction = $abs % self::NANODOLLARS_PER_DOLLAR;

        return sprintf('%s%d.%09d', $sign, $whole, $fraction);
    }

    /**
     * Format nanodollars for human UI display with at least $minDecimals and up to 9 decimals.
     */
    public static function toDisplayUsd(int $nanodollars, int $minDecimals = 2): string
    {
        $sign = $nanodollars < 0 ? '-$' : '$';
        $exact = self::toExactUsd(abs($nanodollars));
        [$whole, $fraction] = explode('.', $exact);
        $trimmed = rtrim($fraction, '0');

        if (strlen($trimmed) < $minDecimals) {
            $trimmed = str_pad($trimmed, $minDecimals, '0', STR_PAD_RIGHT);
        }

        return $sign.number_format((int) $whole).'.'.$trimmed;
    }
}
