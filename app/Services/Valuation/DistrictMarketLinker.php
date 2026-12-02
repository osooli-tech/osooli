<?php

declare(strict_types=1);

namespace App\Services\Valuation;

use App\Models\District;
use App\Models\DistrictMarketLink;
use App\Models\User;
use App\Support\Market\ArabicKey;
use Illuminate\Support\Facades\DB;

/**
 * Ties our districts to the ministry's. The ministry files a sale under the
 * governorate ("الدرعيه/العمارية"), we under the town ("العمارية"), and two
 * towns can share a district name — so a match is only taken on its own
 * when it cannot be someone else's; the rest are offered for staff to pick.
 */
class DistrictMarketLinker
{
    private const SUGGESTIONS = 12;

    /**
     * The ministry's districts in the same region whose name matches, with
     * how many sales each holds, closest first.
     *
     * @return list<array{city_key: string, district_key: string, city: string, district: string, deals: int, exact: bool}>
     */
    public function suggestions(District $district, ?string $search = null): array
    {
        $district->loadMissing('city.region');
        $regionKey = ArabicKey::of($district->city?->region?->name_ar);
        $wanted = ArabicKey::of($search ?? $district->name_ar);

        if ($wanted === '') {
            return [];
        }

        $rows = DB::table('market_transactions')
            ->where('region_key', $regionKey)
            ->where('district_key', 'like', '%'.$wanted.'%')
            ->selectRaw('city_key, district_key, MIN(city) AS city, MIN(district) AS district, COUNT(*) AS deals')
            ->groupBy('city_key', 'district_key')
            ->orderByDesc('deals')
            ->limit(self::SUGGESTIONS * 3)
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'city_key' => (string) $row->city_key,
                'district_key' => (string) $row->district_key,
                'city' => (string) $row->city,
                'district' => (string) $row->district,
                'deals' => (int) $row->deals,
                'exact' => $row->district_key === $wanted,
            ];
        }
        usort($out, static fn (array $a, array $b): int => [$b['exact'], $b['deals']] <=> [$a['exact'], $a['deals']]);

        return array_slice($out, 0, self::SUGGESTIONS);
    }

    /**
     * Links what can only be this district: an exact name in our own town,
     * or — for a village the ministry files under its governorate — the one
     * exact name in the whole region.
     *
     * @return int links made
     */
    public function autoLink(District $district, ?User $by = null): int
    {
        $district->loadMissing('city');
        $cityKey = ArabicKey::of($district->city?->name_ar);
        $exact = array_values(array_filter($this->suggestions($district), static fn (array $s): bool => $s['exact']));

        $sameTown = array_values(array_filter($exact, static fn (array $s): bool => $s['city_key'] === $cityKey));
        $townIsMinistryCity = DB::table('market_transactions')->where('city_key', $cityKey)->exists();

        $chosen = $sameTown !== [] ? $sameTown : (! $townIsMinistryCity && count($exact) === 1 ? $exact : []);

        foreach ($chosen as $s) {
            $this->link($district, $s['city_key'], $s['district_key'], $by);
        }

        return count($chosen);
    }

    public function link(District $district, string $cityKey, string $districtKey, ?User $by = null): void
    {
        DistrictMarketLink::query()->firstOrCreate(
            ['district_id' => $district->id, 'city_key' => $cityKey, 'district_key' => $districtKey],
            ['linked_by' => $by?->id],
        );
    }
}
