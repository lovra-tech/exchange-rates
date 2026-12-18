<?php
declare(strict_types=1);

namespace LovraTech\ExchangeRates\Laravel\Console;

use Illuminate\Console\Command;
use LovraTech\ExchangeRates\Laravel\CurrencyManager;
use Throwable;

class SyncCurrenciesCommand extends Command
{
    protected $signature = 'exchange-rates:sync';

    protected $description = 'Sync auto-update currencies from the Lovra Exchange Rates API in one request';

    public function handle(CurrencyManager $manager): int
    {
        try {
            $result = $manager->sync();
        } catch (Throwable $e) {
            $this->error('Sync failed: ' . $e->getMessage());
            $this->warn('Stored rates are untouched - the shop keeps working with the last known rates.');

            return self::FAILURE;
        }

        $this->info("Synced {$result['synced']} currencies against base [{$result['base']}].");

        if ($result['manual_skipped'] > 0) {
            $this->line("Skipped {$result['manual_skipped']} manual-rate currencies (untouched by design).");
        }

        foreach ($result['missing'] as $code) {
            $this->warn("{$code} is not available from the API - its stored rate was kept.");
        }

        return self::SUCCESS;
    }
}
