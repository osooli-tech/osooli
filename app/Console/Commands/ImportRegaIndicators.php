<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Valuation\RegaIndicatorsImporter;
use Illuminate\Console\Command;

/**
 * Loads the Real Estate General Authority's quarterly sales indicator files
 * (any of its layouts) into the market data the land-price trend reads.
 *
 *   php artisan market:import-rega storage/app/rega/*.csv
 */
class ImportRegaIndicators extends Command
{
    protected $signature = 'market:import-rega {files* : REGA sales indicator CSV files}';

    protected $description = 'Import Real Estate General Authority quarterly sales indicators';

    public function handle(RegaIndicatorsImporter $importer): int
    {
        foreach ((array) $this->argument('files') as $file) {
            $result = $importer->import((string) $file);
            $this->info(sprintf('%s: read %d, kept %d', basename((string) $file), $result['read'], $result['kept']));
        }

        return self::SUCCESS;
    }
}
