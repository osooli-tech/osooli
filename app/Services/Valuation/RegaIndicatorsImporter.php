<?php

declare(strict_types=1);

namespace App\Services\Valuation;

use App\Support\Market\ArabicKey;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reads the Real Estate General Authority's quarterly sales indicator files
 * into market_indicators. The authority has published several layouts — by
 * city or by district, with differently worded headers — so each field is
 * found by the start of its header. Rows with no deeds or no area are left
 * out; reading a file again changes nothing.
 */
class RegaIndicatorsImporter
{
    /** @var array<string, list<string>> field => header beginnings, first match wins */
    private const COLUMNS = [
        'year' => ['السنة'],
        'quarter' => ['الربع'],
        'region' => ['المنطقة'],
        'city' => ['المدينة'],
        'district' => ['الحي'],
        'type' => ['النوع', 'نوع العقار'],
        'use' => ['الاستخدام', 'تصنيف العقار'],
        'deals' => ['عدد الصفقات', 'عدد الصكوك'],
        'value' => ['مجموع قيم الصفقات', 'مجموع سعر العقار', 'قيمة الصفقات'],
        'area' => ['مجموع المساحات', 'المساحة'],
    ];

    private const OPTIONAL = ['district', 'use'];

    /** @return array{read: int, kept: int} */
    public function import(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException("Cannot open {$path}");
        }

        $header = fgetcsv($handle, null, ',', '"', '');
        if ($header === false) {
            throw new RuntimeException("Empty file {$path}");
        }
        $index = $this->index(array_map(static fn ($h): string => trim(str_replace("\u{FEFF}", '', (string) $h)), $header), $path);

        $read = 0;
        $rows = [];
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $read++;
            $record = $this->record($row, $index);
            if ($record !== null) {
                $rows[$this->key($record)] = $record;
            }
        }
        fclose($handle);

        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            DB::table('market_indicators')->upsert(
                $chunk,
                ['source', 'year', 'quarter', 'region_key', 'city_key', 'district_key', 'property_type', 'land_use'],
                ['region', 'city', 'district', 'deals', 'total_value', 'total_area'],
            );
        }

        return ['read' => $read, 'kept' => count($rows)];
    }

    /**
     * @param  list<string>  $header
     * @return array<string, int|null>
     */
    private function index(array $header, string $path): array
    {
        $index = [];
        foreach (self::COLUMNS as $field => $starts) {
            $index[$field] = null;
            foreach ($header as $i => $name) {
                foreach ($starts as $start) {
                    if ($index[$field] === null && str_starts_with($name, $start)) {
                        $index[$field] = $i;
                    }
                }
            }
            if ($index[$field] === null && ! in_array($field, self::OPTIONAL, true)) {
                throw new RuntimeException("Column {$starts[0]} missing in {$path}");
            }
        }

        return $index;
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int|null>  $index
     * @return array<string, mixed>|null
     */
    private function record(array $row, array $index): ?array
    {
        $get = static fn (string $f): string => $index[$f] === null ? '' : trim((string) ($row[$index[$f]] ?? ''));
        $deals = (int) self::number($get('deals'));
        $value = self::number($get('value'));
        $area = self::number($get('area'));
        $year = (int) $get('year');
        $quarter = (int) $get('quarter');

        if ($deals < 1 || $value === null || $area === null || $area <= 0 || $year < 2000 || $quarter < 1 || $quarter > 4 || $get('type') === '') {
            return null;
        }
        [$type, $use] = self::typeAndUse($get('type'), $get('use'));

        return [
            'source' => 'rega',
            'year' => $year,
            'quarter' => $quarter,
            'region' => mb_substr($get('region'), 0, 80),
            'city' => mb_substr($get('city'), 0, 80),
            'district' => mb_substr($get('district'), 0, 160),
            'region_key' => mb_substr(ArabicKey::of($get('region')), 0, 80),
            'city_key' => mb_substr(ArabicKey::of($get('city')), 0, 80),
            'district_key' => mb_substr(ArabicKey::of($get('district')), 0, 120),
            'property_type' => mb_substr($type, 0, 40),
            'land_use' => mb_substr($use, 0, 40),
            'deals' => $deals,
            'total_value' => round($value, 2),
            'total_area' => round($area, 2),
        ];
    }

    /** @param array<string, mixed> $r */
    private function key(array $r): string
    {
        return implode('|', [$r['year'], $r['quarter'], $r['region_key'], $r['city_key'], $r['district_key'], $r['property_type'], $r['land_use']]);
    }

    /**
     * One naming for land across layouts: 2024's "قطعة أرض-سكنى" carries its
     * use in the type, later files say "أرض" with the use apart.
     *
     * @return array{0: string, 1: string}
     */
    private static function typeAndUse(string $type, string $use): array
    {
        $type = str_replace('ى', 'ي', trim($type));
        $use = str_replace('ى', 'ي', trim($use));

        if (preg_match('/^(?:قطعة\s*)?أرض\s*-?\s*(.*)$/u', $type, $m) === 1) {
            $type = 'أرض';
            $use = $use !== '' ? $use : trim($m[1]);
        }

        return [$type, $use];
    }

    private static function number(string $value): ?float
    {
        $clean = str_replace([',', ' '], '', $value);

        return is_numeric($clean) ? (float) $clean : null;
    }
}
