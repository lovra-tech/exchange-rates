<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Cache;

/**
 * Minimal cache contract. Compatible in spirit with PSR-16 so any
 * PSR-16 implementation can be adapted with a two-line wrapper.
 */
interface CacheInterface
{
    public function get(string $key): mixed;

    public function set(string $key, mixed $value, int $ttlSeconds): void;

    public function delete(string $key): void;
}
