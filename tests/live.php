<?php
declare(strict_types=1);

/**
 * OPTIONAL live integration test against the production service.
 * Run: php tests/integration.php
 * (requires internet access; hits https://exchange.lovra-tech.com)
 */

require __DIR__ . '/../src/Cache/CacheInterface.php';
require __DIR__ . '/../src/Cache/FileCache.php';
require __DIR__ . '/../src/Exceptions/ExchangeRatesException.php';
require __DIR__ . '/../src/Exceptions/ApiException.php';
require __DIR__ . '/../src/Exceptions/RateLimitException.php';
require __DIR__ . '/../src/Exceptions/ConnectionException.php';
require __DIR__ . '/../src/Client.php';

use LovraTech\ExchangeRates\Client;

$client = new Client();
$passed = 0;
$failed = 0;

function check(string $name, bool $cond): void
{
    global $passed, $failed;
    echo ($cond ? 'PASS ' : 'FAIL ') . $name . "\n";
    $cond ? $passed++ : $failed++;
}

try {
    $status = $client->status();
    check('live status is operational', ($status['status'] ?? '') === 'operational');

    $rates = $client->rates();
    check('live rates contains 100+ currencies', count($rates['rates'] ?? []) > 100);
    check('USD base rate is exactly 1', ($rates['rates']['USD'] ?? 0) === 1);

    $egp = $client->rates('EGP');
    check('EGP base conversion works', ($egp['base'] ?? '') === 'EGP' && ($egp['rates']['EGP'] ?? 0) === 1);

    $conv = $client->convert('USD', 'EGP', 100);
    check('live conversion returns positive amount', ($conv['converted_amount'] ?? 0) > 0);

    check('single rate matches rates table', abs($client->rate('EGP') - $rates['rates']['EGP']) < 0.0001);
} catch (Throwable $e) {
    echo 'ERROR ' . $e->getMessage() . "\n";
    $failed++;
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
