@php
    $card = 'bg-surface-container-lowest dark:bg-[#1a1f2e] rounded-2xl border border-outline-variant dark:border-white/10 shadow-sm';
    $field = 'w-full px-3 py-2 text-sm rounded-xl bg-surface-container dark:bg-[#252b3b] border border-outline-variant dark:border-white/10 text-on-surface dark:text-white';
@endphp

<div class="space-y-5">
    {{-- Market data loaded --}}
    <div class="{{ $card }} p-5 flex flex-wrap items-center gap-3">
        <span class="material-symbols-outlined text-[26px] text-secondary">database</span>
        <div>
            <h2 class="font-semibold">{{ __('valuation.data_title') }}</h2>
            <p class="text-sm text-on-surface-variant dark:text-on-primary-container data-tabular">
                @if ($data->n > 0)
                    {{ __('valuation.data_rows', ['n' => number_format($data->n), 'from' => $data->from_date, 'to' => $data->to_date]) }}
                @else
                    {{ __('valuation.data_empty') }}
                @endif
            </p>
        </div>
    </div>

    {{-- District links --}}
    <div class="{{ $card }} p-5">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
            <div>
                <h2 class="font-semibold">{{ __('valuation.links_title') }}</h2>
                <p class="text-xs text-on-surface-variant dark:text-on-primary-container mt-1 max-w-2xl">{{ __('valuation.links_hint') }}</p>
            </div>
            <button type="button" wire:click="autoLinkAll" wire:loading.attr="disabled"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-bold bg-primary text-white disabled:opacity-60">
                <span class="material-symbols-outlined text-[18px]">auto_fix_high</span>{{ __('valuation.links_auto') }}
            </button>
        </div>

        <ul class="divide-y divide-outline-variant dark:divide-white/10">
            @foreach ($districts as $row)
                @php $d = $row['district']; @endphp
                <li class="py-3" wire:key="d-{{ $d->id }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-medium">{{ $d->name_ar }} <span class="text-xs text-on-surface-variant dark:text-on-primary-container">— {{ $d->city?->name_ar }}، {{ $d->city?->region?->name_ar }}</span></p>
                            <p class="text-xs text-on-surface-variant dark:text-on-primary-container data-tabular">
                                {{ __('valuation.links_parcels', ['n' => $parcels[$d->id] ?? 0]) }} ·
                                @if ($d->marketLinks->isEmpty())
                                    <span class="text-error">{{ __('valuation.links_none') }}</span>
                                @else
                                    {{ __('valuation.links_deals', ['n' => number_format($row['deals'])]) }}
                                @endif
                            </p>
                            <div class="flex flex-wrap gap-1.5 mt-1">
                                @foreach ($d->marketLinks as $link)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-secondary/10 text-secondary">
                                        {{ $link->city_key }} / {{ $link->district_key }}
                                        <button type="button" wire:click="unlink({{ $link->id }})" aria-label="{{ __('valuation.links_unlink') }}"><span class="material-symbols-outlined text-[14px]">close</span></button>
                                    </span>
                                @endforeach
                            </div>
                        </div>
                        <button type="button" wire:click="toggle({{ $d->id }})" class="inline-flex items-center gap-1 text-xs font-medium text-primary dark:text-tertiary-container">
                            <span class="material-symbols-outlined text-[16px]">{{ $openDistrict === $d->id ? 'expand_less' : 'expand_more' }}</span>{{ __('valuation.links_suggest') }}
                        </button>
                    </div>

                    @if ($openDistrict === $d->id)
                        <div class="mt-3 rounded-xl bg-surface-container dark:bg-white/5 p-3 space-y-2">
                            <input type="text" wire:model.live.debounce.400ms="search" placeholder="{{ __('valuation.links_search') }}" class="{{ $field }}">
                            <ul class="max-h-72 overflow-y-auto space-y-1">
                                @forelse ($suggestions as $s)
                                    <li class="flex items-center justify-between gap-2 text-sm">
                                        <span>{{ $s['city'] }} / {{ $s['district'] }} <span class="text-xs data-tabular text-on-surface-variant dark:text-on-primary-container">({{ number_format($s['deals']) }})</span>
                                            @if ($s['exact']) <span class="material-symbols-outlined text-[14px] text-secondary align-middle">verified</span> @endif</span>
                                        <button type="button" wire:click="link({{ $d->id }}, @js($s['city_key']), @js($s['district_key']))" class="px-2 py-1 rounded-lg text-xs font-medium bg-primary text-white">{{ __('valuation.links_link') }}</button>
                                    </li>
                                @empty
                                    <li class="text-xs text-on-surface-variant dark:text-on-primary-container">{{ __('valuation.links_no_suggestions') }}</li>
                                @endforelse
                            </ul>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>

    {{-- Coefficients --}}
    <form wire:submit="saveCoefficients" class="{{ $card }} p-5">
        <h2 class="font-semibold mb-3">{{ __('valuation.coefficients_title') }}</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
            @foreach (array_keys(\App\Models\ValuationSetting::DEFAULTS) as $key)
                <label class="text-xs text-on-surface-variant dark:text-on-primary-container flex flex-col gap-1">
                    {{ __('valuation.coef_'.$key) }}
                    <input type="number" step="any" min="0" wire:model="coefficients.{{ $key }}" class="{{ $field }}" dir="ltr">
                    @error('coefficients.'.$key) <span class="text-error">{{ $message }}</span> @enderror
                </label>
            @endforeach
        </div>
        <button type="submit" class="mt-4 px-5 py-2 rounded-xl text-sm font-medium bg-primary text-white">{{ __('valuation.save') }}</button>
    </form>
</div>
