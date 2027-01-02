<?php

declare(strict_types=1);

namespace App\Services\Valuation;

use App\Enums\MarketClass;
use App\Models\Parcel;
use App\Models\Valuation;
use App\Models\ValuationSetting;
use App\Services\Parcel\DigitalTwinService;
use App\Support\Market\ArabicKey;
use App\Support\ParcelFrontage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * A guiding estimate of a plot's price per square metre from recorded sales
 * nearby — never an accredited valuation.
 *
 *  1. Comparable sales: the ministry's deeds in the districts linked to the
 *     plot's, same class, the last year on record; widening to two years, six,
 *     then the whole governorate, when there are too few. None at all: no figure.
 *  2. Each sale is brought to today (monthly growth) and to the plot's size
 *     (bigger plots sell for less a metre). Listings staff add count too,
 *     less a negotiation discount.
 *  3. The middle of what is left is the base; the plot's own features —
 *     street sides, corner, street width, shape, services nearby — move it,
 *     within a cap. The spread of the sales gives the range.
 *
 * Every figure that went in is kept with the result, so it can be explained.
 */
class LandValuationService
{
    public const BASIS_DISTRICT = 'district';

    public const BASIS_DISTRICT_LONG = 'district_long';

    public const BASIS_GOVERNORATE = 'governorate';

    public const BASIS_LISTINGS = 'listings';

    public const BASIS_NONE = 'none';

    /** The date of the last sale is kept a day, as the market's trend is. */
    private const SALES_END_TTL_SECONDS = 86400;

    /** Comparables listed with the result. */
    private const SHOWN = 15;

    /** No single sale is moved more than this by time and size together. */
    private const MAX_PER_SALE = 0.35;

    public function __construct(
        private readonly DigitalTwinService $twin,
        private readonly NearbyServices $nearby,
        private readonly MarketTrend $trends,
    ) {}

    /**
     * @param  list<array{price: float, area: float, date?: string|null, note?: string|null}>  $listings  asking prices staff found on listing sites
     * @return array<string, mixed>
     */
    public function estimate(Parcel $parcel, array $listings = [], bool $withServices = true): array
    {
        $c = ValuationSetting::current();
        $parcel->loadMissing(['plan.district.city', 'heldDeed', 'boundary']);

        $twin = $this->twin->for($parcel);
        $area = (float) ($twin['area']['deed'] ?? $twin['area']['computed'] ?? 0);
        $class = MarketClass::forDeedClass($parcel->heldDeed?->deed_class);
        $today = CarbonImmutable::today();

        [$basis, $sales] = $this->comparables($parcel, $class, $c);

        foreach ($listings as $listing) {
            if ($listing['price'] > 0 && $listing['area'] > 0) {
                $sales[] = [
                    'date' => $listing['date'] ?? $today->toDateString(),
                    'district' => (string) ($listing['note'] ?? ''),
                    'area' => (float) $listing['area'],
                    'ppm' => (float) $listing['price'] / (float) $listing['area'] * (1 - $c['offer_discount'] / 100),
                    'listing' => true,
                ];
            }
        }

        if ($area <= 0 || $sales === []) {
            return $this->empty($basis === self::BASIS_NONE && $sales === [] ? 'no_sales' : 'no_area', $class, $area);
        }

        if ($basis === self::BASIS_NONE) {
            $basis = self::BASIS_LISTINGS;  // staff's listings alone, no recorded sale
        }

        // Bring every sale to today's market and the plot's size.
        $trend = $this->trendFor($parcel, $class);
        foreach ($sales as &$sale) {
            $time = $this->timeChange($trend, $sale['date'], $today, $c);
            $size = -$c['area_elasticity'] / 100 * log($area / max(1.0, $sale['area']));
            $sale['adjusted'] = $sale['ppm'] * (1 + max(-self::MAX_PER_SALE, min(self::MAX_PER_SALE, $time + $size)));
        }
        unset($sale);

        $kept = $this->trimmed($sales);
        $values = array_column($kept, 'adjusted');
        sort($values);
        $base = self::quantile($values, 0.5);
        $low = count($values) >= 4 ? self::quantile($values, 0.25) : $base * 0.75;
        $high = count($values) >= 4 ? self::quantile($values, 0.75) : $base * 1.25;

        $frontage = ParcelFrontage::read($parcel->boundary);
        $services = $withServices ? $this->services($parcel) : null;
        $adjustments = $this->plotAdjustments($frontage, $services, $c);
        $factor = 1 + max(-$c['max_adjustment'], min($c['max_adjustment'], array_sum(array_column($adjustments, 'pct')))) / 100;

        $confidence = $this->confidence($basis, count($kept), $base > 0 ? ($high - $low) / $base : 1.0);
        usort($kept, static fn (array $a, array $b): int => strcmp((string) $b['date'], (string) $a['date']));

        return [
            'status' => 'ok',
            'basis' => $basis,
            'confidence' => $confidence,
            'class' => $class->value,
            'area' => round($area, 2),
            'deals' => count($kept),
            'listings' => count(array_filter($kept, static fn (array $s): bool => ! empty($s['listing']))),
            'ppm' => ['low' => round($low * $factor), 'mid' => round($base * $factor), 'high' => round($high * $factor)],
            'value' => ['low' => self::roundValue($low * $factor * $area), 'mid' => self::roundValue($base * $factor * $area), 'high' => self::roundValue($high * $factor * $area)],
            'base_ppm' => round($base),
            'adjustments' => $adjustments,
            'services' => $services,
            'comparables' => array_map(static fn (array $s): array => [
                'date' => $s['date'], 'district' => $s['district'], 'area' => round($s['area']),
                'ppm' => round($s['ppm']), 'adjusted' => round($s['adjusted']), 'listing' => ! empty($s['listing']),
            ], array_slice($kept, 0, self::SHOWN)),
            'data_until' => DB::table('market_transactions')->max('deal_date'),
            'coefficients' => $c,
        ];
    }

