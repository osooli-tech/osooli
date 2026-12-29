<div>
    {{-- Header --}}
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-on-surface dark:text-white">{{ __('audit_logs.title') }}</h1>
        <p class="text-sm text-on-surface-variant mt-1">{{ __('audit_logs.subtitle') }}</p>
    </div>

    {{-- Filters --}}
    <div class="bg-surface-container-low dark:bg-[#1a2e42] rounded-2xl p-4 mb-5 flex flex-wrap gap-3 items-end">

        {{-- Search --}}
        <div class="relative flex-1 min-w-[200px]">
            <span class="material-symbols-outlined absolute top-1/2 -translate-y-1/2 start-3 text-on-surface-variant text-xl pointer-events-none">search</span>
            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('audit_logs.search_placeholder') }}"
                class="w-full ps-10 pe-4 py-2 rounded-xl border border-surface-container-highest dark:border-[#2a3f55] bg-white dark:bg-[#0f2235] text-on-surface dark:text-white placeholder-on-surface-variant text-sm focus:outline-none focus:ring-2 focus:ring-primary"
            >
        </div>

        {{-- Action filter --}}
        <select
            wire:model.live="actionFilter"
            class="rounded-xl border border-surface-container-highest dark:border-[#2a3f55] bg-white dark:bg-[#0f2235] text-on-surface dark:text-white text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary"
        >
            <option value="all">{{ __('audit_logs.filter_all') }}</option>
            @foreach($actionOptions as $act)
                <option value="{{ $act }}">{{ \App\Support\AuditActions::label($act) }}</option>
            @endforeach
        </select>

        {{-- Date --}}
        <x-table.created-filter />

        @if ($this->filteringByCreatedAt())
            <button wire:click="clearCreatedAtFilter"
                    class="flex items-center gap-1.5 px-4 py-2 text-sm rounded-xl
                           text-error border border-error/30 hover:bg-error/10 transition-colors">
                <span class="material-symbols-outlined text-[16px]">filter_alt_off</span>
                {{ __('common.clear') }}
            </button>
        @endif

    </div>

    {{-- Table --}}
    <div class="bg-white dark:bg-[#0f2235] rounded-2xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-surface-container dark:bg-[#1a2e42] text-on-surface-variant text-xs uppercase tracking-wider">
                        <th class="px-4 py-3 text-start font-medium">{{ __('audit_logs.col_user') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('audit_logs.col_action') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('audit_logs.col_target') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('audit_logs.col_ip') }}</th>
                        <x-table.created-header :sort="$createdSort" :label="__('audit_logs.col_date')" />
                    </tr>
                </thead>
                <tbody class="divide-y divide-surface-container dark:divide-[#1a2e42]">
                    @forelse($logs as $log)
                        <tr class="hover:bg-surface-container-low dark:hover:bg-[#162840] transition-colors">

                            {{-- User --}}
                            <td class="px-4 py-3">
                                @if($log->user)
                                    <div class="flex items-center gap-2">
                                        <div class="w-7 h-7 rounded-full bg-primary-container flex items-center justify-center text-xs font-bold text-on-primary-container shrink-0">
                                            {{ mb_substr($log->user->name, 0, 1) }}
                                        </div>
                                        <span class="text-on-surface dark:text-white">{{ $log->user->name }}</span>
                                    </div>
                                @else
                                    <span class="text-on-surface-variant italic">{{ \App\Support\AuditActions::actorLabel($log) }}</span>
                                @endif
                            </td>

                            {{-- Action chip --}}
                            <td class="px-4 py-3">
                                @php
                                    $chip = match(\App\Support\AuditActions::kind($log->action)) {
                                        'login'    => ['bg-secondary-container text-on-secondary-container', 'login'],
                                        'logout'   => ['bg-surface-container text-on-surface-variant', 'logout'],
                                        'download' => ['bg-primary-fixed text-on-primary-fixed', 'download'],
                                        'export'   => ['bg-tertiary-container text-on-tertiary-container', 'table_chart'],
                                        'create'   => ['bg-secondary/10 text-secondary', 'add_circle'],
                                        'update'   => ['bg-primary/10 text-primary', 'edit'],
                                        'geometry' => ['bg-primary/10 text-primary', 'pentagon'],
                                        'archive'  => ['bg-tertiary/10 text-tertiary', 'inventory_2'],
                                        'restore'  => ['bg-secondary/10 text-secondary', 'unarchive'],
                                        'delete'   => ['bg-error/10 text-error', 'delete'],
                                        'approve'  => ['bg-secondary/10 text-secondary', 'verified'],
                                        'reject'   => ['bg-error/10 text-error', 'block'],
                                        default    => ['bg-surface-container-high text-on-surface-variant', 'info'],
                                    };
                                @endphp
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium {{ $chip[0] }}">
                                    <span class="material-symbols-outlined text-xs">{{ $chip[1] }}</span>
                                    {{ \App\Support\AuditActions::label($log->action) }}
                                </span>
                            </td>

                            {{-- Target --}}
                            <td class="px-4 py-3 text-on-surface-variant">
                                @if($log->target_type && $log->target_id)
                                    <span class="text-xs bg-surface-container dark:bg-[#1a2e42] px-2 py-0.5 rounded">
                                        {{ \App\Support\AuditActions::targetLabel($log->target_type) }}
                                        <span class="font-mono" dir="ltr">#{{ $log->target_id }}</span>
                                    </span>
                                @else
                                    {{ __('audit_logs.no_target') }}
                                @endif
                            </td>

                            {{-- IP --}}
                            <td class="px-4 py-3">
                                <span class="font-mono text-xs text-on-surface-variant" dir="ltr">{{ $log->ip_address ?? '—' }}</span>
                            </td>

                            {{-- Date --}}
                            <x-table.created-cell :date="$log->created_at" class="text-xs" />

                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-16 text-center">
                                <span class="material-symbols-outlined text-4xl text-on-surface-variant block mb-2">list_alt</span>
                                <p class="text-on-surface-variant">
                                    {{ $search || $actionFilter !== 'all' ? __('audit_logs.empty_filtered') : __('audit_logs.empty') }}
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($logs->hasPages())
            <div class="px-4 py-3 border-t border-surface-container dark:border-[#1a2e42]">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</div>
