<?php

declare(strict_types=1);

namespace App\Services\Valuation;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * What lies near a parcel — schools, mosques, health care, shops, main
 * roads — from OpenStreetMap through the public Overpass servers, the
 * same free source the owner's calculator used. Kept a month per spot.
 *
 * Each kind scores 100 at or under its ideal distance, falling to 0 at its
 * limit; the overall score is their weighted mean. Straight-line distances.
 */
class NearbyServices
{
    /** @var array<string, array{query: string, ideal: int, limit: int, weight: int}> */
    public const KINDS = [
        'school' => ['query' => 'nwr["amenity"~"^(school|kindergarten)$"]', 'ideal' => 500, 'limit' => 3000, 'weight' => 3],
        'mosque' => ['query' => 'nwr["amenity"="place_of_worship"]["religion"="muslim"]', 'ideal' => 300, 'limit' => 2000, 'weight' => 3],
        'health' => ['query' => 'nwr["amenity"~"^(hospital|clinic|doctors|pharmacy)$"]', 'ideal' => 1000, 'limit' => 5000, 'weight' => 2],
        'shop' => ['query' => 'nwr["shop"~"^(supermarket|convenience|mall)$"]', 'ideal' => 500, 'limit' => 3000, 'weight' => 2],
        'main_road' => ['query' => 'way["highway"~"^(motorway|trunk|primary|secondary)$"]', 'ideal' => 300, 'limit' => 3000, 'weight' => 2],
    ];

    private const RADIUS_M = 5000;

    private const TIMEOUT_SECONDS = 25;

    private const TTL_SECONDS = 2592000;

    /** Public servers are often busy, so all are asked at once and the first good answer is taken. */
    private const SERVERS = [
        'https://overpass-api.de/api/interpreter',
        'https://maps.mail.ru/osm/tools/overpass/api/interpreter',
        'https://overpass.kumi.systems/api/interpreter',
        'https://overpass.private.coffee/api/interpreter',
    ];

    /**
     * @return array{score: int, kinds: array<string, array{distance: int|null, score: int}>}|null null when no server answered
     */
    public function around(float $lat, float $lng): ?array
    {
        $key = sprintf('nearby:%.4f:%.4f', $lat, $lng);
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $elements = $this->fetch($lat, $lng);
        if ($elements === null) {
            return null;
        }

        $result = $this->score($elements, $lat, $lng);
        Cache::put($key, $result, self::TTL_SECONDS);

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $elements
     * @return array{score: int, kinds: array<string, array{distance: int|null, score: int}>}
     */
    private function score(array $elements, float $lat, float $lng): array
    {
        $nearest = array_fill_keys(array_keys(self::KINDS), null);

        foreach ($elements as $el) {
            $tags = (array) ($el['tags'] ?? []);
            $kind = $this->kindOf($tags);

            if ($kind === null) {
                continue;
            }

            // A road is as near as its nearest point, not its middle.
            $points = isset($el['geometry']) && is_array($el['geometry']) ? $el['geometry'] : [['lat' => $el['lat'] ?? null, 'lon' => $el['lon'] ?? null]];
            foreach ($points as $p) {
                if (is_array($p) && is_numeric($p['lat'] ?? null) && is_numeric($p['lon'] ?? null)) {
                    $d = self::metres($lat, $lng, (float) $p['lat'], (float) $p['lon']);
                    $nearest[$kind] = $nearest[$kind] === null ? $d : min($nearest[$kind], $d);
                }
            }
        }

        $kinds = [];
        $weighted = $weights = 0;
        foreach (self::KINDS as $kind => $spec) {
            $d = $nearest[$kind];
            $s = $d === null ? 0 : (int) round(100 * max(0, min(1, ($spec['limit'] - $d) / ($spec['limit'] - $spec['ideal']))));
            $kinds[$kind] = ['distance' => $d === null ? null : (int) round($d), 'score' => $s];
            $weighted += $s * $spec['weight'];
            $weights += $spec['weight'];
        }

        return ['score' => (int) round($weighted / $weights), 'kinds' => $kinds];
    }

    /** @param array<string, mixed> $tags */
    private function kindOf(array $tags): ?string
    {
        $amenity = (string) ($tags['amenity'] ?? '');

        return match (true) {
            in_array($amenity, ['school', 'kindergarten'], true) => 'school',
            $amenity === 'place_of_worship' => 'mosque',
            in_array($amenity, ['hospital', 'clinic', 'doctors', 'pharmacy'], true) => 'health',
            isset($tags['shop']) => 'shop',
            isset($tags['highway']) => 'main_road',
            default => null,
        };
    }

    /** @return list<array<string, mixed>>|null */
    private function fetch(float $lat, float $lng): ?array
    {
        $around = sprintf('(around:%d,%.6f,%.6f)', self::RADIUS_M, $lat, $lng);
        $parts = implode('', array_map(static fn (array $k): string => $k['query'].$around.';', self::KINDS));
        $query = '[out:json][timeout:'.self::TIMEOUT_SECONDS.'];('.$parts.');out center tags;';

        $responses = Http::pool(fn (Pool $pool): array => array_map(
            static fn (string $server) => $pool->asForm()->withHeaders(['User-Agent' => 'Sukooki/1.0'])
                ->timeout(self::TIMEOUT_SECONDS + 5)->post($server, ['data' => $query]),
            self::SERVERS,
        ));

        foreach ($responses as $i => $response) {
            if ($response instanceof Response && $response->successful() && is_array($response->json('elements'))) {
                return array_values((array) $response->json('elements'));
            }
        }

        Log::warning('No Overpass server answered.', ['statuses' => array_map(
            static fn ($r): string => $r instanceof Response ? (string) $r->status() : class_basename($r),
            $responses,
        )]);

        return null;
    }

    private static function metres(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371008.8;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}
