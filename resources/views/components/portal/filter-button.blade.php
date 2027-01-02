@props(['active' => false])

{{-- Phone only: opens the filters beside it (Alpine `filters`); the dot says one is in use. --}}
<button type="button" @click="filters = ! filters" :aria-expanded="filters"
        class="md:hidden relative flex items-center gap-1.5 px-4 h-11 text-sm font-medium rounded-xl border border-outline-variant dark:border-white/20 text-on-surface dark:text-white">
    <span class="material-symbols-outlined text-[18px]">filter_alt</span>{{ __('portal.filters') }}
    @if ($active)<span class="absolute -top-1 -end-1 w-3 h-3 rounded-full bg-secondary ring-2 ring-white dark:ring-[#1a1f2e]"></span>@endif
</button>
