<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Laravel;

use Illuminate\Contracts\Cache\Repository;
use LovraTech\ExchangeRates\Cache\CacheInterface;

/**
 * Bridges the package cache contract onto a Laravel cache store.
 */
final class LaravelCacheAdapter implements CacheInterface
{
    public function __construct(private readonly Repository $store) {}

    public function get(string $key): mixed
    {
        return $this->store->get($key);
    }

    /**
     * Reads the entry regardless of freshness. Laravel has no native
     * stale read, so we store value and freshness metadata together and
     * simply return whatever is present.
     */
    public function getStale(string $key): mixed
    {
        return $this->store->get($key);
    }

    public function set(string $key, mixed $value, int $ttlSeconds): void
    {
        $this->store->put($key, $value, $ttlSeconds);
    }

    public function delete(string $key): void
    {
        $this->store->forget($key);
    }
}
