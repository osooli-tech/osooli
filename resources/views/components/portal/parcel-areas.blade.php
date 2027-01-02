@props(['parcel', 'area', 'requestable' => false])

{{-- The deed's, the survey's and the map's area side by side: each with where it came
     from and when, and how far it is from the deed. Nothing here changes the deed. --}}
@php
    $deed = $parcel->currentDeed ?? $parcel->deeds->first();
    $boundary = $parcel->boundary;
    $max = max(array_filter([$area['deed'], $area['measured'], $area['computed']]) ?: [1]);
    $basis = \App\Support\Database\Dialect::isPostgres() ? 'geodesic' : 'planar';
    $rows = [
        ['label' => 'area_deed_label', 'value' => $area['deed'], 'tone' => 'from-primary to-surface-tint',
            'source' => __('portal.area_source_deed', ['no' => $deed?->deed_no ?? '—']), 'date' => $deed?->deed_date_hijri],
        ['label' => 'area_measured_label', 'value' => $area['measured'], 'tone' => 'from-tertiary to-tertiary-container',
            'source' => __('portal.area_source_survey', ['office' => $boundary?->engineeringOffice?->name ?? '—']), 'date' => $boundary?->survey_date],
        ['label' => 'area_computed_label', 'value' => $area['computed'], 'tone' => 'from-secondary to-secondary-fixed-dim',
            'source' => __('portal.area_source_map_'.$basis), 'date' => $parcel->updated_at?->format('Y-m-d')],
    ];
@endphp
<div {{ $attributes->merge(['class' => 'space-y-4']) }}>
    @foreach ($rows as $row)
        @php $gap = $row['value'] !== null && $area['deed'] && $row['label'] !== 'area_deed_label' ? $row['value'] - $area['deed'] : null; @endphp
        <div>
            <div class="flex justify-between gap-2 text-sm">
                <span>{{ __('parcels.'.$row['label']) }}</span>
                <span class="font-bold data-tabular">{{ $row['value'] !== null ? number_format($row['value'], 2).' '.__('dashboard.area_unit_sqm') : __('parcels.not_recorded') }}</span>
            </div>
            @if ($row['value'] !== null)
                <div class="mt-1.5 h-3 rounded-full bg-surface-container dark:bg-white/10 overflow-hidden">
                    <div class="h-full rounded-full bg-gradient-to-l {{ $row['tone'] }}" style="width: {{ round($row['value'] / $max * 100) }}%"></div>
                </div>
                <p class="mt-1 text-[11px] text-on-surface-variant dark:text-on-primary-container">
                    {{ $row['source'] }} · <span class="whitespace-nowrap">{{ $row['date'] ? __($row['label'] === 'area_computed_label' ? 'portal.area_updated' : 'portal.area_dated', ['date' => $row['date']]) : __('portal.area_undated') }}</span>
                </p>
            @endif
            @if ($gap !== null && abs($gap) >= 0.5)
                @php $pct = abs($gap) / $area['deed'] * 100; $review = $pct > \App\Services\Owner\OwnerInsightsService::AREA_MISMATCH_RATIO * 100; @endphp
                <p class="mt-0.5 text-[11px] font-medium {{ $review ? 'text-error' : 'text-on-surface-variant dark:text-on-primary-container' }}">
                    {{ __($gap > 0 ? 'portal.area_over_deed' : 'portal.area_under_deed', ['area' => number_format(abs($gap), 1), 'pct' => number_format($pct, 1)]) }}
                    @if ($review) · {{ __('portal.area_needs_review') }} @endif
                </p>
                @if ($review && $requestable)
                    <button type="button" x-data @click="$dispatch('request-field', 'measured_area')" class="text-[11px] font-bold text-secondary hover:underline">{{ __('portal.area_ask_review') }}</button>
                @endif
            @endif
        </div>
    @endforeach
</div>
