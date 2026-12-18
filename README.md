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

## Currency management module (for sellable products)

> Built for multi-currency products: stores, platforms, restaurant and pharmacy systems.
> The merchant picks a default currency, freezes custom rates when needed, and
> customizes how every currency looks to their customers — all from one table.

The API is the rates **feed**; this module is the merchant-facing **currency system**.
Once synced, every conversion and price display runs 100% locally from your database —
the storefront never waits on the network and never breaks if the API is unreachable.

### Setup

```bash
php artisan vendor:publish --tag=exchange-rates-migrations
php artisan migrate
```

The table name is configurable (`currencies` by default) via `currencies_table` in the config — change it **before** migrating if your product already uses another name.

### The table

| Column | Purpose |
|---|---|
| `code` | ISO 4217 code — fixed, links to the API |
| `name` / `symbol` | Editable display data ("دولار أمريكي", "ج.م", "$") |
| `symbol_position` | `before` ($100) or `after` (100 ج.م) |
| `decimals` | ISO precision — 0 for JPY, 3 for KWD, 2 for most |
| `rate` | 1 unit of the **default** currency expressed in this one |
| `auto_update` | `true` = synced from API · `false` = merchant's frozen manual rate |
| `is_enabled` | Visible to customers |
| `is_default` | The shop main currency — exactly one |
| `synced_at` | Last successful sync stamp |

### Usage

```php
use LovraTech\ExchangeRates\Laravel\Facades\Currencies;

// First currency added becomes the shop default automatically:
Currencies::add('EGP');   // seeded with Arabic name, symbol and ISO precision
Currencies::add('USD');   // live rate pulled once, relative to EGP
Currencies::add('SAR');

// The merchant freezes their own dollar price (very common need):
Currencies::setManualRate('USD', 0.02);   // "1 USD = 50 of my currency", never auto-updated again
Currencies::enableAutoUpdate('USD');      // unfreeze later if wanted

// Customize how currencies look to customers:
Currencies::updateDisplay('USD', ['symbol' => '$', 'symbol_position' => 'before']);

// Storefront operations — pure local DB math, zero network:
Currencies::convert(100, 'USD', 'EGP');           // uses the MANUAL rate when frozen
Currencies::convertExact(100, 'USD', 'KWD');      // rounded to 3 decimals automatically
Currencies::format(2749.5, 'EGP');                // "2,749.50 ج.م"
Currencies::convertAndFormat(100, 'USD', 'EGP');  // "5,000.00 ج.م"
```

### Automatic syncing

One command syncs **all** auto-update currencies in **one** API request:

```bash
php artisan exchange-rates:sync
```

Schedule it in `routes/console.php` (or `app/Console/Kernel.php`) using the Laravel scheduler you already run — no extra cron entry needed:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('exchange-rates:sync')->everyFifteenMinutes();
```

What sync guarantees:

- Rates are fetched with the shop **default currency as base** — stored rates are always "per 1 unit of my currency".
- Manual currencies (`auto_update = false`) are **never touched**.
- If the API is down or a currency is missing, stored rates are kept and reported — the shop never loses prices.
- The default currency is always locked at rate `1.0` (enforced in the model itself).

### Managing from the console

```bash
php artisan exchange-rates:currencies              # table of everything: rates, modes, last sync
php artisan exchange-rates:currencies add AED      # pull live rate + ISO defaults
php artisan exchange-rates:currencies add USD --name="دولار جمركي" --symbol="$$"
php artisan exchange-rates:currencies remove AED
```

### Edge cases handled for you

- First currency added becomes default automatically — no empty-system state.
- The default currency cannot be disabled or removed, and its rate is always 1.
- ISO 4217 decimal precision is built in: JPY formats with no decimals, KWD with three.
- Re-adding a currency never overwrites merchant-customized names or symbols.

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

### نظام إدارة العملات (للمنتجات المباعة)

موديول اختياري للمتاجر والمنصات — جدول عملات + تزامن تلقائي + أسعار يدوية + تخصيص العرض:

```bash
php artisan vendor:publish --tag=exchange-rates-migrations
php artisan migrate
```

```php
use LovraTech\ExchangeRates\Laravel\Facades\Currencies;

Currencies::add('EGP');                  // أول عملة تصبح الافتراضية تلقائيًا
Currencies::add('USD');                  // يجلب السعر الحي مرة واحدة
Currencies::setManualRate('USD', 0.02);  // تثبيت سعر الدولار يدويًا — لا يتحدث تلقائيًا أبدًا
Currencies::updateDisplay('EGP', ['symbol' => 'جنيه']);  // تخصيص ما يراه الجمهور

// كل عمليات الواجهة محلية 100% من الجدول — بدون أي اتصال بالشبكة:
Currencies::convert(100, 'USD', 'EGP');
Currencies::format(2749.5, 'EGP');           // "2,749.50 ج.م"
Currencies::convertAndFormat(100, 'USD', 'EGP');
```

والتزامن التلقائي بأمر واحد يحدث كل العملات في طلب واحد (العملات اليدوية لا تُمس):

```php
Schedule::command('exchange-rates:sync')->everyFifteenMinutes();
```

التفاصيل الكاملة في قسم "Currency management module" أعلاه.

ملاحظات مهمة:

- التحويل لأي عملة أساس يتم حسابيًا على السيرفر — لا توجد تكلفة إضافية ولا حدود.
- الأسعار تتحدث على السيرفر كل 8 ساعات تقريبًا — فعّل الكاش دائمًا ولا تستعلم مع كل زائر.
- الأسعار مرجعية وليست أسعار بيع أو شراء بنكية.

---

## Testing

```bash
php tests/run.php           # unit tests (offline, mock transport)
php tests/integration.php   # currency module tests (real Eloquent + SQLite in-memory)
php tests/live.php          # optional: live test against production
```

## License

MIT © [Lovra Tech](https://lovra-tech.com)
