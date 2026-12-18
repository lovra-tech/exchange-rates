<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Laravel;

use LovraTech\ExchangeRates\Client;
use LovraTech\ExchangeRates\Data\IsoCurrencies;
use LovraTech\ExchangeRates\Laravel\Models\Currency;
use RuntimeException;

/**
 * Currency management for sellable products: sync from the Lovra API,
 * manual merchant rates, display customization and local conversion.
 *
 * Key principle: the API is only the rates FEED. Once synced, every
 * conversion and formatting operation uses the local database table,
 * so storefronts work fully offline and manual merchant rates win.
 */
class CurrencyManager
{
    public function __construct(
        protected Client $client,
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | Syncing from the Lovra API
    |--------------------------------------------------------------------------
    */

    /**
     * Sync every auto-update currency in ONE API call.
     *
     * The request is made with the shop default currency as base, so the
     * stored rates are always "1 unit of default currency = rate units of X".
     * Manual currencies (auto_update = false) are never touched.
     *
     * @return array{synced:int, manual_skipped:int, missing:list<string>, base:string}
     */
    public function sync(): array
    {
        $default = Currency::default();

        if ($default === null) {
            throw new RuntimeException(
                'No default currency set. Mark one currency as is_default first.'
            );
        }

        $payload = $this->client->rates($default->code);
        $rates = $payload['rates'] ?? [];

        $synced = 0;
        $manualSkipped = 0;
        $missing = [];
        $now = now();

        foreach (Currency::query()->get() as $currency) {
            if (!$currency->auto_update) {
                $manualSkipped++;
                continue;
            }

            if ($currency->is_default) {
                $currency->forceFill(['rate' => 1.0, 'synced_at' => $now])->save();
                $synced++;
                continue;
            }

            if (!isset($rates[$currency->code])) {
                $missing[] = $currency->code;
                continue;
            }

            $currency->forceFill([
                'rate' => (float) $rates[$currency->code],
                'synced_at' => $now,
            ])->save();
            $synced++;
        }

        return [
            'synced' => $synced,
            'manual_skipped' => $manualSkipped,
            'missing' => $missing,
            'base' => $default->code,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Managing currencies
    |--------------------------------------------------------------------------
    */

    /**
     * Add a currency to the table with ISO defaults and the current live rate.
     * Existing display data is never overwritten on re-adding.
     */
    public function add(string $code, ?string $name = null, ?string $symbol = null, string $locale = 'ar'): Currency
    {
        $code = strtoupper($code);
        $currency = Currency::findByCode($code);

        if ($currency !== null) {
            return $currency;
        }

        $rate = 1.0;
        $default = Currency::default();
        if ($default !== null && $code !== $default->code) {
            $rate = $this->client->rate($code, $default->code);
        }

        // First currency ever added becomes the shop default automatically.
        $becomesDefault = $default === null;

        return Currency::query()->create([
            'code' => $code,
            'name' => $name ?? IsoCurrencies::name($code, $locale) ?? $code,
            'symbol' => $symbol ?? IsoCurrencies::symbol($code),
            'decimals' => IsoCurrencies::decimals($code),
            'rate' => $becomesDefault ? 1.0 : $rate,
            'auto_update' => true,
            'is_enabled' => true,
            'is_default' => $becomesDefault,
            'synced_at' => now(),
        ]);
    }

    /**
     * Mark a currency as the shop default. Its rate becomes 1 and every
     * other stored rate keeps meaning "per 1 unit of this currency" after
     * the next sync. Exactly one default exists at any time.
     */
    public function setDefault(string $code): Currency
    {
        $currency = $this->findOrFail($code);

        Currency::query()->where('is_default', true)->update(['is_default' => false]);
        $currency->forceFill(['is_default' => true, 'rate' => 1.0, 'is_enabled' => true])->save();

        return $currency->refresh();
    }

    /**
     * Set a fixed merchant rate and freeze the currency (disables auto-update).
     * This is the "my own dollar price" feature merchants ask for.
     */
    public function setManualRate(string $code, float $rate): Currency
    {
        if ($rate <= 0) {
            throw new RuntimeException('Manual rate must be a positive number.');
        }

        $currency = $this->findOrFail($code);
        $currency->forceFill(['rate' => $rate, 'auto_update' => false])->save();

        return $currency->refresh();
    }

    /** Re-enable automatic syncing for a currency (takes effect on next sync). */
    public function enableAutoUpdate(string $code): Currency
    {
        $currency = $this->findOrFail($code);
        $currency->forceFill(['auto_update' => true])->save();

        return $currency->refresh();
    }

    public function enable(string $code): Currency
    {
        return $this->setEnabled($code, true);
    }

    public function disable(string $code): Currency
    {
        return $this->setEnabled($code, false);
    }

    /** Update public display data: name, symbol, position, decimals. */
    public function updateDisplay(string $code, array $attributes): Currency
    {
        $currency = $this->findOrFail($code);
        $currency->fill(array_intersect_key($attributes, array_flip([
            'name', 'symbol', 'symbol_position', 'decimals', 'sort_order',
        ])))->save();

        return $currency->refresh();
    }

    /*
    |--------------------------------------------------------------------------
    | Storefront operations - 100% local, never hit the network
    |--------------------------------------------------------------------------
    */

    /** Convert between two currencies using the LOCAL table rates. */
    public function convert(float|int $amount, string $from, string $to): float
    {
        $fromCurrency = $this->findOrFail($from);
        $toCurrency = $this->findOrFail($to);

        return $fromCurrency->convertTo($toCurrency, $amount);
    }

    /** Convert and round to the target currency ISO precision. */
    public function convertExact(float|int $amount, string $from, string $to): float
    {
        return $this->findOrFail($to)->round($this->convert($amount, $from, $to));
    }

    /** Format an amount in a currency for public display. */
    public function format(float|int $amount, string $code): string
    {
        return $this->findOrFail($code)->format($amount);
    }

    /** Convert then format in one call - the common storefront operation. */
    public function convertAndFormat(float|int $amount, string $from, string $to): string
    {
        return $this->format($this->convertExact($amount, $from, $to), $to);
    }

    public function find(string $code): ?Currency
    {
        return Currency::findByCode($code);
    }

    protected function findOrFail(string $code): Currency
    {
        $currency = Currency::findByCode($code);

        if ($currency === null) {
            throw new RuntimeException("Currency [{$code}] is not in the currencies table.");
        }

        return $currency;
    }

    protected function setEnabled(string $code, bool $enabled): Currency
    {
        $currency = $this->findOrFail($code);

        if (!$enabled && $currency->is_default) {
            throw new RuntimeException('The default currency cannot be disabled.');
        }

        $currency->forceFill(['is_enabled' => $enabled])->save();

        return $currency->refresh();
    }
}
