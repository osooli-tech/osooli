<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Enums\PhotoType;
use App\Livewire\Forms\DocumentUploadForm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An owner sending a document their parcel's file lacks, held to the same file
 * limits as the staff upload. The parcel is checked in the controller.
 */
class StoreParcelDocumentRequest extends FormRequest
{
    /** @var string */
    protected $errorBag = 'document';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(PhotoType::class)->only(PhotoType::ownerDocuments())],
            'document' => [
                'required', 'file',
                'mimes:'.implode(',', DocumentUploadForm::ACCEPTED_EXTENSIONS),
                'mimetypes:application/pdf,image/jpeg,image/png',
                'max:'.DocumentUploadForm::MAX_KILOBYTES,
            ],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['type' => __('documents.photo_type'), 'document' => __('documents.file')];
    }

    public function documentType(): PhotoType
    {
        return PhotoType::from((string) $this->validated('type'));
    }
}
