<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Valuation\MojSalesImporter;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Loads the Ministry of Justice's quarterly sales files, downloaded from the
 * open data portal, into the market data the valuation reads.
 *
 *   php artisan market:import-moj storage/app/moj/MOJ-Sales-2025-Q4.csv --since=2022-01-01
 */
class ImportMojSales extends Command
{
    protected $signature = 'market:import-moj {files* : CSV or .csv.gz files} {--since= : skip sales before this date (Y-m-d)}';

    protected $description = 'Import Ministry of Justice sale deeds for land valuation';

    public function handle(MojSalesImporter $importer): int
    {
        $since = $this->option('since') ? CarbonImmutable::parse((string) $this->option('since'))->startOfDay() : null;

        foreach ((array) $this->argument('files') as $file) {
            $result = $importer->import((string) $file, $since);
            $this->info(sprintf('%s: read %d, kept %d, skipped %d', basename((string) $file), $result['read'], $result['kept'], $result['skipped']));
        }

        return self::SUCCESS;
    }
}