    /**
     * The reference price per m² of the parcel's district — for the valuation
     * calculator's "district price" — from the same recorded sales as the
     * estimate: each brought to today, the middle and the common range, and
     * the typical plot size. Null when there are too few sales anywhere near.
     *
     * @return array{name: string, p: int, lo: int, hi: int, n: int, area: int, src: string, asOf: string|null, period: string, basis: string}|null
     */
    public function districtReference(Parcel $parcel): ?array
    {
        $c = ValuationSetting::current();
        $parcel->loadMissing(['plan.district.city.region', 'heldDeed']);
        $class = MarketClass::forDeedClass($parcel->heldDeed?->deed_class);
        $today = CarbonImmutable::today();

        [$basis, $sales, $months] = $this->comparables($parcel, $class, $c);
        if ($sales === []) {
            return null;
        }

        // Each sale moved by how far its market actually went since — down as well as up.
        $trend = $this->trendFor($parcel, $class);
        foreach ($sales as &$sale) {
            $sale['adjusted'] = $sale['ppm'] * (1 + max(-self::MAX_PER_SALE, min(self::MAX_PER_SALE, $this->timeChange($trend, $sale['date'], $today, $c))));
        }
        unset($sale);

        $kept = $this->trimmed($sales);
        $values = array_column($kept, 'adjusted');
        $areas = array_column($kept, 'area');
        sort($values);
        sort($areas);

        return [
            'name' => (string) $parcel->plan?->district?->name_ar,
            'p' => (int) round(self::quantile($values, 0.5)),
            'lo' => (int) round(self::quantile($values, 0.25)),
            'hi' => (int) round(self::quantile($values, 0.75)),
            'n' => count($kept),
            'area' => (int) round(self::quantile($areas, 0.5)),
            'src' => __('valuation.reference_source', ['class' => $class->value]),
            'asOf' => $this->salesEnd()->format('Y-m'),
            'period' => $this->periodText($basis, $months, $c),
            'basis' => $basis,
            'trend' => $trend === null ? null : [
                'year_change' => $trend['year_change'],
                'scope' => $trend['scope'],
                'latest' => $trend['latest'],
            ],
        ];
    }

    /**
     * The going price per m² in the parcel's own district, from the same sales
     * as the calculator. Null when the district has too few: a whole
     * governorate's price says nothing about one street.
     *
     * @return array{average: int, comparables: int, period: string}|null
     */
    public function districtMarket(Parcel $parcel): ?array
    {
        $reference = $this->districtReference($parcel);

        return $reference === null || $reference['basis'] === self::BASIS_GOVERNORATE ? null : [
            'average' => $reference['p'],
            'comparables' => $reference['n'],
            'period' => $reference['period'],
        ];
    }

    /** @param array<string, float> $c */
    private function periodText(string $basis, int $months, array $c): string
    {
        $key = match (true) {
            $basis === self::BASIS_GOVERNORATE => 'governorate',
            $months > (int) $c['first_months'] => 'widened',
            default => 'district',
        };

        return __('valuation.reference_period_'.$key, ['months' => $months, 'until' => $this->salesEnd()->format('Y-m')]);
    }

