<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Valuation\SaveValuationRequest;
use App\Models\Parcel;
use App\Models\User;
use App\Services\Valuation\CalculatorParcels;
use App\Services\Valuation\OverpassProxy;
use App\Services\Valuation\ValuationRecorder;
use App\Support\OwnerScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/** The feed of "التقييم العقاري" under the services menu: the owner's calculator, on our parcels. */
class ValuationCalculatorController extends Controller
{
    public function calculator(Request $request, CalculatorParcels $parcels): Response
    {
        return $parcels->page(
            route('services.valuation.parcels'), route('services.valuation.parcel', '__ID__'), route('services.valuation.overpass'), route('services.valuation.map'),
            route('services.valuation.save', '__ID__'),
            Auth::user()?->can('parcels.edit') ? route('services.valuation.adopt', '__ID__') : null,
            $request->integer('parcel') ?: null,
        );
    }

    public function parcels(Request $request, CalculatorParcels $parcels): JsonResponse
    {
        return response()->json($parcels->list($this->visible(), $request->string('q')->toString()));
    }

    public function parcel(Parcel $parcel, CalculatorParcels $parcels): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        abort_unless(OwnerScope::canSeeParcel($user, $parcel->id), 403);

        return response()->json($parcels->detail($parcel));
    }

    /** @return Builder<Parcel> */
    private function visible(): Builder
    {
        /** @var User $user */
        $user = Auth::user();
        $ids = OwnerScope::parcelIds($user);

        return Parcel::query()->when($ids !== null, fn (Builder $q) => $q->whereIn('parcels.id', $ids));
    }

    /** The calculator's OpenStreetMap query, run from our server. */
    public function overpass(Request $request, OverpassProxy $proxy): JsonResponse
    {
        $query = $request->string('q')->toString();
        abort_unless(OverpassProxy::accepts($query), 422);
        $json = $proxy->query($query);

        return $json === null ? response()->json(['message' => 'unavailable'], 502) : response()->json($json);
    }

    /** The parcels one may pick, as shapes for the calculator's map. */
    public function map(CalculatorParcels $parcels): JsonResponse
    {
        return response()->json($parcels->map($this->visible()));
    }

    /** Keeps the calculator's figures in the parcel's history. */
    public function save(SaveValuationRequest $request, Parcel $parcel, ValuationRecorder $recorder): JsonResponse
    {
        $this->authorizeParcel($parcel);
        $recorder->save($parcel, $request->validated(), (int) Auth::id(), null);

        return response()->json(['saved' => true]);
    }

    /** Keeps the figures and makes them the parcel's recorded price. */
    public function adopt(SaveValuationRequest $request, Parcel $parcel, ValuationRecorder $recorder): JsonResponse
    {
        $this->authorizeParcel($parcel);
        abort_unless(Auth::user()?->can('parcels.edit') === true, 403);
        $recorder->adopt($parcel, $request->validated(), (int) Auth::id(), $request->ip(), $request->userAgent());

        return response()->json(['adopted' => true]);
    }

    private function authorizeParcel(Parcel $parcel): void
    {
        /** @var User $user */
        $user = Auth::user();
        abort_unless(OwnerScope::canSeeParcel($user, $parcel->id), 403);
    }
}
