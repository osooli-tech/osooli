<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Enums\DeedStatus;
use App\Livewire\Portal\ParcelIndex;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\Country;
use App\Models\Deed;
use App\Models\District;
use App\Models\Owner;
use App\Models\Parcel;
use App\Models\ParcelBoundary;
use App\Models\ParcelPhoto;
use App\Models\Plan;
use App\Models\Region;
use App\Models\SurveyDecision;
use App\Services\Owner\OwnerInsightsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The portal's whole point: an owner can only ever reach their own parcels,
 * the same rule OwnerParcelQuery already enforces for the mobile API.
 */
class PortalParcelsTest extends TestCase
{
    use RefreshDatabase;

    private Owner $owner;

    private Owner $otherOwner;

    private Parcel $ownedParcel;

    private Parcel $foreignParcel;

    protected function setUp(): void
    {
        parent::setUp();

        $country = Country::create(['name_ar' => 'السعودية']);
        $region = Region::create(['country_id' => $country->id, 'name_ar' => 'الرياض']);
        $city = City::create(['region_id' => $region->id, 'name_ar' => 'الدرعية']);
        $district = District::create(['city_id' => $city->id, 'name_ar' => 'العمارية']);
        $plan = Plan::create(['plan_no' => '25', 'district_id' => $district->id]);

        $this->owner = Owner::create(['name' => 'مالك تجريبي', 'national_id' => '1000000001']);
        $this->otherOwner = Owner::create(['name' => 'مالك آخر', 'national_id' => '1000000002']);

        $this->ownedParcel = $this->makeParcel($plan->id, '101', 'geo-101', $this->owner);
        $this->foreignParcel = $this->makeParcel($plan->id, '202', 'geo-202', $this->otherOwner);
    }

    public function test_the_parcel_list_shows_only_the_signed_in_owners_parcels(): void
    {
        $response = $this->actingAsOwner($this->owner)->get(route('portal.parcels.index'));

        // parcel_no alone is too short to assert on reliably here — "202" is
        // also a substring of any 2026 date the page renders. deed_no doesn't collide.
        $response->assertOk()
            ->assertSee('deed-101')
            ->assertDontSee('deed-202');
    }

    public function test_an_owner_can_open_their_own_parcel(): void
    {
        $this->actingAsOwner($this->owner)
            ->get(route('portal.parcels.show', $this->ownedParcel))
            ->assertOk();
    }

    public function test_an_owner_names_a_parcel_and_finds_it_by_that_name_or_its_district(): void
    {
        $this->actingAsOwner($this->owner)
            ->put(route('portal.parcels.name.update', $this->ownedParcel), ['name' => ' مزرعة الخال '])
            ->assertRedirect(route('portal.parcels.show', $this->ownedParcel));
        $this->get(route('portal.parcels.show', $this->ownedParcel))->assertSee('مزرعة الخال');

        Livewire::test(ParcelIndex::class)
            ->set('search', 'الخال')->assertSee('deed-101')->assertSee(__('portal.search_result', ['count' => 1, 'area' => number_format((float) $this->ownedParcel->latestDeed?->deed_area)]))
            ->set('search', 'العمارية')->assertSee('deed-101')->assertDontSee('deed-202')
            ->set('search', 'حي غير موجود')->assertDontSee('deed-101');

        // Nobody else sees the name, or may set one here.
        Deed::where('parcel_id', $this->ownedParcel->id)->firstOrFail()->owners()->attach($this->otherOwner->id);
        $this->actingAsOwner($this->otherOwner)->get(route('portal.parcels.show', $this->ownedParcel))->assertOk()->assertDontSee('مزرعة الخال');
        Livewire::test(ParcelIndex::class)->set('search', 'الخال')->assertDontSee('deed-101');
        $this->actingAsOwner($this->owner)->put(route('portal.parcels.name.update', $this->foreignParcel), ['name' => 'x'])->assertNotFound();

        $this->put(route('portal.parcels.name.update', $this->ownedParcel), ['name' => ''])->assertRedirect();
        $this->assertDatabaseCount('parcel_names', 0);
    }

    public function test_each_area_names_its_source_its_date_and_how_far_it_is_from_the_deed(): void
    {
        ParcelBoundary::updateOrCreate(['parcel_id' => $this->ownedParcel->id], ['measured_area' => 450, 'survey_date' => '1447-01-05']);
        Deed::where('parcel_id', $this->ownedParcel->id)->update(['deed_area' => 500]);

        app()->setLocale('ar');
        $this->actingAsOwner($this->owner)->get(route('portal.parcels.show', $this->ownedParcel))->assertOk()
            ->assertSee(__('portal.area_source_deed', ['no' => 'deed-101']))
            ->assertSee(__('portal.area_dated', ['date' => '1447-01-05']))
            ->assertSee(__('portal.area_under_deed', ['area' => '50.0', 'pct' => '10.0']))
            ->assertSee(__('portal.area_ask_review'));
    }

