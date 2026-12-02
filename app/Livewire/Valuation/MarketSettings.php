<?php

declare(strict_types=1);

namespace App\Livewire\Valuation;

use App\Models\District;
use App\Models\DistrictMarketLink;
use App\Models\User;
use App\Models\ValuationSetting;
use App\Services\Valuation\DistrictMarketLinker;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Staff's side of the valuation: which ministry districts stand for each of
 * ours, what market data is loaded, and the adjustment coefficients.
 */
class MarketSettings extends Component
{
    public ?int $openDistrict = null;

    public string $search = '';

    /** @var array<string, float|string> */
    public array $coefficients = [];

    public function boot(): void
    {
        abort_unless(Auth::user()?->can('valuations.manage') === true, 403);
    }

    public function mount(): void
    {
        $this->coefficients = ValuationSetting::current();
    }

    public function toggle(int $districtId): void
    {
        $this->openDistrict = $this->openDistrict === $districtId ? null : $districtId;
        $this->search = '';
    }

    public function autoLinkAll(DistrictMarketLinker $linker): void
    {
        $made = 0;
        foreach (District::query()->whereIn('id', $this->districtIds())->with('city.region')->get() as $district) {
            if (! DistrictMarketLink::query()->where('district_id', $district->id)->exists()) {
                $made += $linker->autoLink($district, $this->user());
            }
        }

        $this->dispatch('toast', type: 'success', message: __('valuation.links_auto_done', ['n' => $made]));
    }

    public function link(int $districtId, string $cityKey, string $districtKey, DistrictMarketLinker $linker): void
    {
        $linker->link(District::query()->findOrFail($districtId), $cityKey, $districtKey, $this->user());
    }

    public function unlink(int $linkId): void
    {
        DistrictMarketLink::query()->whereKey($linkId)->delete();
    }

    public function saveCoefficients(): void
    {
        $rules = [];
        foreach (array_keys(ValuationSetting::DEFAULTS) as $key) {
            $rules['coefficients.'.$key] = ['required', 'numeric', 'min:0', 'max:1000'];
        }
        $data = $this->validate($rules);

        $setting = ValuationSetting::query()->first() ?? new ValuationSetting;
        $setting->coefficients = array_map('floatval', $data['coefficients']);
        $setting->save();

        $this->dispatch('toast', type: 'success', message: __('valuation.coefficients_saved'));
    }

    public function render(DistrictMarketLinker $linker): View
    {
        // Linked sales per district, in one query.
        $deals = DB::table('district_market_links AS l')
            ->join('market_transactions AS t', fn ($j) => $j->on('t.city_key', '=', 'l.city_key')->on('t.district_key', '=', 'l.district_key'))
            ->groupBy('l.district_id')->selectRaw('l.district_id AS id, COUNT(*) AS n')->pluck('n', 'id');

        $districts = District::query()->whereIn('id', $this->districtIds())->with(['city.region', 'marketLinks'])->get()
            ->map(fn (District $d): array => ['district' => $d, 'deals' => (int) ($deals[$d->id] ?? 0)])
            ->sortBy(fn (array $row): int => $row['district']->marketLinks->isEmpty() ? 0 : 1)
            ->values();

        $open = $this->openDistrict === null ? null : District::query()->with('city.region')->find($this->openDistrict);

        return view('livewire.valuation.market-settings', [
            'districts' => $districts,
            'parcels' => $this->parcelCounts(),
            'suggestions' => $open === null ? [] : $linker->suggestions($open, $this->search !== '' ? $this->search : null),
            'data' => DB::table('market_transactions')->selectRaw('COUNT(*) AS n, MIN(deal_date) AS from_date, MAX(deal_date) AS to_date')->first(),
        ]);
    }

    /** @return list<int> districts that hold at least one parcel */
    private function districtIds(): array
    {
        return array_map('intval', array_keys($this->parcelCounts()));
    }

    /** @return array<int, int> parcels per district */
    private function parcelCounts(): array
    {
        return DB::table('parcels')->join('plans', 'plans.id', '=', 'parcels.plan_id')
            ->whereNull('parcels.deleted_at')->whereNotNull('plans.district_id')
            ->groupBy('plans.district_id')->selectRaw('plans.district_id AS id, COUNT(*) AS n')
            ->pluck('n', 'id')->map(fn ($n): int => (int) $n)->all();
    }

    private function user(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
