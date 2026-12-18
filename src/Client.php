<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates;

use LovraTech\ExchangeRates\Cache\CacheInterface;
use LovraTech\ExchangeRates\Exceptions\ApiException;
use LovraTech\ExchangeRates\Exceptions\ConnectionException;
use LovraTech\ExchangeRates\Exceptions\RateLimitException;

/**
 * Lovra Tech Exchange Rates API client.
 *
 * Works in plain PHP 8.2+ projects and in Laravel (auto-discovered).
 *
 * <code>
 * $client = new Client();
 * $egpPerUsd = $client->rate('EGP');              // USD base by default
 * $all       = $client->rates(base: 'EGP');
 * $result    = $client->convert('USD', 'EGP', 100);
 * </code>
 */
final class Client
{
    public const DEFAULT_BASE_URL = 'https://exchange.lovra-tech.com';
    public const API_VERSION = 'v1';

    /** @var callable|null */
    private $transport;

    /**
     * @param callable|null $transport Optional custom HTTP transport (mainly for tests).
     *                                 Signature: fn(string $url, array $headers, int $timeout): array{status:int, body:string, headers:array}
     */
    public function __construct(
        private readonly string $baseUrl = self::DEFAULT_BASE_URL,
        private readonly int $timeout = 10,
        private readonly ?CacheInterface $cache = null,
        private readonly int $cacheTtl = 300,
        private readonly ?string $licenseKey = null,
        ?callable $transport = null,
    ) {
        $this->transport = $transport;
    }

    /**
     * Named constructor with array config - handy for plain PHP projects.
     *
     * <code>
     * $client = Client::make([
     *     'base_url'    => 'https://exchange.lovra-tech.com',
     *     'license_key' => 'future-license-key',
     *     'cache_ttl'   => 300,
     *     'timeout'     => 10,
     * ]);
     * </code>
     */
    public static function make(array $config = []): self
    {
        return new self(
            baseUrl: rtrim((string)($config['base_url'] ?? self::DEFAULT_BASE_URL), '/'),
            timeout: (int)($config['timeout'] ?? 10),
            cache: $config['cache'] ?? null,
            cacheTtl: (int)($config['cache_ttl'] ?? 300),
            licenseKey: $config['license_key'] ?? null,
            transport: $config['transport'] ?? null,
        );
    }

    /**
     * All enabled rates, optionally expressed in a custom base currency.
     *
     * @return array{success:bool, base:string, updated_at:string, provider:string, rates:array<string,float>, disclaimer:string}
     */
    public function rates(?string $base = null): array
    {
        $query = [];
        if ($base !== null) {
            $query['base'] = strtoupper($base);
        }
        return $this->get('/rates', $query);
    }

    /**
     * Rate of a single currency relative to the given base (USD by default).
     */
    public function rate(string $currency, ?string $base = null): float
    {
        $data = $this->currency($currency, $base);
        return (float)$data['rate'];
    }

    /**
     * Full payload of a single currency lookup.
     */
    public function currency(string $currency, ?string $base = null): array
    {
        $query = $base !== null ? ['base' => strtoupper($base)] : [];
        return $this->get('/rates/' . strtoupper($currency), $query);
    }

    /**
     * Convert an amount between two currencies.
     *
     * @return array{success:bool, from:string, to:string, amount:float, rate:float, converted_amount:float, updated_at:string, disclaimer:string}
     */
    public function convert(string $from, string $to, float|int $amount): array
    {
        return $this->get('/convert', [
            'from' => strtoupper($from),
            'to' => strtoupper($to),
            'amount' => $amount,
        ]);
    }

    /**
     * Convenience: only the converted amount as float.
     */
    public function convertAmount(string $from, string $to, float|int $amount): float
    {
        return (float)$this->convert($from, $to, $amount)['converted_amount'];
    }

    /**
     * Service health, data age and enabled currency list.
     */
    public function status(): array
    {
        return $this->get('/status');
    }

    /**
     * @return string[] Three-letter enabled currency codes.
     */
    public function enabledCurrencies(): array
    {
        return array_values(array_map('strval', (array)($this->status()['enabled_currencies'] ?? [])));
    }

