@props(['photo', 'wide' => false])

{{-- View and download for one document; wide: the two share a phone card's width. --}}
@php $button = 'inline-flex items-center justify-center gap-1 px-3 font-medium rounded-xl text-white hover:brightness-110 transition-all '.($wide ? 'flex-1 h-11 text-sm' : 'py-1.5 text-xs'); @endphp
<div {{ $attributes->merge(['class' => 'flex items-center gap-1.5']) }}>
    <a href="{{ route('portal.documents.download', [$photo, 'view' => 1]) }}" target="_blank" rel="noopener" class="{{ $button }} bg-primary">
        <span class="material-symbols-outlined text-[15px]">visibility</span>{{ __('dashboard.view_document') }}
    </a>
    <a href="{{ route('portal.documents.download', $photo) }}" download class="{{ $button }} bg-secondary">
        <span class="material-symbols-outlined text-[15px]">download</span>{{ __('documents.download') }}
    </a>
</div>
