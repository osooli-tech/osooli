<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Parcel;
use App\Models\User;
use App\Services\Valuation\CalculatorParcels;
use App\Services\Valuation\OverpassProxy;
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
        return $parcels->page(route('services.valuation.parcels'), route('services.valuation.parcel', '__ID__'), route('services.valuation.overpass'), $request->integer('parcel') ?: null);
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
}
