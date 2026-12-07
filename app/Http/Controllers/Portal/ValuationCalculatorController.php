<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Valuation\SaveValuationRequest;
use App\Models\Owner;
use App\Models\Parcel;
use App\Models\PortalSetting;
use App\Services\Valuation\CalculatorParcels;
use App\Services\Valuation\OverpassProxy;
use App\Services\Valuation\ValuationRecorder;
use App\Support\Portal\PortalContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** "التقييم العقاري" in the owner portal: the same calculator, on the owner's own parcels, where values may be shown. */
class ValuationCalculatorController extends Controller
{
    public function __construct()
    {
        abort_unless(PortalSetting::allows(PortalSetting::SHOW_VALUE), 404);
    }

    public function calculator(Request $request, CalculatorParcels $parcels): Response
    {
        return $parcels->page(
            route('portal.services.valuation.parcels'), route('portal.services.valuation.parcel', '__ID__'), route('portal.services.valuation.overpass'), route('portal.services.valuation.map'),
            route('portal.services.valuation.save', '__ID__'), null, $request->integer('parcel') ?: null,
        );
    }

    public function parcels(Request $request, CalculatorParcels $parcels, PortalContext $context): JsonResponse
    {
        return response()->json($parcels->list($this->owner($context)->parcels(), $request->string('q')->toString()));
    }

    public function parcel(int $parcel, CalculatorParcels $parcels, PortalContext $context): JsonResponse
    {
        /** @var Parcel $found */
        $found = $this->owner($context)->parcels()->findOrFail($parcel);

        return response()->json($parcels->detail($found));
    }

    private function owner(PortalContext $context): Owner
    {
        /** @var Owner $owner */
        $owner = $context->readingOwner();

        return $owner;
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
    public function map(CalculatorParcels $parcels, PortalContext $context): JsonResponse
    {
        return response()->json($parcels->map($this->owner($context)->parcels()));
    }

    /** Keeps the calculator's figures in the history of one of the owner's parcels. */
    public function save(SaveValuationRequest $request, int $parcel, ValuationRecorder $recorder, PortalContext $context): JsonResponse
    {
        /** @var Parcel $found */
        $found = $this->owner($context)->parcels()->findOrFail($parcel);
        $owner = $context->owner();
        $recorder->save($found, $request->validated(), null, $owner?->id);

        return response()->json(['saved' => true]);
    }
}
