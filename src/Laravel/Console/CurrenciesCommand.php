<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Laravel\Console;

use Illuminate\Console\Command;
use LovraTech\ExchangeRates\Laravel\CurrencyManager;
use LovraTech\ExchangeRates\Laravel\Models\Currency;
use Throwable;

class CurrenciesCommand extends Command
{
    protected $signature = 'exchange-rates:currencies
        {action=list : list | add | remove}
        {code? : ISO currency code for add/remove}
        {--name= : Custom display name when adding}
        {--symbol= : Custom display symbol when adding}';

    protected $description = 'Manage the currencies table: list, add or remove currencies';

    public function handle(CurrencyManager $manager): int
    {
        return match ($this->argument('action')) {
            'list' => $this->listCurrencies(),
            'add' => $this->addCurrency($manager),
            'remove' => $this->removeCurrency(),
            default => $this->unknownAction(),
        };
    }

    protected function listCurrencies(): int
    {
        $rows = Currency::query()->ordered()->get()->map(fn (Currency $c): array => [
            $c->code,
            $c->name ?? '-',
            $c->displaySymbol(),
            $c->rate,
            $c->is_default ? 'default' : '',
            $c->auto_update ? 'auto' : 'MANUAL',
            $c->is_enabled ? 'yes' : 'no',
            $c->synced_at?->diffForHumans() ?? 'never',
        ])->all();

        if ($rows === []) {
            $this->warn('No currencies yet. Add one: php artisan exchange-rates:currencies add EGP');
            return self::SUCCESS;
        }

        $this->table(
            ['Code', 'Name', 'Symbol', 'Rate', 'Default', 'Update', 'Enabled', 'Last sync'],
            $rows,
        );

        return self::SUCCESS;
    }

    protected function addCurrency(CurrencyManager $manager): int
    {
        $code = $this->argument('code');
        if (!$code) {
            $this->error('Usage: php artisan exchange-rates:currencies add USD');
            return self::FAILURE;
        }

        try {
            $currency = $manager->add(
                strtoupper($code),
                $this->option('name'),
                $this->option('symbol'),
            );
        } catch (Throwable $e) {
            $this->error('Failed: ' . $e->getMessage());
            return self::FAILURE;
        }

        $suffix = $currency->is_default ? ' (set as default - first currency)' : '';
        $this->info("{$currency->code} added with rate {$currency->rate}{$suffix}.");

        return self::SUCCESS;
    }

    protected function removeCurrency(): int
    {
        $code = $this->argument('code');
        if (!$code) {
            $this->error('Usage: php artisan exchange-rates:currencies remove USD');
            return self::FAILURE;
        }

        $currency = Currency::findByCode($code);
        if ($currency === null) {
            $this->warn(strtoupper($code) . ' is not in the table.');
            return self::SUCCESS;
        }

        if ($currency->is_default) {
            $this->error('Cannot remove the default currency. Set another default first.');
            return self::FAILURE;
        }

        $currency->delete();
        $this->info(strtoupper($code) . ' removed.');

        return self::SUCCESS;
    }

    protected function unknownAction(): int
    {
        $this->error('Unknown action. Use: list | add | remove');
        return self::FAILURE;
    }
}
