<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Cache;

/**
 * Zero-dependency file cache for plain PHP projects.
 * Laravel users get the framework cache instead (auto-wired).
 */
final class FileCache implements CacheInterface
{
    public function __construct(private readonly ?string $directory = null)
    {
        $dir = $this->directory ?: sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lovra-exchange-rates';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
    }

    private function dir(): string
    {
        return $this->directory ?: sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lovra-exchange-rates';
    }

    private function path(string $key): string
    {
        return $this->dir() . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.cache';
    }

    public function get(string $key): mixed
    {
        $path = $this->path($key);
        if (!is_file($path)) {
            return null;
        }
        $payload = json_decode((string)file_get_contents($path), true);
        if (!is_array($payload) || ($payload['expires_at'] ?? 0) < time()) {
            return null;
        }
        return $payload['value'] ?? null;
    }

    /**
     * Read an entry even after its TTL expired. Used internally for
     * stale-while-revalidate style ETag revalidation.
     */
    public function getStale(string $key): mixed
    {
        $path = $this->path($key);
        if (!is_file($path)) {
            return null;
        }
        $payload = json_decode((string)file_get_contents($path), true);
        return is_array($payload) ? ($payload['value'] ?? null) : null;
    }

    public function set(string $key, mixed $value, int $ttlSeconds): void
    {
        $payload = json_encode([
            'expires_at' => time() + max(0, $ttlSeconds),
            'value' => $value,
        ], JSON_UNESCAPED_SLASHES);
        $tmp = $this->path($key) . '.tmp';
        file_put_contents($tmp, $payload, LOCK_EX);
        rename($tmp, $this->path($key));
    }

    public function delete(string $key): void
    {
        $path = $this->path($key);
        if (is_file($path)) {
            unlink($path);
        }
    }
}
