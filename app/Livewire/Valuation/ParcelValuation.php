<?php

declare(strict_types=1);

namespace App\Livewire\Valuation;

use App\Models\Owner;
use App\Models\Parcel;
use App\Models\PortalSetting;
use App\Models\User;
use App\Models\Valuation;
use App\Queries\OwnerParcelQuery;
use App\Services\Valuation\LandValuationService;
use App\Support\OwnerScope;
use App\Support\Portal\PortalContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A parcel's guiding estimate, run on request, on the staff dashboard and the
 * owner portal alike. Staff may add asking prices they found on listing
 * sites as further comparables; owners see the estimate only.
 */
class ParcelValuation extends Component
{
    public const MODE_STAFF = 'staff';

    public const MODE_PORTAL = 'portal';

    private const MAX_LISTINGS = 10;

    private const HISTORY = 5;

    #[Locked]
    public int $parcelId;

    #[Locked]
    public string $mode = self::MODE_STAFF;

    /** @var list<array{price: string, area: string, note: string}> */
    public array $listings = [];

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    public function mount(int $parcelId, string $mode = self::MODE_STAFF): void
    {
        $this->parcelId = $parcelId;
        $this->mode = $mode === self::MODE_PORTAL ? self::MODE_PORTAL : self::MODE_STAFF;
        $this->parcel();
        $this->result = Valuation::query()->where('parcel_id', $parcelId)->latest('id')->value('result');
    }

    public function addListing(): void
    {
        abort_unless($this->mode === self::MODE_STAFF, 403);

        if (count($this->listings) < self::MAX_LISTINGS) {
            $this->listings[] = ['price' => '', 'area' => '', 'note' => ''];
        }
    }

    public function removeListing(int $i): void
    {
        unset($this->listings[$i]);
        $this->listings = array_values($this->listings);
    }

    public function run(LandValuationService $valuations): void
    {
        $parcel = $this->parcel();
        $listings = [];

        if ($this->mode === self::MODE_STAFF && $this->listings !== []) {
            $data = Validator::make(['listings' => $this->listings], [
                'listings' => ['array', 'max:'.self::MAX_LISTINGS],
                'listings.*.price' => ['required', 'numeric', 'min:1'],
                'listings.*.area' => ['required', 'numeric', 'min:1'],
                'listings.*.note' => ['nullable', 'string', 'max:120'],
            ])->validate();

            $listings = array_map(static fn (array $l): array => [
                'price' => (float) $l['price'], 'area' => (float) $l['area'], 'note' => (string) ($l['note'] ?? ''),
            ], $data['listings']);
        }

        $user = Auth::user();
        $owner = $this->mode === self::MODE_PORTAL ? Auth::guard('owner')->user() : null;
        $this->result = $valuations->record(
            $parcel,
            $listings,
            $user instanceof User ? $user->id : null,
            $owner instanceof Owner ? $owner->id : null,
        )->result;
    }

    public function render(): View
    {
        return view('livewire.valuation.parcel-valuation', [
            'history' => Valuation::query()->where('parcel_id', $this->parcelId)->latest('id')->limit(self::HISTORY)
                ->get(['id', 'confidence', 'price_per_m2', 'value', 'created_at']),
        ]);
    }

    /** The parcel, re-checked on every request: staff by their scope, owners by what they hold. */
    private function parcel(): Parcel
    {
        if ($this->mode === self::MODE_PORTAL) {
            abort_unless(PortalSetting::allows(PortalSetting::SHOW_VALUE), 403);
            /** @var Owner $owner */
            $owner = app(PortalContext::class)->readingOwner();

            /** @var Parcel */
            return (new OwnerParcelQuery($owner))->base()->findOrFail($this->parcelId);
        }

        $user = Auth::user();
        abort_unless($user instanceof User && $user->can('parcels.view') && OwnerScope::canSeeParcel($user, $this->parcelId), 403);

        return Parcel::query()->findOrFail($this->parcelId);
    }
}
