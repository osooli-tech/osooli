<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PhotoType;
use App\Models\Parcel;
use App\Models\ParcelPhoto;
use App\Models\User;
use App\Services\Imagery\WaybackImagery;
use App\Services\Parcel\DigitalTwinService;
use App\Services\Parcel\ParcelDocumentRenderService;
use App\Services\Parcel\ParcelMapSvgService;
use App\Services\Parcel\ParcelQrCodeService;
use App\Services\Parcel\ParcelSatelliteImageService;
use App\Support\Database\Dialect;
use App\Support\Database\Spatial;
use App\Support\Geo\GeometryMath;
use App\Support\OwnerScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ParcelController extends Controller
{
    /**
     * A digitised, irregular boundary (a traced farm edge, say) can carry
     * hundreds of vertices — every one of them a real point, but not what a
     * surveyor's corner table means and, listed in full, enough on its own to
     * blow the print report past its one-page design. Past this many, the
     * report shows a plain "boundary is this detailed" note instead.
     */
    private const MAX_PRINTED_CORNERS = 20;

    public function show(Parcel $parcel): View
    {
        $this->authorizeVisible($parcel);

        $parcel->load([
            'plan.district',
            'parent',
            'deeds.owners',
            'boundary.engineeringOffice',
            'surveyDecisions',
            'photos',
        ]);

        /** @var \stdClass|null $geoRow */
        $geoRow = DB::selectOne(
            'SELECT ST_AsGeoJSON(geom, 6) AS geom_json FROM parcels WHERE id = ?',
            [$parcel->id]
        );
        $parcelGeojson = $geoRow?->geom_json;
        $neighboursGeojson = $this->neighboursGeojson($parcel, $parcelGeojson);

        return view('parcels.show', compact('parcel', 'parcelGeojson', 'neighboursGeojson'));
    }

    /** The unified property file: every record we hold on one parcel, in one view. */
    public function twin(Parcel $parcel, DigitalTwinService $twin): View
    {
        $this->authorizeVisible($parcel);

        /** @var \stdClass|null $geoRow */
        $geoRow = DB::selectOne(
            'SELECT ST_AsGeoJSON(geom, 6) AS geom_json, ST_Y(ST_Centroid(geom)) AS lat, ST_X(ST_Centroid(geom)) AS lng
             FROM parcels WHERE id = ?',
            [$parcel->id]
        );

        return view('parcels.twin', [
            'parcel' => $parcel,
            'twin' => $twin->for($parcel),
            'parcelGeojson' => $geoRow?->geom_json,
            'neighboursGeojson' => $this->neighboursGeojson($parcel, $geoRow?->geom_json),
            'centroid' => $geoRow?->lat === null ? null : ['lat' => (float) $geoRow->lat, 'lng' => (float) $geoRow->lng],
        ]);
    }

    /**
     * Surrounding parcels, drawn faded on a mini-map so the subject parcel
     * can be read in context. Limited to what falls inside a small buffer
     * around it.
     */
    private function neighboursGeojson(Parcel $parcel, ?string $parcelGeojson): string
    {
        /** @var list<\stdClass> $neighbourRows */
        // `n.deleted_at IS NULL` is the only archiving predicate this controller
        // needs. Its other queries all read the bound parcel by id, and route
        // model binding has already applied the SoftDeletes scope by then — an
        // archived parcel 404s before it reaches them. This one is different:
        // it selects *other* parcels, which nothing has filtered.
        $neighbourRows = $parcelGeojson === null ? [] : DB::select(
            'SELECT n.parcel_no, ST_AsGeoJSON(n.geom, 6) AS geom_json
             FROM parcels n, parcels self
             WHERE self.id = ?
               AND n.id <> self.id
               AND n.geom IS NOT NULL
               AND n.deleted_at IS NULL
               AND '.Spatial::intersectsExpanded('n.geom', 'self.geom', 0.004).'
             LIMIT 60',
            [$parcel->id]
        );

        return json_encode([
            'type' => 'FeatureCollection',
            'features' => array_map(static fn (\stdClass $row): array => [
                'type' => 'Feature',
                'geometry' => json_decode((string) $row->geom_json, false),
                'properties' => ['parcel_no' => $row->parcel_no],
            ], $neighbourRows),
        ]);
    }

    /** A branded, printable one-page report for the parcel, with a QR code
     *  linking back to its digital twin so a printed copy stays traceable. */
    public function print(
        Parcel $parcel,
        DigitalTwinService $twin,
        ParcelMapSvgService $mapSvg,
        ParcelDocumentRenderService $documentRender,
        ParcelSatelliteImageService $satelliteImage
    ): Response {
        $this->authorizeVisible($parcel);

        $parcel->loadMissing(['photos', 'currentDeed', 'boundary']);

        /** @var \stdClass|null $geoRow */
        $geoRow = DB::selectOne(
            'SELECT ST_Y(ST_Centroid(geom)) AS lat, ST_X(ST_Centroid(geom)) AS lng FROM parcels WHERE id = ?',
            [$parcel->id]
        );
        $centroid = $geoRow?->lat === null ? null : ['lat' => (float) $geoRow->lat, 'lng' => (float) $geoRow->lng];

        // A real satellite photo reads as "the parcel" more honestly than an
        // uploaded ground shot (rarely on file, and easy to mix up with a
        // neighbouring lot) — preferred whenever the centroid is known, with
        // an actual uploaded photo only as the fallback.
        $sitePhoto = $centroid !== null
            ? $satelliteImage->dataUriFor($centroid['lat'], $centroid['lng'])
            : null;

        if ($sitePhoto === null) {
            $groundPhoto = $parcel->photos->firstWhere('photo_type', PhotoType::Ground)
                ?? $parcel->photos->firstWhere('photo_type', PhotoType::Aerial);
            $sitePhoto = $groundPhoto ? $documentRender->dataUri($groundPhoto) : null;
        }

        $corners = $this->parcelCorners($parcel);
        $cornersOverflow = count($corners) > self::MAX_PRINTED_CORNERS;

        return Pdf::loadView('exports.parcel-print', [
            'parcel' => $parcel,
            'twin' => $twin->for($parcel),
            'qrImage' => app(ParcelQrCodeService::class)->pngDataUriFor($parcel),
            'mapImage' => $mapSvg->render($parcel),
            'sitePhoto' => $sitePhoto,
            'reportNumber' => sprintf('SK-%s-%04d', now()->format('Y-m-d'), $parcel->id),
            'centroid' => $centroid,
            'corners' => $cornersOverflow ? [] : $corners,
            'cornersOverflow' => $cornersOverflow,
            'cornersCount' => count($corners),
        ])->setPaper('a4', 'portrait')
            ->download("parcel-{$parcel->parcel_no}.pdf");
    }

    /**
     * Corner coordinates in UTM (zone 38N, EPSG:32638 — the zone covering the
     * Riyadh region, where every parcel on record currently sits), matching
     * the easting/northing pair a licensed surveyor's plan states rather than
     * raw lat/lng degrees.
     *
     * @return list<array{easting: float, northing: float}>
     */
    private function parcelCorners(Parcel $parcel): array
    {
        // PostGIS reprojects to UTM itself; MariaDB has no ST_Transform, so
        // the geometry comes back in WGS84 and GeometryMath does the same
        // projection point by point (see its doc comment for why).
        $isPostgres = Dialect::isPostgres();

        $row = $isPostgres
            ? DB::selectOne('SELECT ST_AsGeoJSON(ST_Transform(geom, 32638)) AS geom_json FROM parcels WHERE id = ?', [$parcel->id])
            : DB::selectOne('SELECT ST_AsGeoJSON(geom) AS geom_json FROM parcels WHERE id = ?', [$parcel->id]);

        if ($row?->geom_json === null) {
            return [];
        }

        $geometry = json_decode($row->geom_json, true);
        $rings = $geometry['type'] === 'MultiPolygon' ? $geometry['coordinates'][0] : $geometry['coordinates'];
        $ring = $rings[0] ?? [];

        // The ring closes back on its first point — that repeat is not a
        // distinct corner.
        return collect($ring)
            ->slice(0, -1)
            ->map(fn (array $point): array => $isPostgres
                ? ['easting' => (float) $point[0], 'northing' => (float) $point[1]]
                : GeometryMath::toUtmZone38N((float) $point[0], (float) $point[1]))
            ->values()
            ->all();
    }

    public function documents(Parcel $parcel): JsonResponse
    {
        $this->authorizeVisible($parcel);

        $documents = $parcel->photos()->get()->map(fn (ParcelPhoto $photo) => [
            'id' => $photo->id,
            'type' => $photo->photo_type ? __('documents.photo_types.'.$photo->photo_type->value) : null,
            'view_url' => route('documents.download', [$photo, 'view' => 1]),
            'download_url' => route('documents.download', $photo),
        ]);

        return response()->json(['documents' => $documents]);
    }

    /** A user restricted to specific owners cannot reach a parcel outside that set by URL. */
    /** The parcel's satellite picture year by year; the pictures load only when asked for. */
    public function imagery(Parcel $parcel): View
    {
        $this->authorizeVisible($parcel);

        /** @var \stdClass|null $geoRow */
        $geoRow = DB::selectOne('SELECT ST_AsGeoJSON(geom, 6) AS geom_json FROM parcels WHERE id = ?', [$parcel->id]);

        return view('parcels.imagery', [
            'parcel' => $parcel,
            'parcelGeojson' => $geoRow?->geom_json,
            'timelineUrl' => route('parcels.imagery.timeline', $parcel),
            'backUrl' => route('parcels.show', $parcel),
        ]);
    }

    public function imageryTimeline(Request $request, Parcel $parcel, WaybackImagery $imagery): JsonResponse
    {
        $this->authorizeVisible($parcel);

        return self::timelineResponse($imagery, $parcel, $request->integer('years', WaybackImagery::RANGES[0]));
    }

    /** Shared with the owner portal: an unknown range falls back to the shortest. */
    public static function timelineResponse(WaybackImagery $imagery, Parcel $parcel, int $years): JsonResponse
    {
        $timeline = $imagery->timeline($parcel, in_array($years, WaybackImagery::RANGES, true) ? $years : WaybackImagery::RANGES[0]);

        return $timeline === null
            ? response()->json(['message' => __('parcels.imagery_unavailable')], 503)
            : response()->json($timeline);
    }

    private function authorizeVisible(Parcel $parcel): void
    {
        /** @var User|null $user */
        $user = Auth::user();

        abort_unless(OwnerScope::canSeeParcel($user, $parcel->id), 403);
    }
}
