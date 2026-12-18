<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Laravel;

use Illuminate\Support\ServiceProvider;
use LovraTech\ExchangeRates\Client;

final class ExchangeRatesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/exchange-rates.php', 'exchange-rates');

        $this->app->singleton(Client::class, function ($app): Client {
            $config = $app['config']->get('exchange-rates', []);
            $store = $config['cache_store'] ?? null;

            return new Client(
                baseUrl: rtrim((string)($config['base_url'] ?? Client::DEFAULT_BASE_URL), '/'),
                timeout: (int)($config['timeout'] ?? 10),
                cache: new LaravelCacheAdapter($app['cache']->store($store)),
                cacheTtl: (int)($config['cache_ttl'] ?? 300),
                licenseKey: $config['license_key'] ?? null,
            );
        });

        $this->app->alias(Client::class, 'lovra-exchange-rates');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/exchange-rates.php' => config_path('exchange-rates.php'),
            ], 'exchange-rates-config');
        }
    }
}
