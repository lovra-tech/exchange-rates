<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Support;

/**
 * Pure money formatting: decimals, symbol placement and separators.
 * No framework dependencies - usable in plain PHP and Laravel alike.
 */
final class MoneyFormatter
{
    public const POSITION_BEFORE = 'before';
    public const POSITION_AFTER = 'after';

    /**
     * Format an amount for public display.
     *
     * Examples:
     *   format(2749.5, 2, 'ج.م', 'after')  => "2,749.50 ج.م"
     *   format(2749.5, 2, '$', 'before')   => "$2,749.50"
     *   format(2749.5, 0, null, 'after')   => "2,750"
     */
    public static function format(
        float|int $amount,
        int $decimals = 2,
        ?string $symbol = null,
        string $position = self::POSITION_AFTER,
        string $decimalSeparator = '.',
        string $thousandsSeparator = ',',
    ): string {
        $number = number_format(
            (float) $amount,
            max(0, $decimals),
            $decimalSeparator,
            $thousandsSeparator,
        );

        if ($symbol === null || $symbol === '') {
            return $number;
        }

        return $position === self::POSITION_BEFORE
            ? $symbol . $number
            : $number . ' ' . $symbol;
    }

    /**
     * Round an amount to the currency decimal precision.
     */
    public static function round(float|int $amount, int $decimals = 2): float
    {
        return round((float) $amount, max(0, $decimals));
    }
}
