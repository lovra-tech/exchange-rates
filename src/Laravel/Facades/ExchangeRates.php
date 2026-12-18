<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array rates(?string $base = null)
 * @method static float rate(string $currency, ?string $base = null)
 * @method static array currency(string $currency, ?string $base = null)
 * @method static array convert(string $from, string $to, float|int $amount)
 * @method static float convertAmount(string $from, string $to, float|int $amount)
 * @method static array status()
 * @method static array enabledCurrencies()
 * @method static string|null lastUpdatedAt()
 *
 * @see \LovraTech\ExchangeRates\Client
 */
final class ExchangeRates extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'lovra-exchange-rates';
    }
}
