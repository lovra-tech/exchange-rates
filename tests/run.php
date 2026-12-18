<?php
declare(strict_types=1);

/**
 * Zero-dependency unit tests using a mock transport.
 * Run: php tests/run.php
 */

require __DIR__ . '/../src/Cache/CacheInterface.php';
require __DIR__ . '/../src/Cache/FileCache.php';
require __DIR__ . '/../src/Exceptions/ExchangeRatesException.php';
require __DIR__ . '/../src/Exceptions/ApiException.php';
require __DIR__ . '/../src/Exceptions/RateLimitException.php';
require __DIR__ . '/../src/Exceptions/ConnectionException.php';
require __DIR__ . '/../src/Client.php';

use LovraTech\ExchangeRates\Cache\FileCache;
use LovraTech\ExchangeRates\Client;
use LovraTech\ExchangeRates\Exceptions\ApiException;
use LovraTech\ExchangeRates\Exceptions\RateLimitException;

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

function mockTransport(array $responses, ?array &$calls = null): callable
{
    $calls = [];
    return static function (string $url, array $headers, int $timeout) use (&$responses, &$calls): array {
        $calls[] = ['url' => $url, 'headers' => $headers];
        $key = parse_url($url, PHP_URL_PATH) . '?' . (parse_url($url, PHP_URL_QUERY) ?? '');
        foreach ($responses as $pattern => $response) {
            if (str_contains($key, $pattern)) {
                return $response;
            }
        }
        return ['status' => 404, 'body' => json_encode(['success' => false, 'error' => 'not_found', 'message' => 'Not found.']), 'headers' => []];
    };
}

$ratesPayload = json_encode([
    'success' => true,
    'base' => 'USD',
    'updated_at' => '2026-12-18T12:00:00+02:00',
    'provider' => 'APILayer',
    'rates' => ['USD' => 1, 'EGP' => 54.14, 'EUR' => 0.93],
    'disclaimer' => 'Rates are reference exchange rates.',
]);

test('rates() returns decoded payload with rates', function () use ($ratesPayload): void {
    $client = new Client(transport: mockTransport(['/rates' => ['status' => 200, 'body' => $ratesPayload, 'headers' => []]]));
    $data = $client->rates();
    ok($data['success'] === true);
    ok(count($data['rates']) === 3);
});

test('rates(base) uppercases and forwards the base param', function () use ($ratesPayload): void {
    $calls = [];
    $client = new Client(transport: mockTransport(['/rates' => ['status' => 200, 'body' => $ratesPayload, 'headers' => []]], $calls));
    $client->rates('egp');
    ok(str_contains($calls[0]['url'], 'base=EGP'), 'base param missing or not uppercased');
});

test('rate() extracts single float rate', function (): void {
    $payload = json_encode(['success' => true, 'base' => 'USD', 'currency' => 'EGP', 'rate' => 54.14, 'updated_at' => 'x', 'provider' => 'x', 'disclaimer' => 'x']);
    $client = new Client(transport: mockTransport(['/rates/EGP' => ['status' => 200, 'body' => $payload, 'headers' => []]]));
    ok(abs($client->rate('egp') - 54.14) < 0.0001, 'rate mismatch');
});

test('convert() passes all params and parses amount', function (): void {
    $calls = [];
    $payload = json_encode(['success' => true, 'from' => 'USD', 'to' => 'EGP', 'amount' => 100, 'rate' => 54.14, 'converted_amount' => 5414.0, 'updated_at' => 'x', 'disclaimer' => 'x']);
    $client = new Client(transport: mockTransport(['/convert' => ['status' => 200, 'body' => $payload, 'headers' => []]], $calls));
    $result = $client->convert('usd', 'egp', 100);
    ok(abs($result['converted_amount'] - 5414.0) < 0.01);
    ok(str_contains($calls[0]['url'], 'from=USD') && str_contains($calls[0]['url'], 'to=EGP'), 'convert params wrong');
});

test('API error payload throws ApiException with message and code', function (): void {
    $payload = json_encode(['success' => false, 'error' => 'invalid_input', 'message' => 'Unsupported or invalid currency code.']);
    $client = new Client(transport: mockTransport(['/rates/XXX' => ['status' => 422, 'body' => $payload, 'headers' => []]]));
    try {
        $client->rate('XXX');
        ok(false, 'should have thrown');
    } catch (ApiException $e) {
        ok($e->statusCode === 422);
        ok($e->errorCode === 'invalid_input');
    }
});

