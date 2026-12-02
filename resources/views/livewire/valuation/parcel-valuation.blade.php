@php
    $card = 'bg-surface-container-lowest dark:bg-[#1a1f2e] rounded-2xl border border-outline-variant dark:border-white/10 shadow-sm';
    $field = 'w-full px-3 py-2 text-sm rounded-xl bg-surface-container dark:bg-[#252b3b] border border-outline-variant dark:border-white/10 text-on-surface dark:text-white';
    $r = $result;
    $ok = ($r['status'] ?? null) === 'ok';
    $tone = ['high' => 'bg-secondary text-white', 'medium' => 'bg-tertiary-container text-on-tertiary-container', 'low' => 'bg-error-container text-on-error-container'];
    $money = fn ($v) => $v === null ? '—' : number_format((float) $v);
@endphp

<div class="space-y-5">
    {{-- Run --}}
    <div class="{{ $card }} p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="flex items-center gap-2 text-lg font-bold">
                    <span class="material-symbols-outlined text-[22px] text-secondary">price_check</span>{{ __('valuation.title') }}
                </h2>
                <p class="text-xs text-on-surface-variant dark:text-on-primary-container mt-1 max-w-2xl">{{ __('valuation.hint') }}</p>
            </div>
            <button type="button" wire:click="run" wire:loading.attr="disabled"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-bold bg-primary text-white disabled:opacity-60">
                <span class="material-symbols-outlined text-[18px]" wire:loading.class="animate-spin" wire:target="run">calculate</span>
                {{ $r ? __('valuation.rerun') : __('valuation.run') }}
            </button>
        </div>

        @if ($mode === 'staff')
            {{-- Asking prices found on listing sites, as extra comparables --}}
            <div class="mt-4 border-t border-outline-variant dark:border-white/10 pt-4">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <p class="text-sm font-semibold">{{ __('valuation.listings_title') }}</p>
                    <button type="button" wire:click="addListing" class="inline-flex items-center gap-1 text-xs font-medium text-primary dark:text-tertiary-container">
                        <span class="material-symbols-outlined text-[16px]">add</span>{{ __('valuation.listing_add') }}
                    </button>
                </div>
                <p class="text-xs text-on-surface-variant dark:text-on-primary-container mb-3">{{ __('valuation.listings_hint') }}</p>
                @foreach ($listings as $i => $l)
                    <div class="grid grid-cols-1 sm:grid-cols-[1fr_1fr_2fr_auto] gap-2 mb-2" wire:key="listing-{{ $i }}">
                        <input type="number" min="1" wire:model="listings.{{ $i }}.price" placeholder="{{ __('valuation.listing_price') }}" class="{{ $field }}" dir="ltr">
                        <input type="number" min="1" wire:model="listings.{{ $i }}.area" placeholder="{{ __('valuation.listing_area') }}" class="{{ $field }}" dir="ltr">
                        <input type="text" maxlength="120" wire:model="listings.{{ $i }}.note" placeholder="{{ __('valuation.listing_note') }}" class="{{ $field }}">
                        <button type="button" wire:click="removeListing({{ $i }})" class="px-2 text-error" aria-label="{{ __('valuation.listing_remove') }}"><span class="material-symbols-outlined">delete</span></button>
                    </div>
                    @error("listings.$i.price") <p class="text-xs text-error">{{ $message }}</p> @enderror
                    @error("listings.$i.area") <p class="text-xs text-error">{{ $message }}</p> @enderror
                @endforeach
            </div>
        @endif

        <p wire:loading wire:target="run" class="text-sm mt-3 text-on-surface-variant dark:text-on-primary-container">{{ __('valuation.running') }}</p>
    </div>

    @if ($r && ! $ok)
        <div class="{{ $card }} p-5 flex items-start gap-3">
            <span class="material-symbols-outlined text-[28px] text-error">info</span>
            <div>
                <p class="font-semibold">{{ __('valuation.status_'.$r['status']) }}</p>
                <p class="text-xs text-on-surface-variant dark:text-on-primary-container mt-1">{{ __('valuation.status_'.$r['status'].'_hint') }}</p>
            </div>
        </div>
    @endif

    @if ($ok)
        {{-- The figure --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="{{ $card }} p-5 lg:col-span-2">
                <div class="flex flex-wrap items-center gap-2 mb-3">
                    <span class="px-3 py-1 rounded-full text-xs font-bold {{ $tone[$r['confidence']] ?? $tone['low'] }}">{{ __('valuation.confidence_'.$r['confidence']) }}</span>
                    <span class="text-xs text-on-surface-variant dark:text-on-primary-container">{{ __('valuation.basis_'.$r['basis'], ['n' => $r['deals']]) }}</span>
                </div>
                <p class="text-xs text-on-surface-variant dark:text-on-primary-container">{{ __('valuation.value') }}</p>
                <p class="text-3xl font-bold text-secondary data-tabular">{{ $money($r['value']['mid']) }} <span class="text-sm font-normal">{{ __('parcels.currency') }}</span></p>
                <p class="text-sm data-tabular mt-1">{{ __('valuation.range') }}: <span dir="ltr">{{ $money($r['value']['low']) }} – {{ $money($r['value']['high']) }}</span></p>

                <dl class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-4 text-sm">
                    <div><dt class="text-xs text-on-surface-variant dark:text-on-primary-container">{{ __('valuation.ppm') }}</dt><dd class="font-bold data-tabular">{{ $money($r['ppm']['mid']) }}</dd></div>
                    <div><dt class="text-xs text-on-surface-variant dark:text-on-primary-container">{{ __('valuation.ppm_range') }}</dt><dd class="font-bold data-tabular" dir="ltr">{{ $money($r['ppm']['low']) }} – {{ $money($r['ppm']['high']) }}</dd></div>
                    <div><dt class="text-xs text-on-surface-variant dark:text-on-primary-container">{{ __('valuation.area') }}</dt><dd class="font-bold data-tabular">{{ $money($r['area']) }} {{ __('dashboard.area_unit_sqm') }}</dd></div>
                    <div><dt class="text-xs text-on-surface-variant dark:text-on-primary-container">{{ __('valuation.class') }}</dt><dd class="font-bold">{{ $r['class'] }}</dd></div>
                </dl>
            </div>

            {{-- What moved it --}}
            <div class="{{ $card }} p-5">
                <h3 class="text-sm font-semibold mb-3">{{ __('valuation.adjustments') }}</h3>
                <p class="flex justify-between text-sm"><span>{{ __('valuation.base_ppm') }}</span><span class="data-tabular font-bold">{{ $money($r['base_ppm']) }}</span></p>
                <ul class="mt-2 space-y-1 text-sm">
                    @forelse ($r['adjustments'] as $a)
                        <li class="flex justify-between"><span>{{ __('valuation.adj_'.$a['key']) }}</span>
                            <span class="data-tabular {{ $a['pct'] >= 0 ? 'text-secondary' : 'text-error' }}" dir="ltr">{{ $a['pct'] >= 0 ? '+' : '' }}{{ $a['pct'] }}%</span></li>
                    @empty
                        <li class="text-xs text-on-surface-variant dark:text-on-primary-container">{{ __('valuation.no_adjustments') }}</li>
                    @endforelse
                </ul>
                @if ($r['services'])
                    <h3 class="text-sm font-semibold mt-4 mb-2">{{ __('valuation.services') }} <span class="data-tabular text-xs">({{ $r['services']['score'] }}/100)</span></h3>
                    <ul class="space-y-1 text-xs">
                        @foreach ($r['services']['kinds'] as $kind => $s)
                            <li class="flex justify-between"><span>{{ __('valuation.service_'.$kind) }}</span>
                                <span class="data-tabular">{{ $s['distance'] === null ? __('valuation.not_found') : number_format($s['distance']).' '.__('valuation.metres') }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        {{-- The sales behind it --}}
        <div class="{{ $card }} p-5">
            <h3 class="text-sm font-semibold mb-3">{{ __('valuation.comparables', ['n' => count($r['comparables'])]) }}</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-xs text-on-surface-variant dark:text-on-primary-container">
                        <tr class="text-start">
                            <th class="text-start py-2">{{ __('valuation.col_date') }}</th>
                            <th class="text-start py-2">{{ __('valuation.col_district') }}</th>
                            <th class="text-start py-2">{{ __('valuation.col_area') }}</th>
                            <th class="text-start py-2">{{ __('valuation.col_ppm') }}</th>
                            <th class="text-start py-2">{{ __('valuation.col_adjusted') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($r['comparables'] as $c)
                            <tr class="border-t border-outline-variant dark:border-white/10">
                                <td class="py-2 data-tabular" dir="ltr">{{ $c['date'] }}</td>
                                <td class="py-2">{{ $c['district'] }} @if ($c['listing']) <span class="text-[11px] px-1.5 rounded bg-tertiary-container/40">{{ __('valuation.listing_badge') }}</span> @endif</td>
                                <td class="py-2 data-tabular">{{ $money($c['area']) }}</td>
                                <td class="py-2 data-tabular">{{ $money($c['ppm']) }}</td>
                                <td class="py-2 data-tabular font-semibold">{{ $money($c['adjusted']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-on-surface-variant dark:text-on-primary-container mt-3">{{ __('valuation.source', ['date' => $r['data_until'] ?? '—']) }}</p>
        </div>
    @endif

    @if ($history->count() > 1)
        <div class="{{ $card }} p-5">
            <h3 class="text-sm font-semibold mb-2">{{ __('valuation.history') }}</h3>
            <ul class="text-sm space-y-1">
                @foreach ($history as $h)
                    <li class="flex flex-wrap justify-between gap-2">
                        <span class="data-tabular text-xs" dir="ltr">{{ $h->created_at?->format('Y-m-d H:i') }}</span>
                        <span class="data-tabular">{{ $money($h->value) }} {{ __('parcels.currency') }} · {{ __('valuation.confidence_'.$h->confidence) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <p class="text-xs text-on-surface-variant dark:text-on-primary-container flex items-start gap-1.5">
        <span class="material-symbols-outlined text-[16px]">gavel</span>{{ __('valuation.disclaimer') }}
    </p>
</div>
