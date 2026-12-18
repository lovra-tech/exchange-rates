<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Support;

use InvalidArgumentException;

/**
 * Pure conversion math between currencies whose rates are expressed
 * relative to the same base currency (e.g. the shop default currency).
 *
 * rate(X) means: 1 unit of the base currency = rate(X) units of X.
 */
final class RateCalculator
{
    /**
     * Convert an amount between two currencies using their rates
     * relative to a shared base.
     *
     * Example: base = EGP, rate(USD) = 0.0185, rate(EUR) = 0.0159
     * convert(100 USD -> EUR) = 100 / 0.0185 * 0.0159
     */
    public static function convert(float|int $amount, float $fromRate, float $toRate): float
    {
        if ($fromRate <= 0.0) {
            throw new InvalidArgumentException('The source currency rate must be a positive number.');
        }

        return (float) $amount / $fromRate * $toRate;
    }

    /**
     * Inverse of a rate (1 unit of X expressed in the base currency).
     */
    public static function inverse(float $rate): float
    {
        if ($rate <= 0.0) {
            throw new InvalidArgumentException('The rate must be a positive number.');
        }

        return 1.0 / $rate;
    }
}
