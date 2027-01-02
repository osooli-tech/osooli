<?php

declare(strict_types=1);

namespace App\Services\Valuation;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Which way prices are moving, read from the recorded sales themselves
 * rather than assumed: the middle price per m² of each quarter, for a
 * governorate (or, where it has too few sales, its region) and a class of
 * land. A sale from two years ago is then brought to today by how far that
 * market actually moved since — down as well as up.
 *
 * Each quarter's level is the middle of a whole year of sales ending with it,
 * so a thin or odd quarter cannot swing the line. Kept a day; a new quarter
 * of ministry data moves it.
 */
class MarketTrend
{
    /** Fewer sales than this in a year's window and the window is not trusted. */
    private const MIN_SALES = 60;

    /** Quarters read together for one level: a year. */
    private const WINDOW = 4;

    private const TTL_SECONDS = 86400;

    /**
     * The market a sale belongs to: the governorate's line, else its region's.
     *
     * @return array{scope: string, index: array<string, float>, year_change: float|null, latest: string|null}|null
     */
    public function for(string $cityKey, string $regionKey, string $class): ?array
    {
        foreach ([['city_key', $cityKey, 'governorate'], ['region_key', $regionKey, 'region']] as [$column, $key, $scope]) {
            if ($key === '') {
                continue;
            }

            $line = Cache::remember("market-trend:{$column}:{$key}:{$class}", self::TTL_SECONDS, fn (): array => $this->line($column, $key, $class));
            if (count($line) >= 2) {
                return ['scope' => $scope, 'index' => $line, 'year_change' => $this->yearChange($line), 'latest' => array_key_last($line)];
            }
        }

        return null;
    }

    /**
     * How much a sale made on this date should be scaled to stand for today:
     * the latest quarter's level over its own quarter's level. Null when the
     * line does not reach back to it.
     *
     * @param  array{index: array<string, float>, latest: string|null}  $trend
     */
    public static function factor(array $trend, string $date): ?float
    {
        $quarter = self::quarterOf(CarbonImmutable::parse($date));
        $then = $trend['index'][$quarter] ?? null;
        $now = $trend['latest'] === null ? null : ($trend['index'][$trend['latest']] ?? null);

        return $then === null || $now === null || $then <= 0 ? null : $now / $then;
    }

    public static function quarterOf(CarbonImmutable $date): string
    {
        return $date->year.'-Q'.$date->quarter;
    }

    /**
     * The level of each quarter: the middle price of the year of sales ending
     * with it, where there were enough.
     *
     * @return array<string, float> by quarter, oldest first
     */
    private function line(string $column, string $key, string $class): array
    {
        $byQuarter = [];
        DB::table('market_transactions')->where($column, $key)->where('classification', $class)
            // By month in one read: a city has hundreds of thousands of sales, and parsing each date took seconds.
            ->selectRaw('SUBSTR(CAST(deal_date AS CHAR(10)), 1, 7) AS month, price_per_m2')
            ->cursor()
            ->each(function (object $row) use (&$byQuarter): void {
                $byQuarter[substr($row->month, 0, 4).'-Q'.intdiv((int) substr($row->month, 5, 2) + 2, 3)][] = (float) $row->price_per_m2;
            });
        ksort($byQuarter);

        $line = [];
        $recent = [];
        foreach ($byQuarter as $quarter => $prices) {
            $recent[] = $prices;
            $recent = array_slice($recent, -self::WINDOW);
            $window = array_merge(...$recent);
            if (count($window) >= self::MIN_SALES) {
                $line[$quarter] = self::median($window);
            }
        }

        return $line;
    }

    /**
     * The change over the last year: the latest level against the level four
     * quarters earlier, as a percentage. Null when the line is shorter.
     *
     * @param  array<string, float>  $line
     */
    private function yearChange(array $line): ?float
    {
        $quarters = array_keys($line);
        $latest = end($quarters);
        [$y, $q] = explode('-Q', (string) $latest);
        $yearBefore = ((int) $y - 1).'-Q'.$q;

        return isset($line[$yearBefore]) && $line[$yearBefore] > 0
            ? round(($line[$latest] / $line[$yearBefore] - 1) * 100, 1)
            : null;
    }

    /** @param list<float> $values */
    private static function median(array $values): float
    {
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);

        return $n % 2 === 1 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }
}
