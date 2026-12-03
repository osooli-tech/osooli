<?php

declare(strict_types=1);

namespace App\Services\Valuation;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Runs the valuation calculator's OpenStreetMap queries from our server:
 * every public Overpass server is asked at once, a failed round is tried
 * once more, and a good answer is kept a month — so the nearest hospital,
 * school or street comes back even when the public servers are busy.
 *
 * Only read-only JSON queries of a modest size are passed on.
 */
class OverpassProxy
{
    public const MAX_QUERY_LENGTH = 4000;

    private const SERVERS = [
        'https://overpass-api.de/api/interpreter',
        'https://maps.mail.ru/osm/tools/overpass/api/interpreter',
        'https://overpass.kumi.systems/api/interpreter',
        'https://overpass.private.coffee/api/interpreter',
    ];

    /** The calculator's own queries ask the server for up to 30 s. */
    private const TIMEOUT_SECONDS = 35;

    /** Two rounds of waiting fit inside this; the host's default limit may be shorter. */
    private const TIME_LIMIT_SECONDS = 90;

    private const ROUNDS = 2;

    private const TTL_SECONDS = 2592000;

    public static function accepts(string $query): bool
    {
        return strlen($query) <= self::MAX_QUERY_LENGTH && str_starts_with(ltrim($query), '[out:json]');
    }

    /** @return array<string, mixed>|null the server's JSON, or null when none answered */
    public function query(string $query): ?array
    {
        $key = 'overpass:'.md5($query);
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }

        if (function_exists('set_time_limit')) {
            set_time_limit(self::TIME_LIMIT_SECONDS);
        }

        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $responses = Http::pool(fn (Pool $pool): array => array_map(
                static fn (string $server) => $pool->asForm()->withHeaders(['User-Agent' => 'Sukooki/1.0'])
                    ->timeout(self::TIMEOUT_SECONDS)->post($server, ['data' => $query]),
                self::SERVERS,
            ));

            foreach ($responses as $response) {
                $json = $response instanceof Response && $response->successful() ? $response->json() : null;

                // A server that ran out of time says so in "remark" with an empty answer.
                if (is_array($json) && is_array($json['elements'] ?? null) && ! ($json['elements'] === [] && isset($json['remark']))) {
                    Cache::put($key, $json, self::TTL_SECONDS);

                    return $json;
                }
            }
        }

        Log::warning('No Overpass server answered the calculator.', ['query_length' => strlen($query)]);

        return null;
    }
}
