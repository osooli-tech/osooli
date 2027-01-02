<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\StoreParcelNameRequest;
use App\Models\Owner;
use App\Models\ParcelName;
use App\Queries\OwnerParcelQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/** The owner's own name for a parcel, to find it by. */
class ParcelNameController extends Controller
{
    public function update(StoreParcelNameRequest $request, int $parcel): RedirectResponse
    {
        /** @var Owner $owner */
        $owner = Auth::guard('owner')->user();
        $found = (new OwnerParcelQuery($owner))->base()->findOrFail($parcel);

        $key = ['owner_id' => $owner->getKey(), 'parcel_id' => $found->getKey()];
        $name = trim((string) $request->validated('name'));
        $name === ''
            ? ParcelName::query()->where($key)->delete()
            : ParcelName::query()->updateOrCreate($key, ['name' => $name]);

        return redirect()->route('portal.parcels.show', $found);
    }
}
