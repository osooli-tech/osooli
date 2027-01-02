<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\PhotoType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\StoreParcelDocumentRequest;
use App\Http\Requests\Portal\StoreParcelPhotosRequest;
use App\Models\Owner;
use App\Models\Parcel;
use App\Queries\OwnerParcelQuery;
use App\Services\Owner\OwnerPhotoUploader;
use App\Support\OwnerVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/** An owner adding photos and documents of their own parcel; each waits for staff review before anyone sees it. */
class ParcelPhotoController extends Controller
{
    public function store(StoreParcelPhotosRequest $request, int $parcel, OwnerPhotoUploader $uploader): RedirectResponse
    {
        /** @var Owner $owner */
        $owner = Auth::guard('owner')->user();
        $found = (new OwnerParcelQuery($owner))->base()->findOrFail($parcel);

        /** @var list<UploadedFile> $files */
        $files = array_values((array) $request->file('photos'));
        $uploader->store($owner, $found, $files, $request->photoType());

        return redirect()->route('portal.parcels.show', $found)->with('photos_status', __('portal.photos_uploaded', ['count' => count($files)]));
    }

    /** A document the parcel's file lacks. A deed scan is tied to the owner's own deed, so a later holder never sees it. */
    public function storeDocument(StoreParcelDocumentRequest $request, int $parcel, OwnerPhotoUploader $uploader): RedirectResponse
    {
        /** @var Owner $owner */
        $owner = Auth::guard('owner')->user();
        /** @var Parcel $found */
        $found = (new OwnerParcelQuery($owner))->base()->findOrFail($parcel);

        $type = $request->documentType();
        $deedId = $type === PhotoType::Deed ? OwnerVisibility::narrow($found, $owner)->deeds->max('id') : null;
        /** @var UploadedFile $file */
        $file = $request->file('document');
        $uploader->store($owner, $found, [$file], $type, $deedId);

        return redirect()->to(route('portal.parcels.show', $found).'#documents')->with('document_status', __('portal.document_uploaded'));
    }
}
