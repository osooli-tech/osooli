<?php

declare(strict_types=1);

namespace App\Services\Imagery;

use App\Models\Parcel;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * A parcel's satellite imagery year by year, from Esri's World Imagery
 * Wayback archive (2014 onwards). Built only when someone asks for it, and
 * never stored: the browser draws the tiles straight from Esri.
 *
 * Each year shows its last release, at the closest zoom Esri has there.
 * A year whose picture was taken on the same day as the year before's is
 * flagged as not re-imaged. With ESRI_API_KEY set every request carries it;
 * without one the archive's public endpoints are used.
 */
class WaybackImagery
{
    public const FIRST_YEAR = 2014;

    /** How far back one may ask for: 20 reaches the archive's start. */
    public const RANGES = [5, 10, 20];

    /** Below this a tile is Esri's blank "no data" image, not a picture. */
    private const MIN_TILE_BYTES = 1500;

    private const MAX_ZOOM = 19;

    private const MIN_ZOOM = 15;

    private const TIMEOUT_SECONDS = 15;

    private const METADATA_TIMEOUT_SECONDS = 5;

    private const RELEASES_TTL_SECONDS = 86400;

    private const TIMELINE_TTL_SECONDS = 604800;

    /**
     * @return array{attribution: string, years: list<array{year: int, zoom: int, release: int, release_date: string, captured: string|null, provider: string|null, same: bool, tiles: string}>}|null
     *                                                                                                                                                                                                null when the parcel has no shape or the archive cannot be reached
     */
    public function timeline(Parcel $parcel, int $years): ?array
    {
        $centre = $this->centre($parcel);

        if ($centre === null) {
            return null;
        }

        $to = (int) CarbonImmutable::now()->year;
        $from = max(self::FIRST_YEAR, $to - $years + 1);
        $key = "wayback:{$parcel->id}:{$from}:{$to}";
        $timeline = Cache::get($key);

        if (! is_array($timeline)) {
            // A failed build is not kept: the next request tries Esri again.
            $timeline = $this->build($centre['lat'], $centre['lng'], range($from, $to));

            if ($timeline !== null) {
                Cache::put($key, $timeline, self::TIMELINE_TTL_SECONDS);
            }
        }

        return $timeline;
    }

    /**
     * @param  list<int>  $years
     * @return array<string, mixed>|null
     */
    private function build(float $lat, float $lng, array $years): ?array
    {
        // Each year's last release.
        $latest = [];
        foreach ($this->releases() as $release) {
            $year = (int) substr($release['date'], 0, 4);

            if (in_array($year, $years, true)) {
                $latest[$year] = $release;
            }
        }

        $zooms = $this->deepestZooms($latest, $lat, $lng);
        $picked = [];

        foreach ($latest as $year => $release) {
            if (isset($zooms[$year])) {
                $picked[] = ['year' => $year, 'zoom' => $zooms[$year], 'release' => $release];
            }
        }

        if ($picked === []) {
            return null;
        }

        $meta = $this->captureDates($picked, $lat, $lng);
        $previous = null;
        $rows = [];

        foreach ($picked as $i => $p) {
            $captured = $meta[$i]['date'];
            $rows[] = [
                'year' => $p['year'],
                'zoom' => $p['zoom'],
                'release' => $p['release']['num'],
                'release_date' => $p['release']['date'],
                'captured' => $captured,
                'provider' => $meta[$i]['provider'],
                'same' => $captured !== null && $captured === $previous,
                'tiles' => $this->tileTemplate($p['release']['num']),
            ];
            $previous = $captured;
        }

        return ['attribution' => 'Esri World Imagery Wayback', 'years' => $rows];
    }

    /**
     * Every Wayback release, oldest first.
     *
     * @return list<array{num: int, date: string, metadata: string}>
     */
    private function releases(): array
    {
        // Only a good list is kept, so a moment Esri is down is not remembered for a day.
        $cached = Cache::get('wayback:releases');
        if (is_array($cached) && $cached !== []) {
            return $cached;
        }

        $response = $this->request()->get((string) config('services.esri.wayback_config'));

        if (! $response->successful()) {
            Log::warning('Wayback release list unavailable.', ['status' => $response->status()]);

            return [];
        }

        $releases = [];
        foreach ((array) $response->json() as $num => $item) {
            if (is_array($item) && preg_match('/(\d{4}-\d{2}-\d{2})/', (string) ($item['itemTitle'] ?? ''), $m) === 1) {
                $releases[] = ['num' => (int) $num, 'date' => $m[1], 'metadata' => (string) ($item['metadataLayerUrl'] ?? '')];
            }
        }
        usort($releases, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));
        Cache::put('wayback:releases', $releases, self::RELEASES_TTL_SECONDS);

