@extends('portal.layout')

@section('title', __('valuation.title'))

@section('content')
    <a href="{{ route('portal.parcels.show', $parcel->id) }}" class="inline-flex items-center gap-1 text-sm text-on-surface-variant dark:text-on-primary-container hover:text-secondary mb-4">
        <span class="material-symbols-outlined text-[18px]">chevron_right</span>{{ __('parcels.back_to_parcel') }}
    </a>
    <p class="text-sm mb-3">{{ __('parcels.parcel_no') }} <span class="data-tabular font-bold">{{ $parcel->parcel_no }}</span></p>
    <livewire:valuation.parcel-valuation :parcel-id="$parcel->id" mode="portal" />
@endsection
