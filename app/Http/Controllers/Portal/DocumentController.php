<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\PortalPermission;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Owner;
use App\Models\Parcel;
use App\Models\ParcelPhoto;
use App\Queries\OwnerParcelQuery;
use App\Services\Owner\LinkedParcelsService;
use App\Support\DocumentVault;
use App\Support\OwnerVisibility;
use App\Support\Portal\PortalContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Owner-portal equivalent of the internal DocumentController::download() —
 * kept separate because that one authorises via a `users` permission and
 * writes the audit row against `user_id`, neither of which applies to the
 * `owner` guard.
 */
class DocumentController extends Controller
{
    /** A site photo shown inline; 404 unless it sits on one of the owner's parcels. Not audited — it is a page view. */
    public function preview(ParcelPhoto $photo): Response
    {
        abort_unless($photo->isGalleryImage() && OwnerVisibility::canSeeDocument($this->documentReader(), $photo), 404);

        return DocumentVault::response($photo, download: false, headers: ['Cache-Control' => 'private, max-age=3600']);
    }

    /** Takes the document away, or with ?view=1 opens it in the browser; checked and audited alike. */
    public function download(Request $request, ParcelPhoto $photo): Response
    {
        $owner = $this->owner();

        // Mirrors OwnerScope::canSeeParcel for the internal download route: a
        // document id guessed from another parcel is a 404, not a 403 — that
        // way whether it even exists is not information a stranger gets.
        // The scan of a deed the owner is not on (an earlier holder's) is a 404 as well.
        // A parcel held under them in another's name opens only if the administrator allows it.
        abort_unless(
            OwnerVisibility::canSeeDocument($this->documentReader(), $photo) || app(LinkedParcelsService::class)->canSeeDocument($owner, $photo),
            404
        );

        // Opened by the vault (files are encrypted at rest); a missing file is a 404, not a logged download.
        $response = DocumentVault::response($photo, download: ! $request->boolean('view'));

        AuditLog::create([
            'owner_id' => $owner->id,
            'action' => 'download',
            'target_type' => 'document',
            'target_id' => $photo->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $response;
    }

    /** The list itself is the Portal\DocumentIndex Livewire component, embedded in the view. */
    public function list(): View
    {
        return view('portal.documents.index');
    }

    /** Documents and gallery images of one of the owner's parcels, for the dashboard map's side panel. */
    public function index(int $parcel): JsonResponse
    {
        /** @var Parcel|null $found */
        $found = (new OwnerParcelQuery($this->documentReader()))->base()->with('photos')->find($parcel);

        // Not their own: a parcel held under them in another's name, with whatever the settings allow.
        if ($found === null) {
            $linked = app(LinkedParcelsService::class);

            return response()->json([
                'documents' => $linked->documents($linked->find($this->owner(), $parcel))->map(fn (ParcelPhoto $photo): array => [
                    'id' => $photo->id,
                    'type' => $photo->photo_type ? __('documents.photo_types.'.$photo->photo_type->value) : null,
                    'view_url' => route('portal.documents.download', [$photo, 'view' => 1]),
                    'download_url' => route('portal.documents.download', $photo),
                ])->values(),
                'images' => [],
            ]);
        }

        OwnerVisibility::narrow($found, $this->documentReader());

        $isGalleryImage = fn (ParcelPhoto $photo): bool => $photo->isGalleryImage();

        return response()->json([
            'documents' => $found->photos->reject($isGalleryImage)->values()->map(fn (ParcelPhoto $photo): array => [
                'id' => $photo->id,
                'type' => $photo->photo_type ? __('documents.photo_types.'.$photo->photo_type->value) : null,
                'view_url' => route('portal.documents.download', [$photo, 'view' => 1]),
                'download_url' => route('portal.documents.download', $photo),
            ]),
            'images' => $found->photos->filter($isGalleryImage)->values()->map(fn (ParcelPhoto $photo): array => [
                'id' => $photo->id,
                'url' => route('portal.documents.preview', $photo),
            ]),
        ]);
    }

    /** The owner, standing for every owner of the account who lets it see their documents. */
    private function documentReader(): Owner
    {
        /** @var Owner $owner */
        $owner = app(PortalContext::class)->readingOwner(PortalPermission::Documents);

        return $owner;
    }

    private function owner(): Owner
    {
        /** @var Owner $owner */
        $owner = Auth::guard('owner')->user();

        return $owner;
    }
}
