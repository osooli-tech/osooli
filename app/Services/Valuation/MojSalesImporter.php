<?php

declare(strict_types=1);

namespace App\Services\Valuation;

use App\Enums\MarketClass;
use App\Models\MarketTransaction;
use App\Support\Market\ArabicKey;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Reads the Ministry of Justice's quarterly sales files (CSV, or .csv.gz) into
 * market_transactions. Re-importing a file changes nothing: a deed is keyed
 * by its reference number. Kept out: deals of several properties at once
 * (their price is for the lot), missing or absurd prices, and unclassed sales.
 */
class MojSalesImporter
{
    private const BATCH = 1000;

    /** Below 1 or above this a price per m² is a typing error, not a sale. */
    private const MAX_PRICE_PER_M2 = 200000;

    private const COLUMNS = [
        'region' => 'المنطقة',
        'city' => 'المدينة',
        'place' => 'المدينة / الحي',
        'ref' => 'الرقم المرجعي للصفقة',
        'date' => 'تاريخ الصفقة ميلادي',
        'class' => 'تصنيف العقار',
        'count' => 'عدد العقارات',
        'price' => 'السعر',
        'area' => 'المساحة',
    ];

    /**
     * @return array{read: int, kept: int, skipped: int}
     */
    public function import(string $path, ?CarbonImmutable $since = null): array
    {
        $handle = str_ends_with($path, '.gz') ? gzopen($path, 'r') : fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException("Cannot open {$path}");
        }

        $header = fgetcsv($handle, null, ',', '"', '');
        if ($header === false) {
            throw new RuntimeException("Empty file {$path}");
        }
        // The first header carries a byte-order mark.
        $header = array_map(static fn ($h): string => trim(str_replace("\u{FEFF}", '', (string) $h)), $header);
        $index = [];
        foreach (self::COLUMNS as $key => $name) {
            $at = array_search($name, $header, true);
            if ($at === false) {
                throw new RuntimeException("Column {$name} missing in {$path}");
            }
            $index[$key] = $at;
        }

        $classes = array_map(static fn (MarketClass $c): string => $c->value, MarketClass::cases());
        $read = $kept = 0;
        $batch = [];

        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $read++;
            $record = $this->record($row, $index, $classes, $since);

            if ($record === null) {
                continue;
            }
            $batch[] = $record;

            if (count($batch) >= self::BATCH) {
                $kept += $this->flush($batch);
                $batch = [];
            }
        }
        $kept += $this->flush($batch);
        fclose($handle);

        return ['read' => $read, 'kept' => $kept, 'skipped' => $read - $kept];
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $index
     * @param  list<string>  $classes
     * @return array<string, mixed>|null
     */
    private function record(array $row, array $index, array $classes, ?CarbonImmutable $since): ?array
    {
        $class = trim((string) ($row[$index['class']] ?? ''));
        $price = self::number($row[$index['price']] ?? null);
        $area = self::number($row[$index['area']] ?? null);
        $count = self::number($row[$index['count']] ?? null) ?? 1.0;
        $ref = trim((string) ($row[$index['ref']] ?? ''));

        if ($ref === '' || ! in_array($class, $classes, true) || $count > 1 || $price === null || $area === null || $area <= 0) {
            return null;
        }

        $perMetre = $price / $area;
        if ($perMetre < 1 || $perMetre > self::MAX_PRICE_PER_M2) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('Y/m/d', trim((string) ($row[$index['date']] ?? '')));
        if (! $date instanceof CarbonImmutable || ($since !== null && $date->lt($since))) {
            return null;
        }

        $place = (string) ($row[$index['place']] ?? '');
        $district = trim(str_contains($place, '/') ? explode('/', $place, 2)[1] : $place);
        $region = trim((string) ($row[$index['region']] ?? ''));
        $city = trim((string) ($row[$index['city']] ?? ''));

        return [
            'source' => 'moj',
            'ref_no' => mb_substr($ref, 0, 40),
            'region' => mb_substr($region, 0, 80),
            'city' => mb_substr($city, 0, 80),
            'district' => mb_substr($district, 0, 160),
            'region_key' => mb_substr(ArabicKey::of($region), 0, 80),
            'city_key' => mb_substr(ArabicKey::of($city), 0, 80),
            'district_key' => mb_substr(ArabicKey::of($district), 0, 120),
            'classification' => $class,
            'deal_date' => $date->toDateString(),
            'price' => round($price, 2),
            'area' => round($area, 2),
            'price_per_m2' => round($perMetre, 2),
        ];
    }

    /** @param list<array<string, mixed>> $batch */
    private function flush(array $batch): int
    {
        if ($batch === []) {
            return 0;
        }

        // Within one file a deed can appear twice; the last wins, as the upsert would.
        $unique = array_values(array_column($batch, null, 'ref_no'));
        MarketTransaction::query()->upsert($unique, ['source', 'ref_no'], ['region', 'city', 'district', 'region_key', 'city_key', 'district_key', 'classification', 'deal_date', 'price', 'area', 'price_per_m2']);

        return count($batch);
    }

    private static function number(mixed $value): ?float
    {
        $clean = str_replace([',', ' '], '', trim((string) $value));

        return is_numeric($clean) ? (float) $clean : null;
    }
}