    /**
     * Timestamp (Cairo time) of the last successful provider sync.
     */
    public function lastUpdatedAt(): ?string
    {
        $status = $this->status();
        return isset($status['last_success_at']) ? (string)$status['last_success_at'] : null;
    }

    /**
     * Perform a cached GET request against the API.
     *
     * Caching strategy:
     *  - Fresh cache hit within TTL: zero HTTP traffic.
     *  - Expired entry: conditional revalidation with ETag; a 304 costs
     *    one tiny request with an empty body and refreshes the TTL.
     *  - Network failure with stale cache present: serve stale data.
     */
    private function get(string $path, array $query = []): array
    {
        $url = rtrim($this->baseUrl, '/') . '/api/' . self::API_VERSION . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $cacheKey = 'lovra-exchange:' . $url;
        if ($this->cache !== null) {
            $fresh = $this->cache->get($cacheKey);
            $isFresh = is_array($fresh)
                && isset($fresh['body'], $fresh['stored_at'])
                && (time() - (int)$fresh['stored_at']) < $this->cacheTtl;
            if ($isFresh) {
                return $fresh['body'];
            }
        }

        $headers = ['Accept: application/json'];
        if ($this->licenseKey !== null && $this->licenseKey !== '') {
            $headers[] = 'X-License-Key: ' . $this->licenseKey;
        }

        $stale = null;
        if ($this->cache !== null) {
            $stale = $this->readStale($cacheKey);
            if (is_array($stale) && !empty($stale['etag'])) {
                $headers[] = 'If-None-Match: ' . $stale['etag'];
            }
        }

        try {
            [$status, $rawBody, $responseHeaders] = $this->send($url, $headers);
        } catch (ConnectionException $e) {
            if (is_array($stale) && isset($stale['body'])) {
                return $stale['body'];
            }
            throw $e;
        }

        if ($status === 304 && is_array($stale) && isset($stale['body'])) {
            $this->storeCache($cacheKey, $stale['body'], $stale['etag'] ?? null);
            return $stale['body'];
        }

        if ($status === 429) {
            throw new RateLimitException();
        }

        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            throw new ApiException('Invalid JSON received from the exchange rates service.', $status, 'invalid_response');
        }

        if ($status >= 400 || ($decoded['success'] ?? false) !== true) {
            throw new ApiException(
                (string)($decoded['message'] ?? 'Exchange rates request failed.'),
                $status,
                (string)($decoded['error'] ?? 'api_error'),
            );
        }

        if ($this->cache !== null && $this->cacheTtl > 0) {
            $etag = $this->extractEtag($responseHeaders);
            $this->storeCache($cacheKey, $decoded, $etag);
        }

        return $decoded;
    }

    /** @return array{0:int,1:string,2:array<string,string>} */
    private function send(string $url, array $headers): array
    {
        if ($this->transport !== null) {
            $result = ($this->transport)($url, $headers, $this->timeout);
            return [(int)$result['status'], (string)$result['body'], (array)($result['headers'] ?? [])];
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new ConnectionException('Unable to initialize cURL.');
        }

        $responseHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => min($this->timeout, 10),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_ENCODING => '',
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                $len = strlen($line);
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);

        $body = curl_exec($ch);
        if ($body === false) {
            $message = curl_error($ch);
            curl_close($ch);
            throw new ConnectionException('Exchange rates service unreachable: ' . $message);
        }

        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return [$status, (string)$body, $responseHeaders];
    }

    private function readStale(string $cacheKey): mixed
    {
        if ($this->cache !== null && method_exists($this->cache, 'getStale')) {
            return $this->cache->getStale($cacheKey);
        }
        return null;
    }

    private function storeCache(string $cacheKey, array $body, ?string $etag): void
    {
        // Storage outlives the freshness TTL by a day so ETag revalidation
        // and stale-on-error keep working after expiry.
        $this->cache?->set($cacheKey, ['body' => $body, 'etag' => $etag, 'stored_at' => time()], $this->cacheTtl + 86400);
    }

    private function extractEtag(array $headers): ?string
    {
        foreach ($headers as $name => $value) {
            if (strtolower((string)$name) === 'etag') {
                return trim((string)$value);
            }
        }
        return null;
    }
}
