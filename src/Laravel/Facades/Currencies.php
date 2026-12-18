<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array sync()
 * @method static \LovraTech\ExchangeRates\Laravel\Models\Currency add(string $code, ?string $name = null, ?string $symbol = null, string $locale = 'ar')
 * @method static \LovraTech\ExchangeRates\Laravel\Models\Currency setDefault(string $code)
 * @method static \LovraTech\ExchangeRates\Laravel\Models\Currency setManualRate(string $code, float $rate)
 * @method static \LovraTech\ExchangeRates\Laravel\Models\Currency enableAutoUpdate(string $code)
 * @method static \LovraTech\ExchangeRates\Laravel\Models\Currency enable(string $code)
 * @method static \LovraTech\ExchangeRates\Laravel\Models\Currency disable(string $code)
 * @method static \LovraTech\ExchangeRates\Laravel\Models\Currency updateDisplay(string $code, array $attributes)
 * @method static float convert(float|int $amount, string $from, string $to)
 * @method static float convertExact(float|int $amount, string $from, string $to)
 * @method static string format(float|int $amount, string $code)
 * @method static string convertAndFormat(float|int $amount, string $from, string $to)
 * @method static \LovraTech\ExchangeRates\Laravel\Models\Currency|null find(string $code)
 *
 * @see \LovraTech\ExchangeRates\Laravel\CurrencyManager
 */
final class Currencies extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'lovra-currencies';
    }
}
