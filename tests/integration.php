<?php
declare(strict_types=1);

/**
 * Integration test: real Eloquent + SQLite in-memory database.
 * Verifies the currency management module end-to-end without needing Laravel.
 * Run: php tests/integration.php
 */

require __DIR__ . '/../vendor/autoload.php';

// Minimal Laravel-helper shims so the module runs outside a full Laravel app.
if (!function_exists('now')) {
    function now(): Illuminate\Support\Carbon
    {
        return Illuminate\Support\Carbon::now();
    }
}
if (!function_exists('config')) {
    function config(?string $key = null, mixed $default = null): mixed
    {
        return $default;
    }
}

use Illuminate\Database\Capsule\Manager as Capsule;
use LovraTech\ExchangeRates\Client;
use LovraTech\ExchangeRates\Laravel\CurrencyManager;
use LovraTech\ExchangeRates\Laravel\Models\Currency;

$passed = 0;
$failed = 0;

function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        echo "PASS {$name}\n";
        $passed++;
    } catch (Throwable $e) {
        echo "FAIL {$name}: {$e->getMessage()}\n";
        $failed++;
    }
}

function ok(bool $cond, string $msg = 'assertion failed'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

// ---------------------------------------------------------------------------
// Database boot: SQLite in-memory with the same schema as the migration
// ---------------------------------------------------------------------------
$capsule = new Capsule();
$capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$capsule->setAsGlobal();
$capsule->bootEloquent();

Capsule::schema()->create('currencies', function ($table) {
    $table->id();
    $table->string('code', 10)->unique();
    $table->string('name')->nullable();
    $table->string('symbol', 20)->nullable();
    $table->string('symbol_position', 10)->default('after');
    $table->unsignedTinyInteger('decimals')->default(2);
    $table->decimal('rate', 20, 8)->default(1);
    $table->boolean('auto_update')->default(true);
    $table->boolean('is_enabled')->default(true);
    $table->boolean('is_default')->default(false);
    $table->unsignedInteger('sort_order')->default(0);
    $table->timestamp('synced_at')->nullable();
    $table->timestamps();
});

// ---------------------------------------------------------------------------
// Mock API transport: base EGP rates
// ---------------------------------------------------------------------------
$apiRates = ['EGP' => 1.0, 'USD' => 0.01847, 'SAR' => 0.06932, 'KWD' => 0.0057754, 'EUR' => 0.017242];
$transport = static function (string $url) use ($apiRates): array {
    $path = parse_url($url, PHP_URL_PATH);
    if (preg_match('#/rates/([A-Za-z]{3})$#', $path, $m)) {
        $code = strtoupper($m[1]);
        return ['status' => 200, 'body' => json_encode(['success' => true, 'currency' => $code, 'rate' => $apiRates[$code] ?? 0.01]), 'headers' => []];
    }
    if (str_contains($path, '/rates')) {
        return ['status' => 200, 'body' => json_encode(['success' => true, 'base' => 'EGP', 'rates' => $apiRates]), 'headers' => []];
    }
    return ['status' => 404, 'body' => '{}', 'headers' => []];
};

$manager = new CurrencyManager(new Client(cacheTtl: 0, transport: $transport));

// ---------------------------------------------------------------------------
// Tests
// ---------------------------------------------------------------------------
test('first currency added becomes default automatically', function () use ($manager): void {
    $egp = $manager->add('EGP');
    ok($egp->is_default === true, 'first currency must become default');
    ok($egp->rate === 1.0, 'default rate must be 1');
    ok($egp->name === 'جنيه مصري', 'Arabic name not seeded: ' . $egp->name);
    ok($egp->symbol === 'ج.م', 'symbol not seeded');
});

test('adding more currencies pulls live rate with correct ISO decimals', function () use ($manager): void {
    $usd = $manager->add('USD');
    ok(abs($usd->rate - 0.01847) < 0.0000001, 'live rate wrong: ' . $usd->rate);
    ok($usd->is_default === false);
    $kwd = $manager->add('KWD');
    ok($kwd->decimals === 3, 'KWD must have 3 decimals');
    ok($manager->add('JPY')->decimals === 0, 'JPY must be zero-decimal');
    $manager->add('SAR');
});

test('re-adding an existing currency never overwrites merchant data', function () use ($manager): void {
    $manager->updateDisplay('USD', ['symbol' => 'دولار', 'name' => 'دولاري الخاص']);
    $again = $manager->add('USD');
    ok($again->symbol === 'دولار', 'merchant symbol was overwritten');
});

test('sync updates auto currencies in one call and skips manual ones', function () use ($manager): void {
    $manager->setManualRate('USD', 0.02); // merchant fixed dollar price
    $result = $manager->sync();
    ok($result['base'] === 'EGP');
    ok($result['manual_skipped'] === 1, 'manual currency not skipped');
    $usd = Currency::findByCode('USD');
    ok(abs($usd->rate - 0.02) < 0.0000001, 'manual rate was overwritten by sync!');
    $sar = Currency::findByCode('SAR');
    ok(abs($sar->rate - 0.06932) < 0.0000001, 'auto rate not synced');
    ok($sar->synced_at !== null, 'synced_at not stamped');
});

test('sync failure scenario: missing currencies reported not destroyed', function () use ($manager): void {
    $manager->add('EUR');
    Currency::findByCode('EUR')->forceFill(['rate' => 0.999, 'auto_update' => true])->save();
    // remove EUR from the fake API
    Currency::query()->create(['code' => 'XYZ', 'rate' => 5, 'auto_update' => true]);
    $result = $manager->sync();
    ok(in_array('XYZ', $result['missing'], true), 'missing currency not reported');
    ok(abs(Currency::findByCode('XYZ')->rate - 5.0) < 0.0000001, 'rate of missing currency was altered');
});

test('default currency always keeps rate 1 even if forced otherwise', function (): void {
    $egp = Currency::findByCode('EGP');
    $egp->rate = 99;
    $egp->save();
    ok(Currency::findByCode('EGP')->rate === 1.0, 'default rate protection failed');
});

test('conversion uses local table rates including manual overrides', function () use ($manager): void {
    // USD frozen at 0.02 per EGP (=> 1 USD = 50 EGP). SAR auto at 0.06932.
    $egpAmount = $manager->convert(100, 'USD', 'EGP');
    ok(abs($egpAmount - 5000.0) < 0.01, 'manual rate conversion wrong: ' . $egpAmount);
    $sarAmount = $manager->convert(100, 'USD', 'SAR');
    ok(abs($sarAmount - (100 / 0.02 * 0.06932)) < 0.001, 'cross conversion wrong');
});

test('convertExact rounds to target ISO precision', function () use ($manager): void {
    $kwd = $manager->convertExact(100, 'USD', 'KWD');
    ok($kwd === round($kwd, 3), 'KWD must round to 3 decimals');
    $jpy = $manager->convertExact(100, 'USD', 'JPY');
    ok($jpy === round($jpy, 0), 'JPY must round to integer');
});

test('format uses merchant symbol, position and decimals', function () use ($manager): void {
    // USD symbol was customized to "دولار" earlier, position defaults to after
    $out = $manager->format(2749.5, 'USD');
    ok(str_contains($out, '2,749.50') && str_contains($out, 'دولار'), 'custom symbol not used: ' . $out);
    $egpOut = $manager->format(2749.5, 'EGP');
    ok($egpOut === '2,749.50 ج.م', 'EGP format wrong: ' . $egpOut);
});

test('convertAndFormat does the full storefront operation locally', function () use ($manager): void {
    $out = $manager->convertAndFormat(100, 'USD', 'EGP');
    ok(str_contains($out, '5,000') && str_contains($out, 'ج.م'), 'storefront output wrong: ' . $out);
});

test('setDefault switches base and protects single default invariant', function () use ($manager): void {
    $manager->setDefault('USD');
    ok(Currency::findByCode('USD')->is_default === true);
    ok(Currency::findByCode('EGP')->is_default === false, 'old default not cleared');
    ok(Currency::findByCode('USD')->rate === 1.0);
    $manager->setDefault('EGP'); // restore
});

test('default currency cannot be disabled', function () use ($manager): void {
    $threw = false;
    try {
        $manager->disable('EGP');
    } catch (RuntimeException $e) {
        $threw = true;
    }
    ok($threw, 'disabling the default currency must be blocked');
});

test('disable and enable toggle public visibility', function () use ($manager): void {
    $manager->disable('SAR');
    ok(Currency::findByCode('SAR')->is_enabled === false);
    ok(Currency::query()->enabled()->where('code', 'SAR')->count() === 0, 'scopeEnabled broken');
    $manager->enable('SAR');
    ok(Currency::findByCode('SAR')->is_enabled === true);
});

test('enableAutoUpdate unfreezes a manual currency and next sync takes over', function () use ($manager): void {
    $manager->enableAutoUpdate('USD');
    $manager->sync();
    ok(abs(Currency::findByCode('USD')->rate - 0.01847) < 0.0000001, 'unfrozen currency not resynced');
});

test('sync without any default currency throws a clear error', function (): void {
    Currency::query()->update(['is_default' => false]);
    $threw = false;
    try {
        (new CurrencyManager(new Client(cacheTtl: 0, transport: fn () => ['status' => 200, 'body' => '{}', 'headers' => []])))->sync();
    } catch (RuntimeException $e) {
        $threw = str_contains($e->getMessage(), 'default currency');
    }
    ok($threw, 'missing default must throw a clear error');
    Currency::query()->where('code', 'EGP')->update(['is_default' => true]);
});

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
