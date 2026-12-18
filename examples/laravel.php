<?php

/**
 * Laravel usage example (documentation only - not meant to run standalone).
 *
 * 1. composer require lovra-tech/exchange-rates
 * 2. The service provider and facade auto-register (Laravel auto-discovery).
 * 3. Optionally: php artisan vendor:publish --tag=exchange-rates-config
 */

use Illuminate\Support\Facades\Route;
use LovraTech\ExchangeRates\Client;
use LovraTech\ExchangeRates\Laravel\Facades\ExchangeRates;

// Facade usage anywhere in your app:
Route::get('/prices', function () {
    $usdToEgp = ExchangeRates::rate('EGP');
    $productPriceUsd = 49.99;

    return [
        'price_usd' => $productPriceUsd,
        'price_egp' => round($productPriceUsd * $usdToEgp, 2),
        'rates_updated_at' => ExchangeRates::lastUpdatedAt(),
    ];
});

// Dependency injection - cleaner for controllers and testable:
class InvoiceController
{
    public function __construct(private readonly Client $exchangeRates) {}

    public function show(float $totalUsd): array
    {
        return [
            'total_usd' => $totalUsd,
            'total_sar' => $this->exchangeRates->convertAmount('USD', 'SAR', $totalUsd),
            'total_aed' => $this->exchangeRates->convertAmount('USD', 'AED', $totalUsd),
        ];
    }
}

// .env configuration options:
// LOVRA_EXCHANGE_URL=https://exchange.lovra-tech.com
// LOVRA_EXCHANGE_CACHE_TTL=300
// LOVRA_EXCHANGE_TIMEOUT=10
// LOVRA_EXCHANGE_CACHE_STORE=redis        (optional, defaults to your default store)
// LOVRA_EXCHANGE_LICENSE_KEY=             (future - once Lovra licensing launches)
