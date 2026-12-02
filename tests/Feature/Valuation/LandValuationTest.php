<?php

declare(strict_types=1);

namespace Tests\Feature\Valuation;

use App\Enums\DeedClass;
use App\Enums\DeedStatus;
use App\Livewire\Valuation\MarketSettings;
use App\Livewire\Valuation\ParcelValuation;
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
use App\Services\Valuation\DistrictMarketLinker;
use App\Services\Valuation\LandValuationService;
use App\Services\Valuation\MojSalesImporter;
use App\Support\Market\ArabicKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Guiding land estimates from the Ministry of Justice's recorded sales:
 * importing them, tying our districts to theirs, and estimating — widening
 * from the district to the governorate, or giving no figure at all.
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

    public function test_no_sales_anywhere_gives_no_figure(): void
    {
        $r = app(LandValuationService::class)->estimate($this->parcel->fresh());

        $this->assertSame('no_sales', $r['status']);
        $this->assertNull($r['value']);
    }

    public function test_staff_add_listings_and_each_estimate_is_kept(): void
    {
        $staff = User::factory()->create(['is_active' => true]);
        $staff->givePermissionTo(Permission::findOrCreate('parcels.view', 'web'));

        Livewire::actingAs($staff)->test(ParcelValuation::class, ['parcelId' => $this->parcel->id, 'mode' => 'staff'])
            ->call('addListing')
            ->set('listings.0.price', '1000000')
            ->set('listings.0.area', '1000')
            ->call('run')
            ->assertHasNoErrors();

        $valuation = Valuation::query()->sole();
        $this->assertSame($staff->id, $valuation->user_id);
        // One listing alone, less the 5% negotiation discount.
        $this->assertEquals(950, $valuation->result['base_ppm']);
    }

    public function test_an_owner_estimates_their_own_parcel_only_and_only_where_values_are_shown(): void
    {
        $this->sales('الدرعيه', 'العمارية', 10);
        $this->link();

        $this->actingAsOwner($this->owner)->get(route('portal.parcels.valuation', $this->parcel->id))->assertOk()->assertSee(__('valuation.run'));

        $stranger = Owner::create(['name' => 'غريب', 'national_id' => '1000000052']);
        $this->actingAsOwner($stranger)->get(route('portal.parcels.valuation', $this->parcel->id))->assertNotFound();

        PortalSetting::query()->create(['linked_parcels' => [PortalSetting::SHOW_VALUE => false]]);
        $this->actingAsOwner($this->owner)->get(route('portal.parcels.valuation', $this->parcel->id))->assertNotFound();
    }

    public function test_only_staff_who_manage_valuations_open_the_links_page(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]))->get(route('valuation.settings'))->assertForbidden();

        $manager = User::factory()->create(['is_active' => true]);
        $manager->givePermissionTo(Permission::findOrCreate('valuations.manage', 'web'));
        $this->sales('الدرعيه', 'العمارية', 3);

        Livewire::actingAs($manager)->test(MarketSettings::class)->call('autoLinkAll');
        $this->assertSame(1, DistrictMarketLink::query()->count());
    }

    private function link(): void
    {
        DistrictMarketLink::query()->create(['district_id' => $this->amariya->id, 'city_key' => 'درعيه', 'district_key' => 'عماريه']);
    }

    private function sales(string $city, string $district, int $count, float $ppm = 800): void
    {
        static $ref = 1000;
        for ($i = 0; $i < $count; $i++) {
            MarketTransaction::query()->create([
                'source' => 'moj', 'ref_no' => (string) $ref++, 'region' => 'منطقة الرياض', 'city' => $city, 'district' => $district,
                'region_key' => ArabicKey::of('منطقة الرياض'), 'city_key' => ArabicKey::of($city), 'district_key' => ArabicKey::of($district),
                'classification' => 'سكني', 'deal_date' => '2026-03-01', 'price' => $ppm * 1000, 'area' => 1000, 'price_per_m2' => $ppm,
            ]);
        }
    }
}
