<?php

declare(strict_types=1);

namespace Tests\Feature\Valuation;

use App\Enums\DeedClass;
use App\Enums\DeedStatus;
use App\Models\City;
use App\Models\Country;
use App\Models\Deed;
use App\Models\District;
use App\Models\DistrictMarketLink;
use App\Models\MarketTransaction;
use App\Models\Owner;
use App\Models\Parcel;
use App\Models\Plan;
use App\Models\PortalSetting;
use App\Models\Region;
use App\Models\User;
use App\Models\Valuation;
use App\Services\Owner\OwnerInsightsService;
use App\Services\Valuation\DistrictMarketLinker;
use App\Services\Valuation\LandValuationService;
use App\Services\Valuation\MojSalesImporter;
use App\Services\Valuation\RegaIndicatorsImporter;
use App\Services\Valuation\ValuationRecorder;
use App\Support\Market\ArabicKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * The valuation calculator under "الخدمات": the ministry's recorded sales
 * imported and tied to our districts, the district price worked out from
 * them, and the calculator fed with the parcels each person may see.
 */
class LandValuationTest extends TestCase
{
    use RefreshDatabase;

    private Region $region;

    private District $amariya;

    private Parcel $parcel;

    private Owner $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-01');
        Http::fake(['*' => Http::response(['elements' => []])]);

        $country = Country::create(['name_ar' => 'السعودية']);
        $this->region = Region::create(['country_id' => $country->id, 'name_ar' => 'منطقة الرياض']);
        $diriyah = City::create(['region_id' => $this->region->id, 'name_ar' => 'الدرعية']);
        $this->amariya = District::create(['city_id' => $diriyah->id, 'name_ar' => 'العمارية']);

