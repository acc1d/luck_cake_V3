<?php

namespace App\Support;

final class TaxCalculator
{
    /**
     * Convert an already rounded two-decimal monetary amount to integer cents.
     *
     * Subtotals are rounded to two decimals before they reach this helper, so
     * formatting them here produces a stable decimal representation without
     * carrying binary floating-point noise into tax aggregation.
     */
    public static function toCents(string|int|float $amount): int
    {
        $normalized = number_format((float) $amount, 2, '.', '');
        $negative = str_starts_with($normalized, '-');
        $normalized = ltrim($normalized, '-');

        [$whole, $fraction] = explode('.', $normalized, 2);
        $cents = ((int) $whole * 100) + (int) $fraction;

        return $negative ? -$cents : $cents;
    }

    /**
     * Non-Luxury Good tax is subtotal x 11/12 x 12%, exactly equal to 11%.
     *
     * Work in integer cents and use half-up rounding so a half-cent is rounded
     * up consistently on every platform (for example, 150 cents x 11% = 16.5
     * cents, which becomes 17 cents).
     */
    public static function nonLuxuryTaxCents(int $taxableCents): int
    {
        $taxCents = intdiv((abs($taxableCents) * 11) + 50, 100);

        return $taxableCents < 0 ? -$taxCents : $taxCents;
    }

    /** Format integer cents as a DECIMAL(15,2)-compatible string. */
    public static function formatCents(int $cents): string
    {
        $negative = $cents < 0;
        $absolute = abs($cents);
        $formatted = intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);

        return $negative ? '-'.$formatted : $formatted;
    }
}
