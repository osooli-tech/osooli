<?php

declare(strict_types=1);

namespace App\Services\Valuation;

use App\Enums\MarketClass;
use App\Models\Parcel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Feeds the valuation calculator (the owner's own tool, kept as he built it):
 * the parcels one may pick, and for the one picked its outline, its place and
 * its district's price from recorded sales — what the tool used to take from
 * an uploaded KMZ and a hand-typed price.
 */
class CalculatorParcels
{
    private const LIST_LIMIT = 100;

    public function __construct(
        private readonly LandValuationService $valuations,
        private readonly ValuationRecorder $recorder,
    ) {}

    /**
     * @param  Builder<Parcel>  $parcels  the parcels this person may see
     * @return list<array{id: int, label: string}>
     */
    public function list(Builder $parcels, string $search): array
    {
        $search = trim($search);

        return $parcels
            ->whereNotNull('parcels.geom')
            ->with('plan.district.city')
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('parcels.parcel_no', 'like', "%{$search}%")
                ->orWhereHas('plan', fn (Builder $p) => $p->where('plan_no', 'like', "%{$search}%"))
                ->orWhereHas('plan.district', fn (Builder $d) => $d->where('name_ar', 'like', "%{$search}%"))))
            // An exact parcel number first: typing "1066" should put parcel 1066 on top.
            ->when($search !== '', fn (Builder $q) => $q->orderByRaw('CASE WHEN parcels.parcel_no = ? THEN 0 ELSE 1 END', [$search]))
            ->orderBy('parcels.parcel_no')
            ->limit(self::LIST_LIMIT)
            ->get(['parcels.id', 'parcels.parcel_no', 'parcels.plan_id'])
            ->map(fn (Parcel $p): array => ['id' => $p->id, 'label' => __('valuation.parcel_label', [
                'no' => $p->parcel_no ?? '—',
                'plan' => data_get($p, 'plan.plan_no') ?? '—',
                'place' => implode('، ', array_filter([$p->plan?->district?->name_ar, $p->plan?->district?->city?->name_ar])) ?: '—',
            ])])
            ->values()
            ->all();
    }

    /**
     * Every parcel one may pick, drawn on the calculator's map to click on.
     *
     * @param  Builder<Parcel>  $parcels
     * @return array{type: string, features: list<array<string, mixed>>}
     */
    public function map(Builder $parcels): array
    {
        $features = $parcels->whereNotNull('parcels.geom')
            ->select(['parcels.id', 'parcels.parcel_no'])
            ->selectRaw('ST_AsGeoJSON(parcels.geom, 6) AS geom_json')
            ->get()
            ->map(fn (Parcel $p): array => [
                'type' => 'Feature',
                'geometry' => json_decode((string) $p->getAttribute('geom_json'), true),
                'properties' => ['id' => $p->id, 'no' => (string) $p->parcel_no],
            ])
            ->values()
            ->all();

        return ['type' => 'FeatureCollection', 'features' => $features];
    }

    /** @return array<string, mixed> */
    public function detail(Parcel $parcel): array
    {
        $parcel->loadMissing(['plan.district.city', 'heldDeed']);
        $class = MarketClass::forDeedClass($parcel->heldDeed?->deed_class);

        return [
            'id' => $parcel->id,
            'name' => __('valuation.parcel_name', ['no' => $parcel->parcel_no ?? '—']),
            'plan' => $parcel->plan?->plan_no,
            'city' => $parcel->plan?->district?->city?->name_ar,
            'district' => $parcel->plan?->district?->name_ar,
            'use' => $class->value,
            'deed_area' => $parcel->heldDeed?->deed_area === null ? null : (float) $parcel->heldDeed->deed_area,
            'ring' => $this->ring($parcel),
            'price' => $this->valuations->districtReference($parcel),
            'recorded' => $parcel->parcel_price === null ? null : [
                'value' => (float) $parcel->parcel_price,
                'text' => $this->recorder->sources($parcel, [])['recorded']['text'],
            ],
        ];
    }

    /** The calculator page, its start-up told where to fetch parcels and which one to open. */
    public function page(string $listUrl, string $parcelUrl, string $overpassUrl, string $mapUrl, string $saveUrl, ?string $adoptUrl, ?int $selected): Response
    {
        $config = json_encode([
            'list' => $listUrl, 'parcel' => $parcelUrl, 'overpass' => $overpassUrl, 'map' => $mapUrl,
            'save' => $saveUrl, 'adopt' => $adoptUrl, 'csrf' => csrf_token(), 'selected' => $selected,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);
        $html = str_replace('/*__SUKOOKI_CONFIG__*/null', (string) $config, (string) file_get_contents(resource_path('valuation/calculator.html')));

        return response($html)->header('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * The outer ring as [lat, lon] pairs, as the calculator reads them.
     *
     * @return list<array{0: float, 1: float}>
     */
    private function ring(Parcel $parcel): array
    {
        /** @var \stdClass|null $row */
        $row = DB::selectOne('SELECT ST_AsGeoJSON(geom, 7) AS g FROM parcels WHERE id = ?', [$parcel->id]);
        $geometry = json_decode((string) ($row->g ?? ''), true);

        $outer = match ($geometry['type'] ?? null) {
            'Polygon' => $geometry['coordinates'][0] ?? [],
            'MultiPolygon' => $geometry['coordinates'][0][0] ?? [],
            default => [],
        };

        return array_map(static fn (array $c): array => [(float) $c[1], (float) $c[0]], $outer);
    }
}
