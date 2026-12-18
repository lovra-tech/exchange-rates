# Lovra Tech Exchange Rates — PHP & Laravel Client

The official PHP client for the [Lovra Tech Exchange Rates API](https://exchange.lovra-tech.com) — a centralized currency rates service covering **170+ currencies** (including `BTC`, `XAU`, `XAG`).

- **Zero dependencies** — works in plain PHP 8.2+ with nothing but cURL.
- **Laravel auto-discovery** — service provider, facade and config out of the box.
- **Smart caching built-in** — TTL freshness, `ETag` revalidation (304 = zero bytes), and stale-on-error failover.
- **Any base currency** — read all rates in USD, EGP, EUR or any enabled currency at no extra cost.
- **Future-proof licensing** — optional license key support already wired; no code changes needed when Lovra licensing launches.

---

## Installation

```bash
composer require lovra-tech/exchange-rates
```

Requirements: PHP 8.2+, `ext-curl`, `ext-json`.

---

## Quick start (plain PHP)

```php
use LovraTech\ExchangeRates\Cache\FileCache;
use LovraTech\ExchangeRates\Client;

$client = Client::make([
    'cache'     => new FileCache(),   // zero-config file cache
    'cache_ttl' => 300,               // seconds
]);

// Every rate, USD base (default):
$rates = $client->rates();
echo $rates['rates']['EGP'];   // 54.14...

// Every rate, but expressed in Egyptian pounds:
$egpBased = $client->rates(base: 'EGP');
echo $egpBased['rates']['USD']; // 0.0184... (1 EGP in USD)

// A single rate:
$rate = $client->rate('SAR');        // USD base
$rate = $client->rate('SAR', 'EGP'); // EGP base

// Conversion:
$result = $client->convert('USD', 'EGP', 100);
echo $result['converted_amount'];    // 5414.0

// Or just the number:
$amount = $client->convertAmount('EUR', 'EGP', 250);

// Service health & freshness:
$status = $client->status();
echo $status['status'];              // operational
echo $client->lastUpdatedAt();       // 2026-12-18T15:08:04+02:00 (Cairo time)
echo implode(', ', $client->enabledCurrencies());
```

## Laravel

The package auto-registers. Use the facade or dependency injection:

```php
use LovraTech\ExchangeRates\Laravel\Facades\ExchangeRates;
use LovraTech\ExchangeRates\Client;

// Facade:
$egp = ExchangeRates::rate('EGP');
$total = ExchangeRates::convertAmount('USD', 'SAR', 49.99);

// Dependency injection (recommended - testable):
class InvoiceController
{
    public function __construct(private Client $exchangeRates) {}

    public function show(float $totalUsd)
    {
        return [
            'usd' => $totalUsd,
            'egp' => $this->exchangeRates->convertAmount('USD', 'EGP', $totalUsd),
        ];
    }
}
```

Optional config publish:

```bash
php artisan vendor:publish --tag=exchange-rates-config
```

`.env` options:

```env
LOVRA_EXCHANGE_URL=https://exchange.lovra-tech.com
LOVRA_EXCHANGE_CACHE_TTL=300
LOVRA_EXCHANGE_TIMEOUT=10
LOVRA_EXCHANGE_CACHE_STORE=redis
LOVRA_EXCHANGE_LICENSE_KEY=
```

In Laravel the package uses your framework cache store automatically (Redis, Memcached, file — whatever you already have).

---

## How the caching protects you (and the service)

Every response flows through this pipeline:

1. **Fresh hit** (within `cache_ttl`): zero HTTP traffic — served locally.
2. **Expired**: the client revalidates with `If-None-Match`. If rates haven't changed, the server answers `304` with an **empty body** and the cache refreshes.
3. **Network failure**: if the service is unreachable, the last known good answer is served automatically instead of breaking your checkout page.

The server itself refreshes rates from its upstream provider only a few times per day, so caching aggressively costs you nothing in accuracy.

---

## Error handling

```php
use LovraTech\ExchangeRates\Exceptions\ApiException;
use LovraTech\ExchangeRates\Exceptions\RateLimitException;
use LovraTech\ExchangeRates\Exceptions\ConnectionException;

try {
    $client->rate('XXX');
} catch (RateLimitException $e) {
    // HTTP 429 - slow down
} catch (ApiException $e) {
    // $e->statusCode  e.g. 422
    // $e->errorCode   e.g. "invalid_input"
    // $e->getMessage() human readable message
} catch (ConnectionException $e) {
    // DNS/TLS/timeout - only thrown if no stale cache exists
}
```

## License key (forward compatibility)

Lovra Tech licensing is not enforced yet. When it launches, issued keys will be required — and this package is already prepared:

```php
$client = Client::make(['license_key' => 'your-issued-key']);
```

The key is sent as an `X-License-Key` header with every request. No other change will ever be needed in your code.

## Rates disclaimer

Rates are **reference exchange rates** published for informational use, not guaranteed bank, buy or sell rates. Every API response carries the same disclaimer.

---

## الاستخدام بالعربية (ملخص سريع)

```bash
composer require lovra-tech/exchange-rates
```

```php
use LovraTech\ExchangeRates\Client;

$client = new Client();

$client->rates();                    // كل الأسعار بالدولار
$client->rates(base: 'EGP');         // كل الأسعار بالجنيه
$client->rate('SAR');                // سعر الريال مقابل الدولار
$client->convert('USD', 'EGP', 100); // تحويل 100 دولار للجنيه
$client->status();                   // حالة الخدمة وآخر تحديث
```

في Laravel استخدم `ExchangeRates::rate('EGP')` مباشرة بعد التثبيت — التسجيل تلقائي، والكاش يعمل على نفس مخزن الكاش عندك تلقائيًا.

ملاحظات مهمة:

- التحويل لأي عملة أساس يتم حسابيًا على السيرفر — لا توجد تكلفة إضافية ولا حدود.
- الأسعار تتحدث على السيرفر كل 8 ساعات تقريبًا — فعّل الكاش دائمًا ولا تستعلم مع كل زائر.
- الأسعار مرجعية وليست أسعار بيع أو شراء بنكية.

---

## Testing

```bash
php tests/run.php           # unit tests (offline, mock transport)
php tests/integration.php   # optional: live test against production
```

## License

MIT © [Lovra Tech](https://lovra-tech.com)
