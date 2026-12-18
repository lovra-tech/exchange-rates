<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Laravel;

use Illuminate\Support\ServiceProvider;
use LovraTech\ExchangeRates\Client;
use LovraTech\ExchangeRates\Laravel\Console\CurrenciesCommand;
use LovraTech\ExchangeRates\Laravel\Console\SyncCurrenciesCommand;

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

        $this->app->singleton(CurrencyManager::class, function ($app): CurrencyManager {
            return new CurrencyManager($app->make(Client::class));
        });

        $this->app->alias(CurrencyManager::class, 'lovra-currencies');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/exchange-rates.php' => config_path('exchange-rates.php'),
            ], 'exchange-rates-config');

            $this->publishes([
                __DIR__ . '/../../database/migrations/create_currencies_table.php' => database_path('migrations/' . date('Y_m_d_His') . '_create_currencies_table.php'),
            ], 'exchange-rates-migrations');

            $this->commands([
                SyncCurrenciesCommand::class,
                CurrenciesCommand::class,
            ]);
        }
    }
}