        return $releases;
    }

    /**
     * The closest zoom Esri has at this spot for each release — cities go to
     * 19, open land and older pictures often stop at 17. All years are probed
     * together, one zoom level at a time.
     *
     * @param  array<int, array{num: int, date: string, metadata: string}>  $releases  by year
     * @return array<int, int> zoom by year; a year with no picture at all is left out
     */
    private function deepestZooms(array $releases, float $lat, float $lng): array
    {
        $found = [];
        $pending = $releases;

        for ($zoom = self::MAX_ZOOM; $zoom >= self::MIN_ZOOM && $pending !== []; $zoom--) {
            [$x, $y] = self::tileOf($lat, $lng, $zoom);
            $years = array_keys($pending);
            $responses = Http::pool(fn (Pool $pool): array => array_map(
                fn (int $year) => $pool->withHeaders($this->headers())->timeout(self::TIMEOUT_SECONDS)
                    ->get($this->tileUrl($pending[$year]['num'], $zoom, $x, $y)),
                $years,
            ));

            foreach ($years as $i => $year) {
                $response = $responses[$i] ?? null;

                if ($response instanceof Response && $response->successful() && strlen($response->body()) >= self::MIN_TILE_BYTES) {
                    $found[$year] = $zoom;
                    unset($pending[$year]);
                }
            }
        }

        return $found;
    }

    /**
     * When each picture was taken and by which satellite, as far as Esri's
     * metadata says — best effort; a gap just shows the release date alone.
     *
     * @param  list<array{year: int, zoom: int, release: array{num: int, date: string, metadata: string}}>  $picked
     * @return list<array{date: string|null, provider: string|null}>
     */
    private function captureDates(array $picked, float $lat, float $lng): array
    {
        $query = [
            'geometry' => $lng.','.$lat, 'geometryType' => 'esriGeometryPoint', 'inSR' => 4326,
            'spatialRel' => 'esriSpatialRelIntersects', 'outFields' => 'SRC_DATE2,NICE_NAME', 'returnGeometry' => 'false', 'f' => 'json',
        ];

        // Esri's metadata service is often slow; a short wait, and a gap is fine.
        $responses = Http::pool(fn (Pool $pool): array => array_map(
            fn (array $p) => $pool->withHeaders($this->headers())->timeout(self::METADATA_TIMEOUT_SECONDS)
                ->get($p['release']['metadata'].'/'.max(0, min(13, 23 - $p['zoom'])).'/query', $query + $this->keyParam()),
            $picked,
        ));

        return array_map(static function (int $i) use ($responses): array {
            $response = $responses[$i] ?? null;
            $attributes = $response instanceof Response && $response->successful() ? (array) $response->json('features.0.attributes', []) : [];
            $stamp = $attributes['SRC_DATE2'] ?? null;

            return [
                'date' => is_numeric($stamp) ? CarbonImmutable::createFromTimestampMs((float) $stamp)->toDateString() : null,
                'provider' => isset($attributes['NICE_NAME']) ? (string) $attributes['NICE_NAME'] : null,
            ];
        }, array_keys($picked));
    }

    /** @return array{lat: float, lng: float}|null */
    private function centre(Parcel $parcel): ?array
    {
        /** @var \stdClass|null $row */
        $row = DB::selectOne('SELECT ST_Y(ST_Centroid(geom)) AS lat, ST_X(ST_Centroid(geom)) AS lng FROM parcels WHERE id = ? AND geom IS NOT NULL', [$parcel->id]);

        return $row === null || $row->lat === null ? null : ['lat' => (float) $row->lat, 'lng' => (float) $row->lng];
    }

    /** @return array{0: int, 1: int} the Web Mercator tile holding the point */
    private static function tileOf(float $lat, float $lng, int $zoom): array
    {
        $n = 2 ** $zoom;
        $x = (int) floor(($lng + 180) / 360 * $n);
        $y = (int) floor((1 - asinh(tan(deg2rad($lat))) / M_PI) / 2 * $n);

        return [$x, $y];
    }

    private function tileUrl(int $release, int $zoom, int $x, int $y): string
    {
        return str_replace(['{z}', '{y}', '{x}'], [(string) $zoom, (string) $y, (string) $x], $this->tileTemplate($release));
    }

    /** The URL the browser fills in with {z}/{y}/{x}, the key included when there is one. */
    private function tileTemplate(int $release): string
    {
        $key = $this->keyParam();

        return rtrim((string) config('services.esri.wayback_tiles'), '/').'/'.$release.'/{z}/{y}/{x}'
            .($key === [] ? '' : '?'.http_build_query($key));
    }

    /** @return array<string, string> */
    private function keyParam(): array
    {
        $key = (string) config('services.esri.api_key');

        return $key === '' ? [] : ['token' => $key];
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return ['User-Agent' => 'Sukooki/1.0'];
    }

    private function request(): PendingRequest
    {
        return Http::withHeaders($this->headers())->timeout(self::TIMEOUT_SECONDS);
    }
}
