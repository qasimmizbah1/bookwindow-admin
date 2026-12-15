@php
    $activeRange = $this->getActiveDateRange();
    $paymentMethod = $this->tableFilters['payment_method']['value'] ?? 'all';
    $orderScope = $this->tableFilters['order_scope']['value'] ?? 'all';

    $widgetFilters = [
        'tableFilters' => $this->tableFilters ?? [],
    ];
    $filterHash = md5(json_encode([
        'start' => $activeRange['start']?->toIso8601String(),
        'end' => $activeRange['end']?->toIso8601String(),
        'payment_method' => $paymentMethod,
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
        {{-- Shared Date Range, Payment Method & Order Scope Filters --}}
        <x-filament::section>
            <x-filament-tables::filters
                :apply-action="$this->getTable()->getFiltersApplyAction()"
                :form="$this->getTableFiltersForm()"
            />

            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-gray-200 pt-3 text-xs dark:border-white/10">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 font-medium text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
                    <x-filament::icon icon="heroicon-m-calendar" class="h-3.5 w-3.5" />
                    Table &amp; Summary: {{ $activeRange['label'] }}
                    @if ($activeRange['is_all_time'])
                        (Chart shows Last 30 Days)
                    @endif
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

        {{-- Payment Method & Cancelled Orders Graph + Summary Card --}}
        <x-filament::grid :default="1" :lg="3" class="gap-6">
            @livewire(
                \App\Filament\Resources\SalesOrdersResource\Widgets\SalesByPaymentMethodChart::class,
                $widgetFilters,
                key("payment-chart-{$filterHash}")
            )

            @livewire(
                \App\Filament\Resources\SalesAnalyticsResource\Widgets\PaymentMethodComparisonWidget::class,
                $widgetFilters,
                key("payment-summary-{$filterHash}")
            )
        </x-filament::grid>

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}

        {{ $this->table }}

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</x-filament-panels::page>
