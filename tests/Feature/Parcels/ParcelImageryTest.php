<?php

declare(strict_types=1);

namespace Tests\Feature\Parcels;

use App\Enums\DeedStatus;
use App\Models\Deed;
use App\Models\Owner;
use App\Models\Parcel;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * A parcel's satellite picture year by year, from Esri's Wayback archive:
 * one release per year at the closest zoom Esri has, a year Esri never
 * re-imaged flagged as such, and the API key used only when there is one.
 */
class ParcelImageryTest extends TestCase
{
    use RefreshDatabase;

    private Parcel $parcel;

    private Owner $owner;

    private bool $esriDown = false;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.esri.api_key' => null,
            'services.esri.wayback_config' => 'https://config.wayback.test/waybackconfig.json',
            'services.esri.wayback_tiles' => 'https://tiles.wayback.test/tile',
        ]);
        $this->travelTo('2026-06-01');

        $this->owner = Owner::create(['name' => 'مالك', 'national_id' => '1000000041']);
        $this->parcel = Parcel::create(['parcel_no' => '748', 'geo_id' => 'geo-748', 'plan_id' => Plan::create(['plan_no' => '1'])->id]);
        $deed = Deed::create(['parcel_id' => $this->parcel->id, 'deed_no' => 'D748', 'deed_area' => 500, 'deed_status' => DeedStatus::Updated->value]);
        $deed->owners()->attach($this->owner->id);
        DB::update("UPDATE parcels SET geom = ST_GeomFromText('MULTIPOLYGON(((46.44 24.75, 46.4402 24.75, 46.4402 24.7502, 46.44 24.7502, 46.44 24.75)))', 4326)");

        $this->fakeEsri();
    }

    public function test_each_year_gets_its_last_release_at_the_closest_zoom_esri_has(): void
    {
        $years = $this->staff()->getJson(route('parcels.imagery.timeline', [$this->parcel, 'years' => 5]))
            ->assertOk()
            ->json('years');

        // 2022 and 2026 from the fake archive; 2023 shares 2022's capture day.
        $this->assertSame([2022, 2023, 2026], array_column($years, 'year'));
        $this->assertSame([22002, 23002, 26001], array_column($years, 'release'));
        $this->assertSame([17, 17, 19], array_column($years, 'zoom'));
        $this->assertSame([false, true, false], array_column($years, 'same'));
        $this->assertSame('https://tiles.wayback.test/tile/26001/{z}/{y}/{x}', $years[2]['tiles']);
    }

    public function test_staff_open_the_page_from_the_parcel(): void
    {
        $this->staff()->get(route('parcels.show', $this->parcel))->assertOk()->assertSee(route('parcels.imagery', $this->parcel), false);
        $this->get(route('parcels.imagery', $this->parcel))->assertOk()->assertSee(__('parcels.imagery_show'));
    }

    public function test_staff_without_parcel_access_are_turned_away(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]))
            ->getJson(route('parcels.imagery.timeline', [$this->parcel, 'years' => 5]))
            ->assertForbidden();
    }

    public function test_the_api_key_rides_along_only_when_set(): void
    {
        config(['services.esri.api_key' => 'k-123']);

        $years = $this->staff()->getJson(route('parcels.imagery.timeline', [$this->parcel, 'years' => 5]))->assertOk()->json('years');

        $this->assertStringEndsWith('?token=k-123', $years[0]['tiles']);
        Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'tiles.wayback.test') && str_contains($r->url(), 'token=k-123'));
    }

    public function test_an_owner_sees_the_imagery_of_their_own_parcel_only(): void
    {
        $this->actingAsOwner($this->owner);
        $this->get(route('portal.parcels.imagery', $this->parcel->id))->assertOk()->assertSee(__('parcels.imagery_show'));
        $this->getJson(route('portal.parcels.imagery.timeline', [$this->parcel->id, 'years' => 5]))->assertOk();

        $stranger = Owner::create(['name' => 'غريب', 'national_id' => '1000000042']);
        $this->actingAsOwner($stranger);
        $this->getJson(route('portal.parcels.imagery.timeline', [$this->parcel->id, 'years' => 5]))->assertNotFound();
    }

    public function test_an_unreachable_archive_says_so_and_is_not_remembered(): void
    {
        $this->esriDown = true;

        $this->staff()->getJson(route('parcels.imagery.timeline', [$this->parcel, 'years' => 5]))
            ->assertStatus(503)
            ->assertJson(['message' => __('parcels.imagery_unavailable')]);

        // Nothing kept, so the next request asks Esri again.
        $this->assertFalse(Cache::has('wayback:releases'));
        $this->assertFalse(Cache::has("wayback:{$this->parcel->id}:2022:2026"));
    }

    private function staff(): static
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->givePermissionTo(Permission::findOrCreate('parcels.view', 'web'));

        return $this->actingAs($user);
    }

    /**
     * Releases: 2022 (two), 2023 (two), 2026; tiles exist at 19 only for 2026,
     * at 17 for the rest; capture dates make 2023 a repeat of 2022.
     */
    private function fakeEsri(): void
    {
        $config = [
            '22001' => ['itemTitle' => 'World Imagery (Wayback 2022-03-01)', 'metadataLayerUrl' => 'https://meta.test/m22001'],
            '22002' => ['itemTitle' => 'World Imagery (Wayback 2022-11-01)', 'metadataLayerUrl' => 'https://meta.test/m22002'],
            '23001' => ['itemTitle' => 'World Imagery (Wayback 2023-02-01)', 'metadataLayerUrl' => 'https://meta.test/m23001'],
            '23002' => ['itemTitle' => 'World Imagery (Wayback 2023-12-01)', 'metadataLayerUrl' => 'https://meta.test/m23002'],
            '26001' => ['itemTitle' => 'World Imagery (Wayback 2026-04-01)', 'metadataLayerUrl' => 'https://meta.test/m26001'],
        ];
        $captured = ['m22002' => '2022-05-04', 'm23002' => '2022-05-04', 'm26001' => '2025-08-31'];
        $tile = str_repeat('x', 2000);

        Http::fake(function (Request $request) use ($config, $captured, $tile) {
            if ($this->esriDown) {
                return Http::response('', 503);
            }
            $url = $request->url();

            if (str_contains($url, 'waybackconfig.json')) {
                return Http::response($config);
            }

            if (preg_match('#/tile/(\d+)/(\d+)/#', $url, $m) === 1) {
                $deepest = $m[1] === '26001' ? 19 : 17;

                return (int) $m[2] <= $deepest ? Http::response($tile) : Http::response('', 404);
            }

            if (preg_match('#meta\.test/(m\d+)/#', $url, $m) === 1 && isset($captured[$m[1]])) {
                return Http::response(['features' => [['attributes' => [
                    'SRC_DATE2' => strtotime($captured[$m[1]].' 00:00:00 UTC') * 1000,
                    'NICE_NAME' => 'Vivid',
                ]]]]);
            }

            return Http::response(['features' => []]);
        });
    }
}
