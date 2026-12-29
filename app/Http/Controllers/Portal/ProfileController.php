<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\ModificationRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\UpdateProfileRequest;
use App\Models\AuditLog;
use App\Models\ModificationRequest;
use App\Models\Owner;
use App\Models\ParcelPhoto;
use App\Services\Owner\OwnerStatisticsService;
use App\Services\Portal\AccountOverviewService;
use App\Support\OwnerVisibility;
use App\Support\Portal\PortalContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class ProfileController extends Controller
{
    public function show(PortalContext $context, AccountOverviewService $overviews): View
    {
        // A company or family account sees itself and every owner it stands for.
        /** @var Owner $owner */
        $owner = $context->readingOwner();
        $account = $context->account();
        $parcelIds = $owner->parcels()->pluck('parcels.id');
        $summary = (new OwnerStatisticsService($owner))->summary();

        return view('portal.profile.show', [
            'owner' => $owner,
            'company' => $account?->isCompany() ? $account : null,
            'representedOwners' => $owner->standsForMany() && $account !== null
                ? $overviews->for($account, false)['owners']
                : [],
            'stats' => [
                'parcels' => $parcelIds->count(),
                'deeds' => $summary['deeds_active'] + $summary['deeds_expired'],
                'documents' => OwnerVisibility::documents(ParcelPhoto::query(), $owner)->count(),
                'pending_requests' => $owner->modificationRequests()
                    ->where('status', ModificationRequestStatus::Pending->value)
                    ->count(),
            ],
            'recentRequests' => ModificationRequest::where('requested_by', $owner->getKey())
                ->with('parcel:id,parcel_no')
                ->latest('id')
                ->limit(5)
                ->get(),
            'recentDownloads' => $downloads = AuditLog::where('owner_id', $owner->getKey())
                ->where('action', 'download')
                ->where('target_type', 'document')
                ->latest('id')
                ->limit(5)
                ->get(),
            'downloadedFiles' => ParcelPhoto::query()
                ->whereIn('id', $downloads->pluck('target_id'))
                ->with('parcel:id,parcel_no')
                ->get()
                ->keyBy('id'),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $this->owner()->update($request->validated());

        return redirect()->route('portal.profile')->with('status', __('portal.profile_saved'));
    }

    private function owner(): Owner
    {
        /** @var Owner $owner */
        $owner = Auth::guard('owner')->user();

        return $owner;
    }
}
