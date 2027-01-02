@props(['parcel', 'total', 'derived' => false, 'values'])

{{-- The recorded value beside the calculator's estimate, each named with its source and
     date, so the two figures are never taken for one. --}}
@php
    $estimate = $values['estimate'];
    $pct = $estimate !== null && $total ? round(abs($estimate['value'] - $total) / $total * 100) : 0;
@endphp
<section {{ $attributes }}>
    <h2 class="flex items-center gap-2 font-semibold text-sm">
        <span class="material-symbols-outlined text-[18px] text-secondary">payments</span>{{ __('valuation.values_title') }}
    </h2>
    <p class="text-xs text-on-surface-variant dark:text-on-primary-container mt-1 mb-4">{{ __('valuation.values_hint') }}</p>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="rounded-xl bg-secondary/10 p-4">
            <p class="text-xs text-secondary">{{ __('valuation.recorded') }}</p>
            <p class="text-xl font-bold data-tabular mt-1">{{ $total === null ? __('parcels.not_recorded') : number_format($total).' '.__('parcels.currency') }}</p>
            @if ($total !== null)
                <p class="text-[11px] text-on-surface-variant dark:text-on-primary-container mt-1">{{ $derived ? __('valuation.recorded_derived') : $values['recorded']['text'] }}</p>
            @endif
        </div>
        <div class="rounded-xl bg-surface-container-low dark:bg-white/5 p-4">
            <p class="text-xs text-on-surface-variant dark:text-on-primary-container">{{ __('valuation.estimate') }}</p>
            @if ($estimate !== null)
                <p class="text-xl font-bold data-tabular mt-1">{{ number_format($estimate['value']) }} {{ __('parcels.currency') }}</p>
                <p class="text-[11px] text-on-surface-variant dark:text-on-primary-container mt-1">{{ $estimate['text'] }}</p>
            @else
                <p class="text-sm mt-1">{{ __('valuation.estimate_none') }}</p>
            @endif
            <a href="{{ route('portal.services.valuation', ['parcel' => $parcel->id]) }}" class="inline-block mt-2 text-xs font-bold text-secondary hover:underline">{{ __('valuation.estimate_open') }}</a>
        </div>
    </div>
    @if ($pct >= 1)
        <p class="mt-3 text-xs font-medium">{{ __('valuation.values_gap', ['pct' => $pct]) }}</p>
    @endif
</section>