    /** The last sale on record: the ministry publishes months late, so a look back counts from here, not from today. */
    private function salesEnd(): CarbonImmutable
    {
        $last = Cache::remember('market-sales-end', self::SALES_END_TTL_SECONDS, fn () => DB::table('market_transactions')->max('deal_date'));

        return CarbonImmutable::today()->min(CarbonImmutable::parse((string) ($last ?? 'today')));
    }

    /**
     * The market line a parcel's sales move with: its governorate (as the
     * ministry names it, through the district links), else its region.
     *
     * @return array{scope: string, index: array<string, float>, year_change: float|null, latest: string|null}|null
     */
    public function trendFor(Parcel $parcel, MarketClass $class): ?array
    {
        $district = $parcel->plan?->district;
        $cityKey = $district === null ? '' : (string) (DB::table('district_market_links')->where('district_id', $district->id)->value('city_key')
            ?? ArabicKey::of($district->city?->name_ar));
        $regionKey = ArabicKey::of($district?->city?->region?->name_ar);

        return $this->trends->for($cityKey, $regionKey, $class->value);
    }

    /**
     * How far a sale's price should move to stand for today: by the market's
     * own line where it reaches the sale, else by the steady monthly growth.
     *
     * @param  array{index: array<string, float>, latest: string|null}|null  $trend
     * @param  array<string, float>  $c
     */
    private function timeChange(?array $trend, string $date, CarbonImmutable $today, array $c): float
    {
        $factor = $trend === null ? null : MarketTrend::factor($trend, $date);

        if ($factor !== null) {
            return $factor - 1;
        }

        return $c['monthly_growth'] / 100 * max(0, CarbonImmutable::parse($date)->diffInMonths($today));
    }

    /** Runs an estimate and keeps it in the parcel's history. */
    public function record(Parcel $parcel, array $listings = [], ?int $userId = null, ?int $ownerId = null): Valuation
    {
        $result = $this->estimate($parcel, $listings);

        return Valuation::query()->create([
            'parcel_id' => $parcel->id,
            'user_id' => $userId,
            'owner_id' => $ownerId,
            'confidence' => $result['confidence'],
            'basis' => $result['basis'],
            'price_per_m2' => $result['ppm']['mid'] ?? null,
            'value' => $result['value']['mid'] ?? null,
            'inputs' => ['listings' => $listings],
            'result' => $result,
        ]);
    }

    /**
     * The sales to compare with, and how far the net had to go to find them:
     * the basis, the sales, and the months looked back.
     *
     * @param  array<string, float>  $c
     * @return array{0: string, 1: list<array{date: string, district: string, area: float, ppm: float}>, 2: int}
     */
    private function comparables(Parcel $parcel, MarketClass $class, array $c): array
    {
        $until = $this->salesEnd();
        $district = $parcel->plan?->district;
        $links = $district === null ? collect() : DB::table('district_market_links')->where('district_id', $district->id)->get(['city_key', 'district_key']);
        $minDeals = (int) $c['min_deals'];

        $query = fn (int $months) => DB::table('market_transactions')
            ->where('classification', $class->value)
            ->where('deal_date', '>=', $until->subMonths($months)->toDateString());

        if ($links->isNotEmpty()) {
            $inDistricts = fn (int $months) => $query($months)->where(function ($q) use ($links): void {
                foreach ($links as $link) {
                    $q->orWhere(fn ($w) => $w->where('city_key', $link->city_key)->where('district_key', $link->district_key));
                }
            });

            foreach ([
                [self::BASIS_DISTRICT, (int) $c['first_months']],
                [self::BASIS_DISTRICT, (int) $c['recent_months']],
                [self::BASIS_DISTRICT_LONG, (int) $c['max_months']],
            ] as [$basis, $months]) {
                $rows = $this->rows($inDistricts($months));
                if (count($rows) >= $minDeals) {
                    return [$basis, $rows, $months];
                }
            }
        }

        // The governorate: the ministry's city the links point to, or our town if the ministry knows it.
        $cityKeys = $links->pluck('city_key')->unique()->values()->all();
        if ($cityKeys === [] && $district?->city !== null) {
            $cityKeys = [ArabicKey::of($district->city->name_ar)];
        }

        if ($cityKeys !== []) {
            $rows = $this->rows($query((int) $c['recent_months'])->whereIn('city_key', $cityKeys));
            if (count($rows) >= $minDeals) {
                return [self::BASIS_GOVERNORATE, $rows, (int) $c['recent_months']];
            }
        }

        return [self::BASIS_NONE, [], 0];
    }