test('HTTP 429 throws RateLimitException', function (): void {
    $client = new Client(transport: mockTransport(['/rates' => ['status' => 429, 'body' => '{}', 'headers' => []]]));
    try {
        $client->rates();
        ok(false, 'should have thrown');
    } catch (RateLimitException) {
        ok(true);
    }
});

test('invalid JSON throws ApiException', function (): void {
    $client = new Client(transport: mockTransport(['/rates' => ['status' => 200, 'body' => '<html>oops</html>', 'headers' => []]]));
    try {
        $client->rates();
        ok(false, 'should have thrown');
    } catch (ApiException) {
        ok(true);
    }
});

test('fresh cache hit causes zero HTTP calls', function () use ($ratesPayload): void {
    $calls = [];
    $cacheDir = sys_get_temp_dir() . '/lovra-test-' . uniqid();
    $cache = new FileCache($cacheDir);
    $transport = mockTransport(['/rates' => ['status' => 200, 'body' => $ratesPayload, 'headers' => ['etag' => '"abc"']]], $calls);
    $client = new Client(cache: $cache, cacheTtl: 300, transport: $transport);
    $client->rates();
    $client->rates();
    $client->rates();
    ok(count($calls) === 1, 'expected exactly 1 HTTP call, got ' . count($calls));
});

test('expired cache revalidates with If-None-Match and 304 refreshes', function () use ($ratesPayload): void {
    $calls = [];
    $cacheDir = sys_get_temp_dir() . '/lovra-test-' . uniqid();
    $cache = new FileCache($cacheDir);
    $count = 0;
    $transport = static function (string $url, array $headers, int $timeout) use (&$count, $ratesPayload, &$calls): array {
        $calls[] = ['url' => $url, 'headers' => $headers];
        $count++;
        if ($count === 1) {
            return ['status' => 200, 'body' => $ratesPayload, 'headers' => ['etag' => '"abc"']];
        }
        return ['status' => 304, 'body' => '', 'headers' => []];
    };
    $client = new Client(cache: $cache, cacheTtl: 1, transport: $transport);
    $client->rates();
    sleep(2);
    $data = $client->rates();
    ok($data['base'] === 'USD', 'stale body not served after 304');
    $hasEtagHeader = false;
    foreach (($calls[1]['headers'] ?? []) as $h) {
        if (str_starts_with($h, 'If-None-Match:')) {
            $hasEtagHeader = true;
        }
    }
    ok($hasEtagHeader, 'If-None-Match header not sent on revalidation');
});

test('license key header is forwarded when configured', function () use ($ratesPayload): void {
    $calls = [];
    $client = new Client(licenseKey: 'test-license-123', transport: mockTransport(['/rates' => ['status' => 200, 'body' => $ratesPayload, 'headers' => []]], $calls));
    $client->rates();
    $found = false;
    foreach ($calls[0]['headers'] as $h) {
        if ($h === 'X-License-Key: test-license-123') {
            $found = true;
        }
    }
    ok($found, 'license header missing');
});

test('make() builds client from array config', function () use ($ratesPayload): void {
    $client = Client::make(['base_url' => 'https://example.com/', 'transport' => mockTransport(['/status' => ['status' => 200, 'body' => json_encode(['success' => true, 'status' => 'operational']), 'headers' => []]])]);
    ok($client->status()['status'] === 'operational');
});

test('network failure serves stale cache instead of throwing', function () use ($ratesPayload): void {
    $cacheDir = sys_get_temp_dir() . '/lovra-test-' . uniqid();
    $cache = new FileCache($cacheDir);
    $count = 0;
    $transport = static function () use (&$count, $ratesPayload): array {
        $count++;
        if ($count === 1) {
            return ['status' => 200, 'body' => $ratesPayload, 'headers' => ['etag' => '"abc"']];
        }
        throw new LovraTech\ExchangeRates\Exceptions\ConnectionException('simulated outage');
    };
    $client = new Client(cache: $cache, cacheTtl: 1, transport: $transport);
    $client->rates();
    sleep(2);
    $data = $client->rates();
    ok($data['base'] === 'USD', 'stale fallback failed');
});

test('enabledCurrencies reads from status endpoint', function (): void {
    $payload = json_encode(['success' => true, 'status' => 'operational', 'enabled_currencies' => ['USD', 'EGP', 'SAR']]);
    $client = new Client(transport: mockTransport(['/status' => ['status' => 200, 'body' => $payload, 'headers' => []]]));
    ok($client->enabledCurrencies() === ['USD', 'EGP', 'SAR']);
});

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
