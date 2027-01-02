<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Models\ParcelName;
use Illuminate\Foundation\Http\FormRequest;

/** An owner naming a parcel of theirs; an empty name removes it. Ownership is checked in the controller. */
class StoreParcelNameRequest extends FormRequest
{
    /** @var string */
    protected $errorBag = 'parcelName';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['name' => ['nullable', 'string', 'max:'.ParcelName::MAX_LENGTH]];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => __('portal.parcel_name')];
    }
}
