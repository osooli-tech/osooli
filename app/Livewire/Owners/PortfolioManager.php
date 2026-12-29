<?php

declare(strict_types=1);

namespace App\Livewire\Owners;

use App\Models\Owner;
use App\Models\Parcel;
use App\Models\User;
use App\Services\Owner\OwnerPortfolioService;
use App\Support\OwnerScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class PortfolioManager extends Component
{
    #[Locked]
    public int $ownerId;

    public string $newPortfolioName = '';

    /** @var array<int, string> */
    public array $renaming = [];

    public function mount(int $ownerId): void
    {
        $this->ownerId = $ownerId;
    }

    public function createPortfolio(OwnerPortfolioService $service): void
    {
        $this->authorizeEdit();

        $this->validate(['newPortfolioName' => ['required', 'string', 'max:100']], [], [
            'newPortfolioName' => __('owners.portfolio_name'),
        ]);

        $service->create($this->owner(), $this->newPortfolioName);
        $this->newPortfolioName = '';
    }

    public function renamePortfolio(int $portfolioId, OwnerPortfolioService $service): void
    {
        $this->authorizeEdit();

        $name = trim($this->renaming[$portfolioId] ?? '');

        if ($name === '') {
            return;
        }

        $portfolio = $this->owner()->portfolios()->findOrFail($portfolioId);
        $service->rename($portfolio, $name);
        unset($this->renaming[$portfolioId]);
    }

    public function deletePortfolio(int $portfolioId, OwnerPortfolioService $service): void
    {
        $this->authorizeEdit();

        $portfolio = $this->owner()->portfolios()->findOrFail($portfolioId);
        $service->delete($portfolio);
    }

    public function assign(int $parcelId, string $portfolioId, OwnerPortfolioService $service): void
    {
        $this->authorizeEdit();

        $parcel = Parcel::findOrFail($parcelId);

        if ($portfolioId === '') {
            $service->unassign($this->owner(), $parcel);

            return;
        }

        $portfolio = $this->owner()->portfolios()->findOrFail((int) $portfolioId);
        $service->assign($this->owner(), $parcel, $portfolio);
    }

    public function render(OwnerPortfolioService $service): View
    {
        $owner = $this->owner();
        $parcelRows = $service->parcelsWithAssignment($owner);

        return view('livewire.owners.portfolio-manager', [
            // Whatever sits in no portfolio still reads as one: under the
            // owner's own name when nothing was split, so no owner has none.
            'rest' => $service->unassignedSummary($owner),
            'restIds' => collect($parcelRows)->whereNull('portfolio_id')->map(fn (array $r): int => $r['parcel']->id)->values()->all(),
            'portfolios' => $owner->portfolios()->get()
                ->map(fn ($p) => [
                    'portfolio' => $p,
                    'summary' => $service->summary($p),
                    'parcelIds' => $p->parcels()->pluck('parcels.id')->all(),
                ]),
            'parcelRows' => $parcelRows,
            'ownerName' => $owner->name,
            'mayEdit' => (bool) $this->user()?->can('owners.edit'),
        ]);
    }

    /** Hiding the buttons does not stop a request sent straight at an action. */
    private function authorizeEdit(): void
    {
        abort_unless($this->user()?->can('owners.edit') ?? false, 403);
    }

    /** The owner, refused when outside the signed-in user's scope. */
    private function owner(): Owner
    {
        $scope = OwnerScope::ownerIds($this->user());
        abort_unless($scope === null || in_array($this->ownerId, $scope, true), 403);

        return Owner::findOrFail($this->ownerId);
    }

    private function user(): ?User
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user;
    }
}