    /** @return list<array{date: string, district: string, area: float, ppm: float}> */
    private function rows(Builder $query): array
    {
        return $query->orderByDesc('deal_date')->limit(2000)->get(['deal_date', 'district', 'area', 'price_per_m2'])
            ->map(static fn ($r): array => ['date' => (string) $r->deal_date, 'district' => (string) $r->district, 'area' => (float) $r->area, 'ppm' => (float) $r->price_per_m2])
            ->all();
    }

    /**
     * Sales far off the rest — a villa in a land district, a family sale — out,
     * by the usual interquartile fence on the log of the price.
     *
     * @param  list<array<string, mixed>>  $sales
     * @return list<array<string, mixed>>
     */
    private function trimmed(array $sales): array
    {
        if (count($sales) < 5) {
            return $sales;
        }

        $logs = array_map(static fn (array $s): float => log(max(0.01, $s['adjusted'])), $sales);
        $sorted = $logs;
        sort($sorted);
        $q1 = self::quantile($sorted, 0.25);
        $q3 = self::quantile($sorted, 0.75);
        $fence = 1.5 * ($q3 - $q1);

        return array_values(array_filter($sales, static function (array $s) use ($q1, $q3, $fence): bool {
            $x = log(max(0.01, $s['adjusted']));

            return $x >= $q1 - $fence && $x <= $q3 + $fence;
        }));
    }

    /**
     * What the plot's own features add or take away, each named.
     *
     * @param  array<string, mixed>|null  $frontage
     * @param  array<string, mixed>|null  $services
     * @param  array<string, float>  $c
     * @return list<array{key: string, pct: float}>
     */
    private function plotAdjustments(?array $frontage, ?array $services, array $c): array
    {
        $out = [];

        if ($frontage !== null) {
            if ($frontage['frontage_count'] > 1) {
                $out[] = ['key' => 'frontages', 'pct' => round(($frontage['frontage_count'] - 1) * $c['frontage_step'], 1)];
            }
            if ($frontage['is_corner']) {
                $out[] = ['key' => 'corner', 'pct' => round($c['corner'], 1)];
            }
            if ($frontage['widest_street'] !== null && $frontage['widest_street'] != $c['typical_street']) {
                $out[] = ['key' => 'street_width', 'pct' => round(($frontage['widest_street'] - $c['typical_street']) * $c['street_per_m'], 1)];
            }
            if ($frontage['is_regular'] === false) {
                $out[] = ['key' => 'shape', 'pct' => -round($c['irregular_shape'], 1)];
            }
        }

        // Nothing at all found nearby reads as no map data, not as a remote plot.
        $known = $services !== null && array_filter($services['kinds'], static fn (array $k): bool => $k['distance'] !== null) !== [];
        if ($known) {
            $out[] = ['key' => 'services', 'pct' => round(($services['score'] - 50) * $c['services_point'], 1)];
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    private function services(Parcel $parcel): ?array
    {
        /** @var \stdClass|null $row */
        $row = DB::selectOne('SELECT ST_Y(ST_Centroid(geom)) AS lat, ST_X(ST_Centroid(geom)) AS lng FROM parcels WHERE id = ? AND geom IS NOT NULL', [$parcel->id]);

        return $row === null || $row->lat === null ? null : $this->nearby->around((float) $row->lat, (float) $row->lng);
    }

    private function confidence(string $basis, int $count, float $spread): string
    {
        return match (true) {
            $basis === self::BASIS_DISTRICT && $count >= 20 && $spread < 0.6 => 'high',
            in_array($basis, [self::BASIS_DISTRICT, self::BASIS_DISTRICT_LONG], true) => 'medium',
            default => 'low',
        };
    }

    /** @return array<string, mixed> */
    private function empty(string $reason, MarketClass $class, float $area): array
    {
        return [
            'status' => $reason, 'basis' => self::BASIS_NONE, 'confidence' => 'none', 'class' => $class->value,
            'area' => round($area, 2), 'deals' => 0, 'listings' => 0, 'ppm' => null, 'value' => null,
            'adjustments' => [], 'services' => null, 'comparables' => [],
            'data_until' => DB::table('market_transactions')->max('deal_date'),
        ];
    }

    /** @param list<float> $sorted */
    private static function quantile(array $sorted, float $q): float
    {
        $n = count($sorted);
        if ($n === 0) {
            return 0.0;
        }
        $pos = ($n - 1) * $q;
        $lo = (int) floor($pos);
        $hi = (int) ceil($pos);

        return $sorted[$lo] + ($sorted[$hi] - $sorted[$lo]) * ($pos - $lo);
    }

    private static function roundValue(float $v): float
    {
        return $v >= 100000 ? round($v, -3) : round($v, -2);
    }
}
