<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Laravel\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LovraTech\ExchangeRates\Support\MoneyFormatter;
use LovraTech\ExchangeRates\Support\RateCalculator;

/**
 * @property int $id
 * @property string $code
 * @property string|null $name
 * @property string|null $symbol
 * @property string $symbol_position
 * @property int $decimals
 * @property float $rate
 * @property bool $auto_update
 * @property bool $is_enabled
 * @property bool $is_default
 * @property int $sort_order
 * @property \Illuminate\Support\Carbon|null $synced_at
 */
class Currency extends Model
{
    protected $fillable = [
        'code', 'name', 'symbol', 'symbol_position', 'decimals',
        'rate', 'auto_update', 'is_enabled', 'is_default', 'sort_order', 'synced_at',
    ];

    protected $casts = [
        'rate' => 'float',
        'decimals' => 'integer',
        'auto_update' => 'boolean',
        'is_enabled' => 'boolean',
        'is_default' => 'boolean',
        'synced_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return config('exchange-rates.currencies_table', 'currencies');
    }

    /**
     * The default currency always has rate 1 by definition - enforced in the
     * mutator itself so the invariant holds even without an event dispatcher.
     */
    public function setRateAttribute(mixed $value): void
    {
        $isDefault = $this->attributes['is_default'] ?? $this->is_default ?? false;
        $this->attributes['rate'] = $isDefault ? 1.0 : (float) $value;
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */
    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true);
    }

    public function scopeAutoUpdate(Builder $query): Builder
    {
        return $query->where('auto_update', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('code');
    }

    /*
    |--------------------------------------------------------------------------
    | Lookups
    |--------------------------------------------------------------------------
    */
    public static function findByCode(string $code): ?static
    {
        return static::query()->where('code', strtoupper($code))->first();
    }

    public static function default(): ?static
    {
        return static::query()->where('is_default', true)->first();
    }

    /*
    |--------------------------------------------------------------------------
    | Money operations (use LOCAL table rates - work offline, respect manual rates)
    |--------------------------------------------------------------------------
    */

    /** Convert an amount expressed in THIS currency into another currency. */
    public function convertTo(Currency $target, float|int $amount): float
    {
        return RateCalculator::convert($amount, $this->rate, $target->rate);
    }

    /** Format an amount of THIS currency for public display. */
    public function format(float|int $amount): string
    {
        return MoneyFormatter::format(
            $amount,
            $this->decimals,
            $this->symbol,
            $this->symbol_position,
        );
    }

    /** Round an amount to this currency's ISO precision. */
    public function round(float|int $amount): float
    {
        return MoneyFormatter::round($amount, $this->decimals);
    }

    /** Display label: symbol if set, otherwise the ISO code. */
    public function displaySymbol(): string
    {
        return $this->symbol ?: $this->code;
    }
}
