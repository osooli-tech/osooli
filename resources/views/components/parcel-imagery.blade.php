@props(['parcel', 'geojson', 'url', 'back'])

{{-- A parcel's satellite picture year by year, shared by the staff dashboard and the owner portal. --}}
@php
    $card = 'bg-surface-container-lowest dark:bg-[#1a1f2e] rounded-2xl border border-outline-variant dark:border-white/10 shadow-sm';
    $field = 'px-3 py-2 text-sm rounded-xl bg-surface-container dark:bg-[#252b3b] border border-outline-variant dark:border-white/10 text-on-surface dark:text-white';
@endphp

<div class="space-y-5 imagery-print" x-data="parcelImagery({ geometry: @js($geojson ? json_decode($geojson, true) : null), url: @js($url) })">
    <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <a href="{{ $back }}" class="inline-flex items-center gap-1 text-sm text-on-surface-variant dark:text-on-primary-container hover:text-secondary">
            <span class="material-symbols-outlined text-[18px]">chevron_right</span>{{ __('parcels.back_to_parcel') }}
        </a>
    </div>

    <div class="{{ $card }} p-5">
        <h1 class="flex items-center gap-2 text-lg font-bold">
            <span class="material-symbols-outlined text-[22px] text-secondary">satellite_alt</span>
            {{ __('parcels.imagery_title') }} — <span class="data-tabular">{{ $parcel->parcel_no }}</span>
        </h1>
        <p class="text-xs text-on-surface-variant dark:text-on-primary-container mt-1">{{ __('parcels.imagery_hint') }}</p>

        @if ($geojson)
            <div class="flex flex-wrap items-end gap-3 mt-4 print:hidden">
                <label class="flex flex-col gap-1 text-xs text-on-surface-variant dark:text-on-primary-container">
                    {{ __('parcels.imagery_range') }}
                    <select x-model.number="range" class="{{ $field }}">
                        @foreach (\App\Services\Imagery\WaybackImagery::RANGES as $years)
                            <option value="{{ $years }}">{{ __('parcels.imagery_range_'.$years) }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="button" @click="load()" :disabled="loading"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-bold bg-primary text-white disabled:opacity-60">
                    <span class="material-symbols-outlined text-[18px]" :class="loading && 'animate-spin'" x-text="loading ? 'progress_activity' : 'photo_library'"></span>
                    {{ __('parcels.imagery_show') }}
                </button>
                <button type="button" x-show="years.length" x-cloak @click="window.print()"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-medium border border-outline-variant dark:border-white/10">
                    <span class="material-symbols-outlined text-[18px]">print</span>{{ __('parcels.print_report') }}
                </button>
            </div>
            <p x-show="loading" x-cloak class="text-sm mt-3 text-on-surface-variant dark:text-on-primary-container">{{ __('parcels.imagery_loading') }}</p>
            <p x-show="error" x-cloak class="text-sm mt-3 text-error" x-text="error"></p>
        @else
            <p class="text-sm mt-4 text-on-surface-variant dark:text-on-primary-container">{{ __('parcels.imagery_no_shape') }}</p>
        @endif
    </div>

    {{-- One picture per year --}}
    <section x-show="years.length" x-cloak class="{{ $card }} p-5">
        <div class="flex flex-wrap items-center gap-4 mb-4 text-xs text-on-surface-variant dark:text-on-primary-container">
            <span class="flex items-center gap-1.5"><span class="w-4 h-1 rounded bg-[#ffe08f]"></span>{{ __('parcels.imagery_boundary') }}</span>
            <span class="flex items-center gap-1.5"><span class="w-4 h-3 rounded-sm bg-[#ffe08f]/30"></span>{{ __('parcels.imagery_band') }}</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
            <template x-for="y in years" :key="y.year">
                <figure class="flex flex-col h-full rounded-xl overflow-hidden border border-outline-variant dark:border-white/10 break-inside-avoid">
                    <button type="button" @click="enlarge(y.year)" class="block bg-[#1f2933]" :title="@js(__('parcels.imagery_enlarge'))">
                        <canvas :data-year="y.year" class="w-full h-auto aspect-square object-contain"></canvas>
                    </button>
                    <figcaption class="p-3 text-xs space-y-0.5">
                        <p class="flex items-center justify-between gap-2">
                            <span class="text-base font-bold data-tabular" x-text="y.year"></span>
                            <span x-show="y.same" class="px-2 py-0.5 rounded-full bg-tertiary-container/40 text-[11px]">{{ __('parcels.imagery_same') }}</span>
                        </p>
                        <p class="text-on-surface-variant dark:text-on-primary-container">
                            <span x-text="y.captured ? @js(__('parcels.imagery_captured')) : @js(__('parcels.imagery_released'))"></span>
                            <span class="data-tabular" dir="ltr" x-text="y.captured ?? y.release_date"></span>
                            <span x-show="y.provider" x-text="'· ' + y.provider"></span>
                        </p>
                    </figcaption>
                </figure>
            </template>
        </div>
    </section>

    {{-- Two years, one over the other, with a handle to slide between them --}}
    <section x-show="years.length > 1" x-cloak class="{{ $card }} p-5 print:hidden">
        <h2 class="flex items-center gap-2 text-sm font-semibold mb-3">
            <span class="material-symbols-outlined text-[18px] text-secondary">compare</span>{{ __('parcels.imagery_compare') }}
        </h2>
        <div class="flex flex-wrap items-center gap-3 mb-3 text-sm">
            <select x-model.number="compareA" @change="drawCompare()" class="{{ $field }}">
                <template x-for="y in years" :key="'a' + y.year"><option :value="y.year" x-text="y.year" :selected="y.year === compareA"></option></template>
            </select>
            <span class="material-symbols-outlined text-[18px]">swap_horiz</span>
            <select x-model.number="compareB" @change="drawCompare()" class="{{ $field }}">
                <template x-for="y in years" :key="'b' + y.year"><option :value="y.year" x-text="y.year" :selected="y.year === compareB"></option></template>
            </select>
        </div>
        <div class="relative max-w-2xl mx-auto rounded-xl overflow-hidden bg-[#1f2933]" dir="ltr">
            <canvas x-ref="compareA" class="block w-full h-auto"></canvas>
            <canvas x-ref="compareB" class="absolute inset-0 block w-full h-auto" :style="`clip-path: inset(0 0 0 ${split}%)`"></canvas>
            <div class="absolute inset-y-0 w-0.5 bg-white shadow pointer-events-none" :style="`left: ${split}%`"></div>
            <span class="absolute top-2 left-2 px-2 py-0.5 rounded bg-black/60 text-white text-xs data-tabular" x-text="compareA"></span>
            <span class="absolute top-2 right-2 px-2 py-0.5 rounded bg-black/60 text-white text-xs data-tabular" x-text="compareB"></span>
        </div>
        <input type="range" min="0" max="100" x-model.number="split" class="w-full max-w-2xl mx-auto block mt-3" dir="ltr" aria-label="{{ __('parcels.imagery_compare') }}">
    </section>

    <p x-show="years.length" x-cloak class="text-[11px] text-on-surface-variant dark:text-on-primary-container">{{ __('parcels.imagery_credit') }}</p>

    {{-- One year, large --}}
    <div x-show="enlarged !== null" x-cloak @keydown.escape.window="enlarged = null" @click.self="enlarged = null"
         class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/80 p-4 print:hidden">
        <div class="relative max-w-4xl w-full">
            <button type="button" @click="enlarged = null" class="absolute -top-10 end-0 text-white"><span class="material-symbols-outlined">close</span></button>
            <canvas x-ref="enlarged" class="block w-full h-auto max-h-[85vh] object-contain rounded-xl"></canvas>
            <p class="text-white text-sm mt-2 data-tabular" x-text="enlarged"></p>
        </div>
    </div>
</div>

@push('scripts')
    <style>
        @media print {
            body * { visibility: hidden; }
            .imagery-print, .imagery-print * { visibility: visible; }
            .imagery-print { position: absolute; inset: 0; }
        }
    </style>
    @vite('resources/js/parcel-imagery.js')
@endpush
