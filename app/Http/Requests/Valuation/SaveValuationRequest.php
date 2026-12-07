<?php

declare(strict_types=1);

namespace App\Http\Requests\Valuation;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The figures the valuation calculator worked out for one parcel, sent to be
 * kept in its history (or adopted as its price). Access to the parcel itself
 * is checked by the controller, the same way as reading it.
 */
class SaveValuationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'value' => ['required', 'numeric', 'min:1', 'max:100000000000'],
            'ppm' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'area' => ['required', 'numeric', 'min:1'],
            'low' => ['nullable', 'numeric', 'min:0'],
            'high' => ['nullable', 'numeric', 'min:0'],
            'confidence' => ['required', 'string', 'in:high,medium,low'],
            'district_ppm' => ['nullable', 'numeric', 'min:0'],
            'deals' => ['nullable', 'integer', 'min:0'],
            'trend' => ['nullable', 'numeric', 'between:-100,1000'],
            'services' => ['nullable', 'array', 'max:20'],
            'services.*' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
