<?php
declare(strict_types=1);

/**
 * Plain PHP usage - works in ANY PHP 8.2+ project (no Laravel needed).
 *
 * composer require lovra-tech/exchange-rates
 */

require __DIR__ . '/../vendor/autoload.php';

use LovraTech\ExchangeRates\Cache\FileCache;
use LovraTech\ExchangeRates\Client;
use LovraTech\ExchangeRates\Exceptions\ApiException;
use LovraTech\ExchangeRates\Exceptions\ConnectionException;
use LovraTech\ExchangeRates\Exceptions\RateLimitException;

// Simplest possible client (no caching):
$client = new Client();

// Recommended production setup - file cache with 5 minute freshness:
$client = Client::make([
    'cache'      => new FileCache(),          // stores in system temp dir
    'cache_ttl'  => 300,                      // seconds
    'timeout'    => 10,
    // 'license_key' => env or config value once Lovra licensing is live
]);

try {
    // 1. All rates in USD (default base):
    $rates = $client->rates();
    echo "USD/EGP: {$rates['rates']['EGP']}\n";

    // 2. All rates expressed in Egyptian pounds instead:
    $egpBased = $client->rates(base: 'EGP');
    echo "1 EGP = {$egpBased['rates']['USD']} USD\n";

    // 3. A single rate:
    echo "SAR rate: " . $client->rate('SAR') . "\n";

    // 4. Conversion:
    $conversion = $client->convert('USD', 'EGP', 250);
    echo "250 USD = {$conversion['converted_amount']} EGP\n";

    // 5. Or just the number:
    echo "100 EUR = " . $client->convertAmount('EUR', 'EGP', 100) . " EGP\n";

    // 6. Service health:
    $status = $client->status();
    echo "Service: {$status['status']}, last sync: {$status['last_success_at']}\n";
} catch (RateLimitException $e) {
    // You exceeded the per-minute limit - back off and retry.
    echo "Slow down: {$e->getMessage()}\n";
} catch (ApiException $e) {
    // The service answered with an error (bad currency, invalid amount...).
    echo "API error [{$e->errorCode}]: {$e->getMessage()}\n";
} catch (ConnectionException $e) {
    // Network-level failure. With caching enabled you rarely see this,
    // because stale cached data is served automatically during outages.
    echo "Connection failed: {$e->getMessage()}\n";
}
