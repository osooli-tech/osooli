@extends('portal.layout')

@section('title', __('listings.soon_title'))

{{-- Stands in for the market and for every listing link while offering parcels for sale is off. --}}
@section('content')
    <div class="max-w-xl mx-auto text-center py-16">
        <div class="w-16 h-16 rounded-2xl bg-tertiary-container/30 flex items-center justify-center mx-auto mb-5">
            <span class="material-symbols-outlined text-[32px] text-tertiary dark:text-tertiary-container">storefront</span>
        </div>
        <p class="text-3xl font-bold mb-3">{{ __('listings.soon_title') }}</p>
        <p class="text-on-surface-variant dark:text-on-primary-container leading-relaxed">{{ __('listings.soon_text') }}</p>
    </div>
@endsection
