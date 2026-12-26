<?php

declare(strict_types=1);

namespace Tests\Feature\Listings;

use App\Enums\DeedStatus;
use App\Enums\ListingStatus;
use App\Models\Deed;
use App\Models\Owner;
use App\Models\Parcel;
use App\Models\ParcelListing;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * With the sale feature off, no listing and no way to offer a parcel shows
 * anywhere an owner can reach, and what is on record stays untouched.
 */
class ListingsDisabledTest extends TestCase
{
    use RefreshDatabase;

    private Owner $seller;

    private Owner $viewer;

    private Parcel $parcel;

    private ParcelListing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        config(['listings.enabled' => false]);

        $this->seller = Owner::create(['name' => 'البائع', 'national_id' => '1000000021', 'phone' => '0500000021']);
        $this->viewer = Owner::create(['name' => 'المتصفح', 'national_id' => '1000000022', 'phone' => '0500000022']);
        $this->parcel = Parcel::create(['parcel_no' => '7788', 'geo_id' => 'geo-7788', 'plan_id' => Plan::create(['plan_no' => '78'])->id]);
        Deed::create(['parcel_id' => $this->parcel->id, 'deed_no' => '777888', 'deed_area' => 600, 'deed_status' => DeedStatus::Updated->value])
            ->owners()->attach($this->seller->id);
        $this->listing = ParcelListing::create([
            'parcel_id' => $this->parcel->id, 'owner_id' => $this->seller->id, 'contact_phone' => '0555123456', 'status' => ListingStatus::Approved,
        ]);
    }

    public function test_the_market_and_old_listing_links_show_coming_soon(): void
    {
        $this->actingAsOwner($this->viewer);

        foreach ([route('portal.listings.index'), route('portal.listings.show', $this->listing->id)] as $url) {
            $this->get($url)->assertOk()->assertSee(__('listings.soon_text'))->assertDontSee(__('listings.view'));
        }

        $this->get(route('portal.dashboard'))->assertOk()->assertDontSee('href="'.route('portal.listings.index').'"', false);
    }

    public function test_the_parcel_page_offers_no_sale_and_the_routes_change_nothing(): void
    {
        $this->actingAsOwner($this->seller)
            ->get(route('portal.parcels.show', $this->parcel->id))
            ->assertOk()
            ->assertSee(__('listings.soon_text'))
            ->assertDontSee(__('listings.offer_submit'))
            ->assertDontSee(__('listings.withdraw'));

        $this->post(route('portal.parcels.listing.store', $this->parcel->id), ['contact_phone' => '0555123456'])
            ->assertRedirect(route('portal.listings.index'));
        $this->delete(route('portal.listings.destroy', $this->listing->id))->assertRedirect(route('portal.listings.index'));

        $this->assertSame(1, ParcelListing::count());
        $this->assertSame(ListingStatus::Approved, $this->listing->fresh()?->status);
    }

    public function test_the_mobile_api_answers_not_found(): void
    {
        $this->apiAsOwner($this->viewer);

        foreach (['/api/v1/listings', '/api/v1/listings/mine', '/api/v1/listings/interests', '/api/v1/listings/'.$this->listing->id] as $url) {
            $this->getJson($url)->assertNotFound()->assertJsonPath('message', __('listings.soon_text'));
        }
    }
}