        $this->owner = Owner::create(['name' => 'مالك', 'national_id' => '1000000051']);
        $this->parcel = Parcel::create(['parcel_no' => '9', 'geo_id' => 'geo-9', 'plan_id' => Plan::create(['plan_no' => '1', 'district_id' => $this->amariya->id])->id]);
        $deed = Deed::create(['parcel_id' => $this->parcel->id, 'deed_no' => 'D9', 'deed_area' => 1000, 'deed_status' => DeedStatus::Updated->value, 'deed_class' => DeedClass::Residential->value]);
        $deed->owners()->attach($this->owner->id);
    }

    public function test_a_ministry_file_is_read_and_reading_it_twice_changes_nothing(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'moj');
        file_put_contents($file, "\u{FEFF}المنطقة,المدينة,المدينة / الحي,الرقم المرجعي للصفقة,تاريخ الصفقة ميلادي,تاريخ الصفقة هجري,تصنيف العقار,عدد العقارات,السعر,المساحة\n"
            ."منطقة الرياض,الدرعيه,الدرعيه/ حى العمارية ,100,2025/10/01,1447/04/09,سكني,1,\"500,000\",\"1,000.00\"\n"
            ."منطقة الرياض,الدرعيه,الدرعيه/العمارية,101,2025/10/02,1447/04/10,سكني,3,\"900,000\",900\n"   // several properties: out
            ."منطقة الرياض,الدرعيه,الدرعيه/العمارية,102,2025/10/03,1447/04/11,سكني,1,0,500\n");           // no price: out

        $importer = app(MojSalesImporter::class);
        $this->assertSame(['read' => 3, 'kept' => 1, 'skipped' => 2], $importer->import($file));
        $importer->import($file);

        $deal = MarketTransaction::query()->sole();
        $this->assertSame('عماريه', $deal->district_key);
        $this->assertSame('درعيه', $deal->city_key);
        $this->assertEquals(500, (float) $deal->price_per_m2);
        unlink($file);
    }

    public function test_the_older_layout_is_read_and_only_land_is_kept(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'moj');
        file_put_contents($file, 'رقم مرجعي,المنطقة,المدينة,الحي,المخطط,رقم القطعة,التاريخ,تصنيف العقار,نوع العقار,عدد العقارات,السعر بالريال السعودي,المساحة ,سعر المتر المربع
'
            .'200,منطقة الرياض,الافلاج,حي/الريان,مخطط/872, قطعة 1500,3/15/2023,سكني,قطعة أرض,1,60000,600.0,100
'
            .'201,منطقة الرياض,الافلاج,حي/الريان,مخطط/872, شقة 3,3/15/2023,سكني,شقة,1,500000,150.0,3333
');

        $this->assertSame(1, app(MojSalesImporter::class)->import($file)['kept']);
        $deal = MarketTransaction::query()->sole();
        $this->assertSame('ريان', $deal->district_key);
        $this->assertSame('2023-03-15', $deal->deal_date->toDateString());
        unlink($file);
    }

    public function test_the_authoritys_indicators_are_read_in_either_layout_with_land_named_one_way(): void
    {
        $older = tempnam(sys_get_temp_dir(), 'rega');
        file_put_contents($older, "\u{FEFF}السنة,الربع,الربع ,المنطقة,المدينة,الحي,نوع العقار,تصنيف العقار,عدد الصكوك ,قيمة الصفقات,المساحة M2,متوسط سعر المتر\n"
            ."2024,4,الربع الرابع ,الرياض,الرياض,الملقا,قطعة أرض-سكنى,,10,5000000,1000,5000\n");
        $newer = tempnam(sys_get_temp_dir(), 'rega');
        file_put_contents($newer, "السنة,الربع,المنطقة,المدينة,النوع,الاستخدام,عدد الصفقات,مجموع قيم الصفقات ر.س,مجموع المساحاتM2,متوسط سعر المتر ر.س\n"
            ."2026,1,الرياض,الرياض,أرض,سكني,20,8000000,2000,4000\n"
            ."2026,1,الرياض,الرياض,فيلا,سكني,0,0,0,NULL\n");

        $importer = app(RegaIndicatorsImporter::class);
        $this->assertSame(1, $importer->import($older)['kept']);
        $this->assertSame(1, $importer->import($newer)['kept']);
        $importer->import($newer);

        $rows = DB::table('market_indicators')->orderBy('year')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(['أرض', 'أرض'], $rows->pluck('property_type')->all());
        $this->assertSame(['سكني', 'سكني'], $rows->pluck('land_use')->all());
        $this->assertSame('ملقا', $rows[0]->district_key);
        unlink($older);
        unlink($newer);
    }

    public function test_place_names_meet_whatever_the_spelling(): void
    {
        $this->assertSame(ArabicKey::of('حى العمارية'), ArabicKey::of('العماريه'));
        $this->assertSame(ArabicKey::of('بطين-1'), ArabicKey::of('البطين'));
        $this->assertSame(ArabicKey::of('الضلفعة'), ArabicKey::of('ضلفعة-2'));
    }

    public function test_a_village_filed_under_its_governorate_links_itself_but_a_shared_name_waits_for_staff(): void
    {
        $this->sales('الدرعيه', 'العمارية', 3);
        $linker = app(DistrictMarketLinker::class);

        $this->assertSame(1, $linker->autoLink($this->amariya));
        $this->assertDatabaseHas('district_market_links', ['district_id' => $this->amariya->id, 'city_key' => 'درعيه', 'district_key' => 'عماريه']);

        // "بدر" in our town of Unaizah must not take the "بدر" of another governorate.
        $unaizah = City::create(['region_id' => $this->region->id, 'name_ar' => 'عنيزة']);
        $badr = District::create(['city_id' => $unaizah->id, 'name_ar' => 'بدر']);
        $this->sales('عنيزه', 'الوهلان', 1);
        $this->sales('البكيريه', 'بدر', 5);
        $this->assertSame(0, $linker->autoLink($badr));
    }

    public function test_enough_sales_in_the_district_give_a_district_estimate(): void
    {
        $this->sales('الدرعيه', 'العمارية', 10, 1000);
        $this->link();

        $r = app(LandValuationService::class)->estimate($this->parcel->fresh());

        $this->assertSame('ok', $r['status']);
        $this->assertSame('district', $r['basis']);
        $this->assertSame(10, $r['deals']);
        $this->assertEqualsWithDelta(1000, $r['ppm']['mid'], 60);   // a few months of growth on top
        $this->assertEqualsWithDelta($r['ppm']['mid'] * 1000, $r['value']['mid'], 1000);
    }

    public function test_too_few_in_the_district_widens_to_the_governorate_with_low_confidence(): void
    {
        $this->sales('الدرعيه', 'العمارية', 2);
        $this->sales('الدرعيه', 'الوصيل', 10);
        $this->link();

        $r = app(LandValuationService::class)->estimate($this->parcel->fresh());

        $this->assertSame('governorate', $r['basis']);
        $this->assertSame('low', $r['confidence']);
    }

    public function test_the_look_back_starts_at_the_last_recorded_year_and_widens_only_when_it_is_thin(): void
    {
        // Ten sales in the year that ends with the last one on record, and older ones beside them.
        $this->travelTo('2027-01-02');
        $this->sales('الدرعيه', 'العمارية', 10, 1000, '2026-03-01');
        $this->sales('الدرعيه', 'العمارية', 10, 1000, '2024-06-01');
        $this->link();

        $year = app(LandValuationService::class)->districtReference($this->parcel->fresh());
        $this->assertSame(10, $year['n']);
        $this->assertSame(__('valuation.reference_period_district', ['until' => '2026-03']), $year['period']);

        // Only three in that year: two years are read, and the text says so.
        MarketTransaction::query()->where('deal_date', '2026-03-01')->limit(7)->get()->each->delete();
        $wider = app(LandValuationService::class)->districtReference($this->parcel->fresh());
        $this->assertSame(__('valuation.reference_period_widened', ['months' => 24, 'until' => '2026-03']), $wider['period']);
    }

    public function test_the_district_card_reads_the_calculators_sales_and_never_a_whole_governorates(): void
    {
        app()->setLocale('ar');
        $this->parcel->update(['m_price' => 1200]);
        $this->sales('الدرعيه', 'العمارية', 2);
        $this->sales('الدرعيه', 'الوصيل', 10);
        $this->link();
        $service = app(LandValuationService::class);

        $this->assertSame('governorate', $service->districtReference($this->parcel->fresh())['basis']);
        $this->assertNull($service->districtMarket($this->parcel->fresh()));
        $this->assertNull(app(OwnerInsightsService::class)->for($this->owner)['priceComparison'][0]['market']);

        Cache::flush();
        $this->sales('الدرعيه', 'العمارية', 10, 1000);
        $reference = app(LandValuationService::class)->districtReference($this->parcel->fresh());
        $card = app(OwnerInsightsService::class)->for($this->owner)['priceComparison'][0];
        $this->assertEquals($reference['p'], $card['market']);
        $this->assertSame($reference['n'], $card['comparables']);
        $this->actingAsOwner($this->owner)->get(route('portal.parcels.show', $this->parcel))->assertOk()
            ->assertSee(__('portal.price_compare_basis', ['count' => $reference['n'], 'period' => $reference['period']]));
    }

    public function test_the_recorded_value_and_the_estimate_are_shown_apart_with_their_sources(): void
    {
        app()->setLocale('ar');
        $this->parcel->update(['m_price' => 900, 'parcel_price' => 900000]);
        $save = fn (?int $ownerId, float $value) => Valuation::query()->create(['parcel_id' => $this->parcel->id, 'owner_id' => $ownerId, 'confidence' => 'medium', 'basis' => 'calculator', 'price_per_m2' => $value / 1000, 'value' => $value, 'inputs' => [], 'result' => []]);
        $save($this->owner->id, 1100000);
        $save(Owner::create(['name' => 'مالك سابق', 'national_id' => '1000000054'])->id, 7777777);

        $this->actingAsOwner($this->owner)->get(route('portal.parcels.show', $this->parcel))->assertOk()
            ->assertSee('900,000')->assertSee(__('valuation.recorded_from_file', ['date' => '2026-06-01']))
            ->assertSee('1,100,000')->assertSee(__('valuation.values_gap', ['pct' => 22]))
            ->assertDontSee('7,777,777');

        // Once staff adopt an estimate, the recorded value names the calculator as its source.
        $editor = User::factory()->create(['is_active' => true]);
        app(ValuationRecorder::class)->adopt($this->parcel->fresh(), ['value' => 950000, 'ppm' => 950, 'area' => 1000, 'confidence' => 'medium'], $editor->id, null, null);
        $sources = app(ValuationRecorder::class)->sources($this->parcel->fresh(), [$this->owner->id]);
        $this->assertSame(__('valuation.recorded_from_calculator', ['date' => '2026-06-01']), $sources['recorded']['text']);
        $this->assertNull($sources['estimate']);
    }

    public function test_no_sales_anywhere_gives_no_figure(): void
    {
        $r = app(LandValuationService::class)->estimate($this->parcel->fresh());

        $this->assertSame('no_sales', $r['status']);
        $this->assertNull($r['value']);
    }

    public function test_staff_open_the_calculator_under_services_and_pick_a_parcel(): void
    {
        $this->parcelShape();
        $this->sales('الدرعيه', 'العمارية', 10, 1000);
        $this->link();
        $staff = User::factory()->create(['is_active' => true]);
        $staff->givePermissionTo(Permission::findOrCreate('parcels.view', 'web'));
        $this->actingAs($staff);

        $this->get(route('services.valuation'))->assertOk()->assertSee(route('services.valuation.calculator'), false);
        $this->get(route('services.valuation.calculator'))->assertOk()->assertSee('skParcel', false)->assertSee(route('services.valuation.parcels'), false);

        $list = $this->getJson(route('services.valuation.parcels', ['q' => 'العمارية']))->assertOk()->json();
        $this->assertSame([$this->parcel->id], array_column($list, 'id'));

        $map = $this->getJson(route('services.valuation.map'))->assertOk()->json('features');
        $this->assertSame([$this->parcel->id], array_column(array_column($map, 'properties'), 'id'));

        $d = $this->getJson(route('services.valuation.parcel', $this->parcel))->assertOk()->json();
        $this->assertSame('العمارية', $d['district']);
        $this->assertCount(5, $d['ring']);   // closed; the calculator drops the repeat itself
        $this->assertEqualsWithDelta(24.7501, $d['ring'][0][0], 0.001);   // [lat, lon], as the calculator reads it
        $this->assertSame(10, $d['price']['n']);
        $this->assertEqualsWithDelta(1000, $d['price']['p'], 80);
    }

    public function test_the_calculators_map_queries_run_from_our_server_and_are_kept(): void
    {
        $staff = User::factory()->create(['is_active' => true]);
        $staff->givePermissionTo(Permission::findOrCreate('parcels.view', 'web'));
        $q = '[out:json][timeout:25];nwr["amenity"="hospital"](around:3000,24.75,46.44);out center;';

        $this->actingAs($staff)->postJson(route('services.valuation.overpass'), ['q' => $q])->assertOk()->assertJsonPath('elements', []);
        $sent = count(Http::recorded());
        $this->assertGreaterThan(0, $sent);

        // Asked again: answered from what was kept, nothing sent.
        $this->postJson(route('services.valuation.overpass'), ['q' => $q])->assertOk();
        $this->assertCount($sent, Http::recorded());

        $this->postJson(route('services.valuation.overpass'), ['q' => 'not a query'])->assertStatus(422);
    }

    public function test_a_falling_market_brings_older_sales_down_not_up(): void
    {
        // A year at 1,000 a metre, then a year at 800: a 20% fall.
        foreach (['2024-02-01', '2024-05-01', '2024-08-01', '2024-11-01'] as $date) {
            $this->sales('الدرعيه', 'العمارية', 20, 1000, $date);
        }
        foreach (['2025-02-01', '2025-05-01', '2025-08-01', '2025-11-01'] as $date) {
            $this->sales('الدرعيه', 'العمارية', 20, 800, $date);
        }
        $this->link();

        $ref = app(LandValuationService::class)->districtReference($this->parcel->fresh());

        $this->assertSame(-20.0, $ref['trend']['year_change']);
        $this->assertSame('governorate', $ref['trend']['scope']);
        // The 2024 sales are read at today's lower level, not lifted by a steady growth.
        $this->assertEqualsWithDelta(800, $ref['p'], 1);
    }

    public function test_staff_save_an_estimate_and_only_editors_adopt_it_as_the_price(): void
    {
        $figures = ['value' => 950000, 'ppm' => 950, 'area' => 1000, 'low' => 800000, 'high' => 1100000, 'confidence' => 'medium', 'district_ppm' => 1000, 'deals' => 12, 'trend' => -5.5];
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo(Permission::findOrCreate('parcels.view', 'web'));

        $this->actingAs($viewer)->postJson(route('services.valuation.save', $this->parcel), $figures)->assertOk();
        $this->assertSame(950000.0, (float) Valuation::query()->sole()->value);
        $this->postJson(route('services.valuation.adopt', $this->parcel), $figures)->assertForbidden();
        $this->assertNull($this->parcel->fresh()->m_price);

        $editor = User::factory()->create(['is_active' => true]);
        $editor->givePermissionTo([Permission::findOrCreate('parcels.view', 'web'), Permission::findOrCreate('parcels.edit', 'web')]);
        $this->actingAs($editor)->postJson(route('services.valuation.adopt', $this->parcel), $figures)->assertOk();

        $parcel = $this->parcel->fresh();
        $this->assertEquals(950, (float) $parcel->m_price);
        $this->assertEquals(950000, (float) $parcel->parcel_price);
        $this->assertDatabaseHas('audit_logs', ['action' => 'valuation.adopt', 'target_id' => $this->parcel->id, 'user_id' => $editor->id]);

        $this->postJson(route('services.valuation.save', $this->parcel), ['value' => 'x'])->assertUnprocessable();
    }

    public function test_an_owner_saves_an_estimate_of_their_own_parcel_only(): void
    {
        $figures = ['value' => 950000, 'ppm' => 950, 'area' => 1000, 'confidence' => 'low'];
        $this->actingAsOwner($this->owner)->postJson(route('portal.services.valuation.save', $this->parcel->id), $figures)->assertOk();
        $this->assertSame($this->owner->id, Valuation::query()->sole()->owner_id);

        $this->actingAsOwner(Owner::create(['name' => 'غريب', 'national_id' => '1000000053']))
            ->postJson(route('portal.services.valuation.save', $this->parcel->id), $figures)->assertNotFound();
    }

    public function test_staff_without_parcel_access_get_no_parcels(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]))
            ->getJson(route('services.valuation.parcels'))->assertForbidden();
    }

    public function test_an_owner_values_their_own_parcels_only_and_only_where_values_are_shown(): void
    {
        $this->parcelShape();
        $this->actingAsOwner($this->owner);
        $this->get(route('portal.services.valuation'))->assertOk()->assertSee(route('portal.services.valuation.calculator'), false);
        $this->assertSame([$this->parcel->id], array_column($this->getJson(route('portal.services.valuation.parcels'))->json(), 'id'));
        $this->getJson(route('portal.services.valuation.parcel', $this->parcel->id))->assertOk()->assertJsonPath('price', null);

        $stranger = Owner::create(['name' => 'غريب', 'national_id' => '1000000052']);
        $this->actingAsOwner($stranger);
        $this->getJson(route('portal.services.valuation.parcels'))->assertOk()->assertExactJson([]);
        $this->getJson(route('portal.services.valuation.map'))->assertOk()->assertJsonCount(0, 'features');
        $this->getJson(route('portal.services.valuation.parcel', $this->parcel->id))->assertNotFound();

        PortalSetting::query()->create(['linked_parcels' => [PortalSetting::SHOW_VALUE => false]]);
        $this->actingAsOwner($this->owner)->get(route('portal.services.valuation'))->assertNotFound();
    }

    private function parcelShape(): void
    {
        DB::update("UPDATE parcels SET geom = ST_GeomFromText('MULTIPOLYGON(((46.44 24.75, 46.4402 24.75, 46.4402 24.7502, 46.44 24.7502, 46.44 24.75)))', 4326) WHERE id = ?", [$this->parcel->id]);
    }

    private function link(): void
    {
        DistrictMarketLink::query()->create(['district_id' => $this->amariya->id, 'city_key' => 'درعيه', 'district_key' => 'عماريه']);
    }

    private function sales(string $city, string $district, int $count, float $ppm = 800, string $date = '2026-03-01'): void
    {
        static $ref = 1000;
        for ($i = 0; $i < $count; $i++) {
            MarketTransaction::query()->create([
                'source' => 'moj', 'ref_no' => (string) $ref++, 'region' => 'منطقة الرياض', 'city' => $city, 'district' => $district,
                'region_key' => ArabicKey::of('منطقة الرياض'), 'city_key' => ArabicKey::of($city), 'district_key' => ArabicKey::of($district),
                'classification' => 'سكني', 'deal_date' => $date, 'price' => $ppm * 1000, 'area' => 1000, 'price_per_m2' => $ppm,
            ]);
        }
    }
}