    public function test_an_owner_cannot_reach_another_owners_parcel(): void
    {
        $this->actingAsOwner($this->owner)
            ->get(route('portal.parcels.show', $this->foreignParcel))
            ->assertNotFound();
    }

    public function test_the_map_feed_only_carries_the_signed_in_owners_parcels(): void
    {
        $response = $this->actingAsOwner($this->owner)
            ->getJson(route('portal.geo.parcels'))
            ->assertOk();

        $geoIds = collect($response->json('features'))->pluck('properties.geo_id');

        $this->assertTrue($geoIds->contains('geo-101'));
        $this->assertFalse($geoIds->contains('geo-202'));
        // Every parcel carries its 3D category, so the type view never falls back blindly.
        $this->assertNotNull($response->json('features.0.properties.massing'));
    }

    public function test_an_owner_can_open_their_own_parcels_twin(): void
    {
        $this->actingAsOwner($this->owner)
            ->get(route('portal.parcels.twin', $this->ownedParcel))
            ->assertOk();
    }

    public function test_an_owner_cannot_reach_another_owners_twin(): void
    {
        $this->actingAsOwner($this->owner)
            ->get(route('portal.parcels.twin', $this->foreignParcel))
            ->assertNotFound();
    }

    public function test_printing_the_owners_own_parcel_returns_a_pdf(): void
    {
        $response = $this->actingAsOwner($this->owner)
            ->get(route('portal.parcels.print', $this->ownedParcel));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_an_owner_cannot_print_another_owners_parcel(): void
    {
        $this->actingAsOwner($this->owner)
            ->get(route('portal.parcels.print', $this->foreignParcel))
            ->assertNotFound();
    }

    public function test_an_owner_can_request_a_change_on_their_own_parcel(): void
    {
        $this->actingAsOwner($this->owner)
            ->post(route('portal.parcels.modification-requests.store', $this->ownedParcel), [
                'field_name' => 'asset_type',
                'new_value' => 'شقة',
            ])
            ->assertRedirect(route('portal.parcels.show', $this->ownedParcel));

        $this->assertDatabaseHas('modification_requests', [
            'parcel_id' => $this->ownedParcel->id,
            'requested_by' => $this->owner->id,
            'field_name' => 'asset_type',
            'new_value' => 'شقة',
            'status' => 'pending',
        ]);
    }

    public function test_an_owner_cannot_request_a_change_on_another_owners_parcel(): void
    {
        $this->actingAsOwner($this->owner)
            ->post(route('portal.parcels.modification-requests.store', $this->foreignParcel), [
                'field_name' => 'asset_type',
                'new_value' => 'شقة',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('modification_requests', 0);
    }

    public function test_a_change_request_only_accepts_the_editable_fields(): void
    {
        $this->actingAsOwner($this->owner)
            ->post(route('portal.parcels.modification-requests.store', $this->ownedParcel), [
                'field_name' => 'parcel_no',
                'new_value' => '999',
            ])
            ->assertSessionHasErrors('field_name');
    }

    public function test_the_documents_feed_is_scoped_to_the_owner(): void
    {
        $this->actingAsOwner($this->owner)
            ->getJson(route('portal.parcels.documents', $this->ownedParcel))
            ->assertOk()
            ->assertJsonStructure(['documents', 'images']);

        $this->actingAsOwner($this->owner)
            ->getJson(route('portal.parcels.documents', $this->foreignParcel))
            ->assertNotFound();
    }

    public function test_the_documents_requests_and_profile_pages_open(): void
    {
        foreach (['portal.documents.index', 'portal.modification-requests.index', 'portal.profile'] as $name) {
            $this->actingAsOwner($this->owner)->get(route($name))->assertOk();
        }
    }

    public function test_an_owner_can_update_their_contact_details_but_not_their_identity(): void
    {
        $this->actingAsOwner($this->owner)
            ->put(route('portal.profile.update'), [
                'name' => 'اسم جديد',
                'email' => 'new@example.com',
                'whatsapp' => '0500000000',
                'national_id' => '9999999999',
            ])
            ->assertRedirect(route('portal.profile'));

        $fresh = $this->owner->fresh();
        $this->assertSame('اسم جديد', $fresh->name);
        $this->assertSame('new@example.com', $fresh->email);
        $this->assertSame('1000000001', $fresh->national_id);
    }

    public function test_the_map_boundaries_feed_is_available_to_a_signed_in_owner(): void
    {
        $this->actingAsOwner($this->owner)
            ->getJson(route('portal.geo.boundaries', 'districts'))
            ->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');
    }

    public function test_the_dashboard_insights_count_only_the_owners_own_parcels(): void
    {
        $insights = app(OwnerInsightsService::class)->for($this->owner);

        $this->assertSame(1, $insights['portfolio']['parcels']);
        $this->assertSame(['101'], array_column($insights['topParcels'], 'parcel_no'));
        $this->assertSame(1000.0, $insights['portfolio']['area']);
    }

    public function test_each_problem_is_an_alert_of_its_own_leading_to_the_parcel(): void
    {
        ParcelBoundary::create(['parcel_id' => $this->ownedParcel->id, 'matches_deed' => false]);

        $alerts = collect(app(OwnerInsightsService::class)->for($this->owner->fresh())['alerts'])->keyBy('key');

        foreach (['boundary_mismatch', 'no_qrar_no', 'no_survey_document', 'no_deed_scan'] as $key) {
            $this->assertSame([['id' => $this->ownedParcel->id, 'no' => '101']], $alerts[$key]['parcels'] ?? null, $key);
        }
        $this->assertArrayNotHasKey('boundary_unchecked', $alerts->all());

        $this->actingAsOwner($this->owner)->get(route('portal.dashboard'))->assertOk()
            ->assertDontSee(__('portal.attention_all_clear'))
            ->assertSee(route('portal.parcels.show', ['parcel' => $this->ownedParcel->id, 'request' => 'qrar_no']).'#request', false);
    }

    public function test_a_recorded_decision_number_clears_its_alert(): void
    {
        SurveyDecision::create(['parcel_id' => $this->ownedParcel->id, 'qrar_no' => '4410']);

        $keys = array_column(app(OwnerInsightsService::class)->for($this->owner->fresh())['alerts'], 'key');

        $this->assertNotContains('no_qrar_no', $keys);
        $this->assertContains('boundary_unchecked', $keys);
    }

    public function test_the_change_form_is_folded_until_a_field_is_asked_for(): void
    {
        $page = route('portal.parcels.show', $this->ownedParcel);

        $this->actingAsOwner($this->owner)->get($page)->assertOk()->assertSee('open: false', false);
        $this->get($page.'?request=qrar_no')->assertOk()->assertSee('open: true', false);
        $this->get($page.'?request=national_id')->assertOk()->assertSee('open: false', false);
    }

    public function test_the_decision_number_can_be_asked_for_with_its_present_value(): void
    {
        SurveyDecision::create(['parcel_id' => $this->ownedParcel->id, 'qrar_no' => '4410']);

        $this->actingAsOwner($this->owner)
            ->post(route('portal.parcels.modification-requests.store', $this->ownedParcel), ['field_name' => 'qrar_no', 'new_value' => '4411'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('modification_requests', ['field_name' => 'qrar_no', 'old_value' => '4410', 'new_value' => '4411']);
    }

    public function test_the_download_log_names_the_owners_file_and_nothing_else(): void
    {
        $file = fn (Parcel $parcel, string $name): ParcelPhoto => ParcelPhoto::create(['parcel_id' => $parcel->id, 'photo_url' => $name, 'photo_type' => 'صك', 'original_name' => $name, 'status' => ParcelPhoto::STATUS_APPROVED]);
        $mine = $file($this->ownedParcel, 'deed-of-101.pdf');
        $theirs = $file($this->foreignParcel, 'deed-of-202.pdf');
        AuditLog::create(['owner_id' => $this->owner->id, 'action' => 'download', 'target_type' => 'document', 'target_id' => $mine->id]);
        // Same action on something that is not a document, whose id happens to be a stranger's file.
        AuditLog::create(['owner_id' => $this->owner->id, 'action' => 'download', 'target_type' => 'export', 'target_id' => $theirs->id]);

        $this->actingAsOwner($this->owner)->get(route('portal.profile'))->assertOk()
            ->assertSee('deed-of-101.pdf')
            ->assertDontSee('deed-of-202.pdf');
    }

    public function test_stored_values_read_in_english_on_the_english_page(): void
    {
        $this->ownedParcel->deeds()->firstOrFail()->update(['deed_class' => 'زراعي']);

        $this->actingAsOwner($this->owner)->withSession(['locale' => 'en'])
            ->get(route('portal.parcels.show', $this->ownedParcel))->assertOk()
            ->assertSee('Agricultural')
            ->assertDontSee('زراعي');
    }

    public function test_the_service_pages_render_inside_the_portal(): void
    {
        foreach (['survey-request', 'engineering-design', 'solar-energy', 'valuation', 'investment', 'municipal'] as $slug) {
            $this->actingAsOwner($this->owner)
                ->get(route('portal.services.'.$slug))
                ->assertOk();
        }
    }

    public function test_a_guest_cannot_reach_any_portal_page(): void
    {
        $this->get(route('portal.parcels.index'))->assertRedirect(route('portal.login'));
        $this->get(route('portal.parcels.show', $this->ownedParcel))->assertRedirect(route('portal.login'));
        $this->get(route('portal.parcels.twin', $this->ownedParcel))->assertRedirect(route('portal.login'));
        $this->get(route('portal.parcels.print', $this->ownedParcel))->assertRedirect(route('portal.login'));
        // A JSON request gets the API-style 401 rather than a browser
        // redirect — the same way any other guarded endpoint on this app
        // answers a fetch() call from a guest.
        $this->getJson(route('portal.geo.parcels'))->assertUnauthorized();
        $this->getJson(route('portal.geo.boundaries', 'districts'))->assertUnauthorized();
        $this->get(route('portal.profile'))->assertRedirect(route('portal.login'));
        $this->get(route('portal.documents.index'))->assertRedirect(route('portal.login'));
    }

    public function test_a_parcel_whose_deed_has_no_status_yet_still_belongs_to_its_owner(): void
    {
        $this->ownedParcel->deeds()->update(['deed_status' => null]);

        $this->actingAsOwner($this->owner)
            ->get(route('portal.parcels.show', $this->ownedParcel->id))
            ->assertOk();
        $this->assertTrue($this->owner->parcels()->whereKey($this->ownedParcel->id)->exists());
    }

    public function test_a_parcel_whose_only_deed_is_old_still_belongs_to_its_owner(): void
    {
        $this->ownedParcel->deeds()->update(['deed_status' => DeedStatus::Old->value]);

        $this->actingAsOwner($this->owner)
            ->get(route('portal.parcels.show', $this->ownedParcel->id))
            ->assertOk();
        $this->assertSame(1, $this->owner->currentDeeds()->where('parcel_id', $this->ownedParcel->id)->count());

        // An archived parcel leaves the count, though its deed stays on record.
        $this->ownedParcel->delete();
        $this->assertSame(0, $this->owner->currentDeeds()->where('parcel_id', $this->ownedParcel->id)->count());
    }

    public function test_an_old_deed_loses_the_parcel_once_someone_else_holds_an_updated_one(): void
    {
        // The updated deed was entered first: its status decides, not its id.
        $this->ownedParcel->deeds()->update(['deed_status' => DeedStatus::Updated->value]);
        Deed::create(['parcel_id' => $this->ownedParcel->id, 'deed_no' => 'deed-old', 'deed_area' => 1000, 'deed_status' => DeedStatus::Old->value])
            ->owners()->attach($this->otherOwner->id);

        $this->assertFalse($this->otherOwner->parcels()->whereKey($this->ownedParcel->id)->exists());
        $this->assertSame(0, $this->otherOwner->currentDeeds()->where('parcel_id', $this->ownedParcel->id)->count());
        $this->assertSame(1, $this->owner->currentDeeds()->where('parcel_id', $this->ownedParcel->id)->count());
    }

    public function test_a_parcel_reissued_to_a_new_owner_leaves_the_previous_one(): void
    {
        // A later deed with no status yet, issued to someone else, takes the parcel over.
        Deed::create(['parcel_id' => $this->ownedParcel->id, 'deed_no' => 'deed-new', 'deed_area' => 1000])
            ->owners()->attach($this->otherOwner->id);

        $this->assertFalse($this->owner->parcels()->whereKey($this->ownedParcel->id)->exists());
        $this->assertTrue($this->otherOwner->parcels()->whereKey($this->ownedParcel->id)->exists());
    }

    private function makeParcel(int $planId, string $parcelNo, string $geoId, Owner $owner): Parcel
    {
        $parcel = Parcel::create([
            'parcel_no' => $parcelNo,
            'geo_id' => $geoId,
            'plan_id' => $planId,
        ]);

        DB::update(
            "UPDATE parcels SET geom = ST_GeomFromText('MULTIPOLYGON(((46.3 24.7, 46.4 24.7, 46.4 24.8, 46.3 24.8, 46.3 24.7)))', 4326) WHERE id = ?",
            [$parcel->id]
        );

        $deed = Deed::create([
            'parcel_id' => $parcel->id,
            'deed_no' => "deed-{$parcelNo}",
            'deed_area' => 1000,
            'deed_status' => DeedStatus::Updated->value,
        ]);
        $deed->owners()->attach($owner->id);

        return $parcel->refresh();
    }
}
