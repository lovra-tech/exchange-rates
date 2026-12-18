<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lovra Tech Exchange Rates - currencies table.
 *
 * Table name is configurable via config/exchange-rates.php (currencies_table)
 * so the module can adapt to products that already use a different name.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tableName = config('exchange-rates.currencies_table', 'currencies');

        if (Schema::hasTable($tableName)) {
            return;
        }

        Schema::create($tableName, function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique()->comment('ISO 4217 code, e.g. USD - the fixed API key, never edited');
            $table->string('name')->nullable()->comment('Editable display name, e.g. "دولار أمريكي"');
            $table->string('symbol', 20)->nullable()->comment('Editable display symbol, e.g. "ج.م" or "$"');
            $table->string('symbol_position', 10)->default('after')->comment('before = $100 | after = 100 ج.م');
            $table->unsignedTinyInteger('decimals')->default(2)->comment('ISO minor units: 0 for JPY, 3 for KWD');
            $table->decimal('rate', 20, 8)->default(1)->comment('Value of 1 unit of the DEFAULT currency expressed in this currency');
            $table->boolean('auto_update')->default(true)->comment('true = synced from API | false = merchant fixed manual rate');
            $table->boolean('is_enabled')->default(true)->comment('Visible/selectable for the public');
            $table->boolean('is_default')->default(false)->comment('The shop main currency - exactly one row');
            $table->unsignedInteger('sort_order')->default(0)->comment('Display ordering in dropdowns');
            $table->timestamp('synced_at')->nullable()->comment('Last successful sync from the Lovra API');
            $table->timestamps();

            $table->index('is_enabled');
            $table->index('auto_update');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('exchange-rates.currencies_table', 'currencies'));
    }
};
