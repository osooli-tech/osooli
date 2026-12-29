<div class="space-y-4">

    {{-- Search bar --}}
    @can('owners.create')
        <div class="flex justify-end mb-4">
            {{-- The modal is mounted once on the page wrapper, outside this
                 component, so the global dispatcher is what reaches it. --}}
            <button type="button"
                    onclick="Livewire.dispatch('owner-create')"
                    class="flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium
                           bg-primary text-white hover:bg-primary/90 transition">
                <span class="material-symbols-outlined text-[18px]">person_add</span>
                {{ __('owners.create_title') }}
            </button>
        </div>
    @endcan

    <div class="bg-surface-container-lowest dark:bg-[#1a1f2e] rounded-2xl p-4
                border border-outline-variant dark:border-white/10 shadow-sm">
        <div class="flex flex-wrap gap-3 items-end">

            <div class="flex-1 min-w-[220px]">
                <label class="block text-xs font-medium text-on-surface-variant dark:text-on-primary-container mb-1">
                    {{ __('owners.search_placeholder') }}
                </label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute top-1/2 -translate-y-1/2 start-3 text-[18px]
                                 text-on-surface-variant dark:text-on-primary-container pointer-events-none">
                        search
                    </span>
                    <input wire:model.live.debounce.400ms="search"
                           type="text"
                           placeholder="{{ __('owners.search_placeholder') }}"
                           class="w-full ps-9 pe-4 py-2 text-sm rounded-xl
                                  bg-surface-container dark:bg-[#252b3b]
                                  border border-outline-variant dark:border-white/10
                                  text-on-surface dark:text-white
                                  placeholder:text-on-surface-variant focus:outline-none
                                  focus:ring-2 focus:ring-primary/40" />
                </div>
            </div>

            <x-table.created-filter />

            @if ($search !== '' || $this->filteringByCreatedAt())
                <button wire:click="clearFilters"
                        class="flex items-center gap-1.5 px-4 py-2 text-sm rounded-xl
                               text-error border border-error/30 hover:bg-error/10 transition-colors">
                    <span class="material-symbols-outlined text-[16px]">filter_alt_off</span>
                    {{ __('owners.clear') }}
                </button>
            @endif

            @can('exports.create')
                <a href="{{ route('owners.export.excel', ['search' => $search]) }}"
                   class="ms-auto flex items-center gap-1.5 px-3 py-2 text-xs rounded-xl
                          border border-outline-variant dark:border-white/20
                          text-on-surface-variant dark:text-on-primary-container
                          hover:bg-surface-container dark:hover:bg-white/5 transition-colors">
                    <span class="material-symbols-outlined text-[15px]">grid_on</span>
                    {{ __('owners.export_excel') }}
                </a>
            @endcan

        </div>
    </div>

    {{-- Table --}}
    <div class="bg-surface-container-lowest dark:bg-[#1a1f2e] rounded-2xl
                border border-outline-variant dark:border-white/10 shadow-sm overflow-hidden">

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-outline-variant dark:border-white/10
                                bg-surface-container dark:bg-[#1e2435]">
                        <th class="text-start px-4 py-3 font-semibold text-on-surface-variant dark:text-on-primary-container">
                            {{ __('owners.name') }}
                        </th>
                        <th class="text-start px-4 py-3 font-semibold text-on-surface-variant dark:text-on-primary-container">
                            {{ __('owners.national_id') }}
                        </th>
                        <th class="text-start px-4 py-3 font-semibold text-on-surface-variant dark:text-on-primary-container">
                            {{ __('owners.phone') }}
                        </th>
                        <th class="text-start px-4 py-3 font-semibold text-on-surface-variant dark:text-on-primary-container">
                            {{ __('owners.parcel_count') }}
                        </th>
                        <th class="text-start px-4 py-3 font-semibold text-on-surface-variant dark:text-on-primary-container">
                            {{ __('owners.deed_count') }}
                        </th>
                        <x-table.created-header :sort="$createdSort" />
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($owners as $owner)
                        <tr class="border-b border-outline-variant dark:border-white/5 hover:bg-surface-container dark:hover:bg-white/5 transition-colors">

                            {{-- Name + avatar --}}
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-full bg-secondary/15 dark:bg-secondary/25
                                                flex items-center justify-center shrink-0
                                                text-secondary font-bold text-sm">
                                        {{ mb_substr($owner->name, 0, 1) }}
                                    </div>
                                    <span class="font-medium text-on-surface dark:text-white">
                                        {{ $owner->name }}
                                    </span>
                                </div>
                            </td>

                            {{-- National ID --}}
                            <td class="px-4 py-3 text-on-surface-variant dark:text-on-primary-container data-tabular" dir="ltr">
                                {{ $owner->national_id ?? '—' }}
                            </td>

                            {{-- Phone --}}
                            <td class="px-4 py-3 text-on-surface-variant dark:text-on-primary-container data-tabular" dir="ltr">
                                {{ \App\Support\PhoneNumber::display($owner->phone) ?? '—' }}
                            </td>

                            {{-- Parcel count --}}
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium
                                             bg-primary/10 text-primary dark:bg-primary/20 dark:text-white/90">
                                    {{ $owner->parcel_count + $owner->linked_count }}
                                </span>
                                @if ($owner->linked_count > 0)
                                    {{-- The count is the whole holding; the hint says how much of it is in others' names --}}
                                    <span class="block text-[11px] text-on-surface-variant dark:text-on-primary-container mt-1"
                                          title="{{ __('owners.linked_hint') }}">
                                        {{ __('owners.linked_count', ['count' => $owner->linked_count]) }}
                                    </span>
                                @endif
                            </td>

                            {{-- Deed count — every deed this owner has ever been linked to,
                                 which is not the same as parcel_count: a sale or gift transfer
                                 keeps the old deed on record for history after a new one
                                 replaces it, so this total can run well ahead of what they
                                 currently hold. --}}
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium
                                             bg-secondary/10 text-secondary dark:bg-secondary/20 dark:text-white/90"
                                      title="{{ __('owners.deed_count_hint') }}">
                                    {{ $owner->deeds_count }}
                                </span>
                                @if ($owner->deeds_count !== $owner->parcel_count)
                                    <span class="block text-[10px] text-on-surface-variant dark:text-on-primary-container mt-0.5">
                                        {{ __('owners.deed_count_historical_note', ['count' => $owner->parcel_count]) }}
                                    </span>
                                @endif
                            </td>

                            {{-- Date added --}}
                            <x-table.created-cell :date="$owner->created_at" />

                            {{-- Actions --}}
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <button wire:click="toggleExpand({{ $owner->id }})"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-xl
                                                   border border-outline-variant dark:border-white/10
                                                   text-on-surface-variant dark:text-on-primary-container
                                                   hover:bg-surface-container dark:hover:bg-white/5 transition-colors">
                                        <span class="material-symbols-outlined text-[15px]">
                                            {{ isset($expanded[$owner->id]) && $expanded[$owner->id] ? 'keyboard_arrow_up' : 'keyboard_arrow_down' }}
                                        </span>
                                        {{ __('owners.view_parcels') }}
                                    </button>

                                    {{-- Filters the map below to this owner's parcels --}}
                                    <button type="button"
                                            @click="$dispatch('owner-map-select', { id: {{ $owner->id }}, name: @js($owner->name) })"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-xl
                                                   bg-secondary/10 text-secondary dark:bg-secondary/20 dark:text-white/90
                                                   hover:bg-secondary/20 dark:hover:bg-secondary/30 transition-colors">
                                        <span class="material-symbols-outlined text-[15px]">map</span>
                                        {{ __('owners.show_on_map') }}
                                    </button>

                                    @can('exports.create')
                                        <a href="{{ route('owners.print', $owner) }}" data-report-language
                                           class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-xl
                                                  border border-outline-variant dark:border-white/10
                                                  text-on-surface-variant dark:text-on-primary-container
                                                  hover:bg-surface-container dark:hover:bg-white/5 transition-colors">
                                            <span class="material-symbols-outlined text-[15px]">picture_as_pdf</span>
                                            {{ __('owners.print_report') }}
                                        </a>
                                    @endcan
                                </div>
                            </td>

                        </tr>

                        {{-- Expanded parcels --}}
                        @if (isset($expanded[$owner->id]) && $expanded[$owner->id])
                            @php
                                $ownerParcels = $owner->currentDeeds()
                                    ->with(['parcel.plan', 'deedOwners' => fn ($q) => $q->where('owner_id', $owner->id)])
                                    ->get()
                                    ->map(fn ($deed) => [
                                        'parcel_no'       => $deed->parcel?->parcel_no,
                                        'plan_no'         => $deed->parcel?->plan?->plan_no,
                                        'deed_no'         => $deed->deed_no,
                                        'deed_date_hijri' => $deed->deed_date_hijri,
                                        'deed_area'       => $deed->deed_area,
                                        'parcel_id'       => $deed->parcel?->id,
                                        // This owner's own share of this deed. NULL is a real
                                        // value — the deed states the share in prose — so it is
                                        // shown as "—" rather than collapsed to zero.
                                        'share'           => $deed->deedOwners->first()?->ownership_share,
                                    ]);
                            @endphp
                            <tr>
                                <td colspan="7" class="bg-surface-container dark:bg-[#161f2e] px-4 py-4">
                                    {{-- Opens the shared modal instead of an inline editor
                                         per row: the modal covers all five columns, while
                                         the inline form only ever reached three. --}}
                                    @can('owners.edit')
                                        <div class="mb-4">
                                            <button type="button"
                                                    onclick="Livewire.dispatch('owner-edit', { ownerId: {{ $owner->id }} })"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium
                                                           bg-primary text-white hover:bg-primary/90 transition">
                                                <span class="material-symbols-outlined text-[16px]">edit</span>
                                                {{ __('owners.edit_title') }}
                                            </button>
                                        </div>
                                    @endcan

                                    <p class="text-xs font-semibold text-on-surface-variant dark:text-on-primary-container mb-3 uppercase tracking-wide">
                                        {{ __('owners.parcels_of') }} {{ $owner->name }}
                                    </p>
                                    <div class="overflow-x-auto rounded-xl border border-outline-variant dark:border-white/10">
                                        <table class="w-full text-xs">
                                            <thead>
                                                <tr class="bg-surface dark:bg-[#1a2435] border-b border-outline-variant dark:border-white/10">
                                                    <th class="text-start px-3 py-2 font-semibold text-on-surface-variant dark:text-on-primary-container">{{ __('parcels.parcel_no') }}</th>
                                                    <th class="text-start px-3 py-2 font-semibold text-on-surface-variant dark:text-on-primary-container">{{ __('parcels.plan_no') }}</th>
                                                    <th class="text-start px-3 py-2 font-semibold text-on-surface-variant dark:text-on-primary-container">{{ __('parcels.deed_no') }}</th>
                                                    <th class="text-start px-3 py-2 font-semibold text-on-surface-variant dark:text-on-primary-container">{{ __('parcels.deed_date') }}</th>
                                                    <th class="text-start px-3 py-2 font-semibold text-on-surface-variant dark:text-on-primary-container">{{ __('parcels.area_deed') }}</th>
                                                    <th class="text-start px-3 py-2 font-semibold text-on-surface-variant dark:text-on-primary-container">{{ __('owners.ownership_share') }}</th>
                                                    <th class="px-3 py-2"></th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-outline-variant dark:divide-white/5">
                                                @foreach ($ownerParcels as $op)
                                                    <tr class="hover:bg-surface-container dark:hover:bg-white/5 transition-colors">
                                                        <td class="px-3 py-2 font-medium text-on-surface dark:text-white data-tabular">{{ $op['parcel_no'] ?? '—' }}</td>
                                                        <td class="px-3 py-2 text-on-surface-variant dark:text-on-primary-container data-tabular">{{ $op['plan_no'] ?? '—' }}</td>
                                                        <td class="px-3 py-2 text-on-surface-variant dark:text-on-primary-container data-tabular">{{ $op['deed_no'] ?? '—' }}</td>
                                                        <td class="px-3 py-2 text-on-surface-variant dark:text-on-primary-container data-tabular">{{ $op['deed_date_hijri'] ?? '—' }}</td>
                                                        <td class="px-3 py-2 text-on-surface-variant dark:text-on-primary-container data-tabular">
                                                            {{ $op['deed_area'] ? number_format((float) $op['deed_area'], 0).' '.__('dashboard.area_unit_sqm') : '—' }}
                                                        </td>
                                                        <td class="px-3 py-2 data-tabular">
                                                            @if ($op['share'] === null)
                                                                <span class="text-on-surface-variant dark:text-on-primary-container/70">—</span>
                                                            @else
                                                                <span class="font-medium text-secondary">
                                                                    {{ rtrim(rtrim(number_format((float) $op['share'], 2), '0'), '.') }}%
                                                                </span>
                                                            @endif
                                                        </td>
                                                        <td class="px-3 py-2">
                                                            @if ($op['parcel_id'])
                                                                <div class="flex items-center gap-3">
                                                                    <a href="{{ route('parcels.show', $op['parcel_id']) }}"
                                                                       class="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline underline-offset-2">
                                                                        <span class="material-symbols-outlined text-[14px]">arrow_back_ios</span>
                                                                        {{ __('parcels.show') }}
                                                                    </a>

                                                                    {{-- Ownership is edited on the parcel page, inside the
                                                                         deed it belongs to: the editor needs every co-owner
                                                                         of that deed in view to keep the 100% ceiling
                                                                         meaningful, which a single owner's row cannot show. --}}
                                                                    @can('ownership.manage')
                                                                        <a href="{{ route('parcels.show', $op['parcel_id']) }}#deeds"
                                                                           class="inline-flex items-center gap-1 text-xs font-medium
                                                                                  text-on-surface-variant dark:text-on-primary-container
                                                                                  hover:text-primary transition-colors">
                                                                            <span class="material-symbols-outlined text-[14px]">percent</span>
                                                                            {{ __('owners.ownership_edit') }}
                                                                        </a>
                                                                    @endcan
                                                                </div>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>

                                    {{-- Parcels this owner handed on but stays the parent owner of: one portfolio per present holder --}}
                                    @php
                                        $linkedService = app(\App\Services\Owner\LinkedParcelsService::class);
                                        $linkedGroups = $owner->linked_count > 0 ? $linkedService->groups($owner, forStaff: true) : [];
                                        // Beside the portfolios of those they handed land to, the owner's own holdings read as their own portfolio, first.
                                        if ($linkedGroups !== [] && ($ownGroup = $linkedService->ownGroup($owner)) !== null) {
                                            array_unshift($linkedGroups, $ownGroup);
                                        }
                                    @endphp
                                    @if ($linkedGroups !== [])
                                        <div class="mt-5 pt-4 border-t border-outline-variant dark:border-white/10">
                                            <h4 class="flex items-center gap-1.5 text-xs font-semibold text-on-surface-variant dark:text-on-primary-container mb-3">
                                                <span class="material-symbols-outlined text-[16px]">family_restroom</span>
                                                {{ __('owners.linked_portfolios') }}
                                                <span class="font-normal">— {{ __('owners.linked_hint') }}</span>
                                            </h4>
                                            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
                                                @foreach ($linkedGroups as $group)
                                                    <div class="flex flex-col h-full rounded-xl p-3 bg-surface dark:bg-[#1a2435] border {{ ($group['own'] ?? false) ? 'border-tertiary-container ring-1 ring-tertiary-container/40' : 'border-outline-variant dark:border-white/10' }}">
                                                        <p class="font-medium text-sm text-on-surface dark:text-white">{{ __('owners.linked_portfolio_of', ['name' => $group['holder']]) }}</p>
                                                        <p class="text-xs text-on-surface-variant dark:text-on-primary-container data-tabular mt-1">
                                                            {{ $group['parcels_count'] }} {{ __('owners.portfolio_parcels_unit') }}
                                                            · {{ number_format($group['area']) }} {{ __('dashboard.area_unit_sqm') }}
                                                            @if ($group['value']) · {{ number_format($group['value']) }} {{ __('parcels.sar') }} @endif
                                                        </p>
                                                        <div class="flex flex-wrap gap-1.5 mt-2">
                                                            @foreach ($group['parcels'] as $row)
                                                                <a href="{{ route('parcels.show', $row['id']) }}"
                                                                   class="px-2 py-0.5 rounded-full text-[11px] data-tabular bg-primary/10 text-primary dark:bg-white/10 dark:text-white hover:bg-primary/20">
                                                                    {{ $row['parcel_no'] ?? '—' }}
                                                                </a>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif

                                    {{-- Owner-defined portfolios: splitting this owner's own holdings into
                                         named groups, distinct from the dashboard's city-based portfolios. --}}
                                    <div class="mt-5 pt-4 border-t border-outline-variant dark:border-white/10">
                                        <livewire:owners.portfolio-manager :owner-id="$owner->id" :key="'portfolio-'.$owner->id" />
                                    </div>

                                    {{-- Which phones open this owner in the portal --}}
                                    @can('portal_accounts.view')
                                        <div class="mt-5 pt-4 border-t border-outline-variant dark:border-white/10">
                                            <livewire:owners.portal-access-panel :owner-id="$owner->id" :key="'portal-access-'.$owner->id" />
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @endif

                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-16 text-center">
                                <div class="flex flex-col items-center gap-3
                                            text-on-surface-variant dark:text-on-primary-container">
                                    <span class="material-symbols-outlined text-[48px] opacity-30">person_search</span>
                                    <p class="text-sm">{{ __('owners.no_results') }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($owners->hasPages())
            <div class="px-4 py-3 border-t border-outline-variant dark:border-white/10">
                {{ $owners->links() }}
            </div>
        @endif

    </div>

</div>
