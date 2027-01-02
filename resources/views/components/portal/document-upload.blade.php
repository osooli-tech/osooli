@props(['parcel', 'missing', 'mine'])

{{-- The documents the parcel's file lacks, each with a button that opens the form on it,
     and the owner's own uploads staff have not accepted yet. --}}
@php
    $types = \App\Enums\PhotoType::ownerDocuments();
    $asked = \App\Enums\PhotoType::tryFrom((string) request()->query('upload'));
    $asked = in_array($asked, $types, true) ? $asked : null;
@endphp
<div {{ $attributes->merge(['class' => 'mt-4 pt-4 border-t border-outline-variant dark:border-white/10']) }}
     x-data="{ open: @js($asked !== null || $errors->document->any()), type: @js(old('type', ($asked ?? $missing[0] ?? $types[0])->value)) }">
    @if (session('document_status'))
        <p class="mb-3 text-xs text-secondary font-medium">{{ session('document_status') }}</p>
    @endif

    @foreach ($mine as $file)
        <div class="mb-2 text-xs">
            <p class="flex items-center justify-between gap-2">
                <span class="truncate">{{ $file->photo_type?->label() ?? '—' }} · <span dir="ltr">{{ $file->original_name }}</span></span>
                <span class="shrink-0 px-2 py-0.5 rounded-full {{ $file->status === \App\Models\ParcelPhoto::STATUS_REJECTED ? 'bg-error/10 text-error' : 'bg-tertiary-container/30 text-on-surface dark:text-white' }}">
                    {{ $file->status === \App\Models\ParcelPhoto::STATUS_REJECTED ? __('portal.photo_rejected') : __('portal.photo_pending') }}
                </span>
            </p>
            @if ($file->status === \App\Models\ParcelPhoto::STATUS_REJECTED && $file->rejection_reason)
                <p class="text-error">{{ $file->rejection_reason }}</p>
            @endif
        </div>
    @endforeach

    @foreach ($missing as $type)
        <div class="flex items-center justify-between gap-2 mb-2 p-2.5 rounded-xl border-2 border-dashed border-outline-variant dark:border-white/15 text-sm">
            <span>{{ __('portal.document_missing', ['type' => $type->label()]) }}</span>
            <button type="button" @click="type = @js($type->value); open = true" class="shrink-0 text-xs font-bold text-secondary hover:underline">{{ __('portal.document_upload') }}</button>
        </div>
    @endforeach

    <button type="button" x-show="! open" @click="open = true" class="text-xs font-bold text-secondary hover:underline">{{ __('portal.document_upload_other') }}</button>

    <form x-show="open" x-cloak method="POST" action="{{ route('portal.parcels.documents.store', $parcel) }}" enctype="multipart/form-data" class="space-y-2.5">
        @csrf
        @if ($errors->document->any())
            <p class="text-xs text-error">{{ $errors->document->first() }}</p>
        @endif
        <div>
            <label for="document-type" class="block text-xs font-medium mb-1 text-on-surface-variant dark:text-on-primary-container">{{ __('documents.photo_type') }}</label>
            <select id="document-type" name="type" x-model="type" class="w-full px-3 py-2 text-sm rounded-xl bg-surface-container dark:bg-[#252b3b] border border-outline-variant dark:border-white/10">
                @foreach ($types as $type)
                    <option value="{{ $type->value }}">{{ $type->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="document-file" class="block text-xs font-medium mb-1 text-on-surface-variant dark:text-on-primary-container">{{ __('documents.file') }}</label>
            <input id="document-file" type="file" name="document" required accept="application/pdf,image/jpeg,image/png"
                   class="block w-full text-xs file:me-3 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-surface-container file:text-on-surface dark:file:bg-white/10 dark:file:text-white">
            <p class="mt-1 text-[11px] text-on-surface-variant dark:text-on-primary-container">{{ __('portal.document_upload_hint') }}</p>
        </div>
        <button type="submit" class="w-full px-3 py-2 rounded-lg text-xs font-medium bg-primary text-white hover:opacity-90 transition-opacity">{{ __('portal.document_upload') }}</button>
    </form>
</div>
