@php
    $activeRange = $this->getActiveDateRange();
    $orderScope = $this->tableFilters['order_scope']['value'] ?? 'valid';
    $scopeLabel = match ($orderScope) {
        'completed' => 'Completed Only',
        'all' => 'All Orders (Incl. Cancelled)',
        'cancelled' => 'Cancelled / Failed Only',
        default => 'Valid Orders (Incl. Pending)',
    };

    $widgetFilters = [
        'tableFilters' => $this->tableFilters ?? [],
    ];
    $filterHash = md5(json_encode([
        'preset' => $activeRange['preset'],
        'start' => $activeRange['start']?->toIso8601String(),
        'end' => $activeRange['end']?->toIso8601String(),
        'order_scope' => $orderScope,
    ]));
@endphp

<x-filament-panels::page
    @class([
        'fi-resource-list-records-page',
        'fi-resource-' . str_replace('/', '-', $this->getResource()::getSlug()),
    ])
>
    <div class="flex flex-col gap-y-6">
        {{-- Shared Date Range & Order Scope Filters --}}
        <x-filament::section>
            <x-filament-tables::filters
                :apply-action="$this->getTable()->getFiltersApplyAction()"
                :form="$this->getTableFiltersForm()"
            />

            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-gray-200 pt-3 text-xs dark:border-white/10">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 font-medium text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
                    <x-filament::icon icon="heroicon-m-calendar" class="h-3.5 w-3.5" />
                    Period: {{ $activeRange['label'] }}
                </span>

                <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-3 py-1 font-medium text-amber-700 dark:bg-amber-500/10 dark:text-amber-400">
                    Scope: {{ $scopeLabel }}
                </span>

                <span
                    wire:loading.flex
                    wire:target="tableFilters,resetTableFiltersForm"
                    class="hidden items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1 font-medium text-gray-700 dark:bg-white/10 dark:text-gray-300"
                >
                    <x-filament::loading-indicator class="h-3.5 w-3.5" />
                    Updating...
                </span>
            </div>
        </x-filament::section>

        @livewire(
            \App\Filament\Resources\SalesTopSellingProductsResource\Widgets\TopSellingProductsChart::class,
            $widgetFilters,
            key("top-selling-chart-{$filterHash}")
        )

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}

        {{ $this->table }}

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</x-filament-panels::page>
