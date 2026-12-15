@php
    $service = app(\App\Services\SalesAnalyticsService::class);
    $activeRange = $this->getActiveDateRange();
    $compareRange = $this->getActiveCompareRange();
    $orderScope = $this->tableFilters['order_scope']['value'] ?? 'valid';
    $scopeLabel = match ($orderScope) {
        'cancelled' => 'Cancelled / Failed Only',
        'all' => 'All Orders',
        default => 'Valid Orders Only',
    };

    $commonFilters = [
        'payment_method' => $this->tableFilters['payment_method']['value'] ?? null,
        'has_coupon' => $this->tableFilters['has_coupon']['value'] ?? null,
    ];

    $compareSummary = null;
    if ($compareRange) {
        $primaryStats = $service->getSalesBreakdown($activeRange['start'], $activeRange['end'], $commonFilters);
        $compareStats = $service->getSalesBreakdown($compareRange['start'], $compareRange['end'], $commonFilters);
        $compareSummary = [
            'primary' => $primaryStats,
            'compare' => $compareStats,
            'orders_delta' => $service->calculatePercentageDelta($primaryStats['valid_orders'], $compareStats['valid_orders']),
            'sales_delta' => $service->calculatePercentageDelta($primaryStats['total_sales'], $compareStats['total_sales']),
        ];
    }

    $widgetFilters = [
        'tableFilters' => $this->tableFilters ?? [],
    ];
    $filterHash = md5(json_encode([
        'preset' => $activeRange['preset'],
        'start' => $activeRange['start']?->toIso8601String(),
        'end' => $activeRange['end']?->toIso8601String(),
        'compare_start' => $compareRange ? $compareRange['start']->toIso8601String() : null,
        'compare_end' => $compareRange ? $compareRange['end']->toIso8601String() : null,
        'payment_method' => $commonFilters['payment_method'],
        'has_coupon' => $commonFilters['has_coupon'],
    ]));
@endphp

<x-filament-panels::page
    @class([
        'fi-resource-list-records-page',
        'fi-resource-' . str_replace('/', '-', $this->getResource()::getSlug()),
    ])
>
    <div class="flex flex-col gap-y-6">
        {{-- Global Date Range, Compare & Report Filters --}}
        <x-filament::section>
            <x-filament-tables::filters
                :apply-action="$this->getTable()->getFiltersApplyAction()"
                :form="$this->getTableFiltersForm()"
            />

            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-gray-200 pt-3 text-xs dark:border-white/10">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 font-medium text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
                    <x-filament::icon icon="heroicon-m-calendar" class="h-3.5 w-3.5" />
                    Selected Period: {{ $activeRange['label'] }}
                </span>

                @if ($compareRange)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-3 py-1 font-medium text-blue-700 dark:bg-blue-500/10 dark:text-blue-400">
                        <x-filament::icon icon="heroicon-m-arrows-right-left" class="h-3.5 w-3.5" />
                        Comparing With: {{ $compareRange['label'] }}
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1 font-medium text-gray-600 dark:bg-white/5 dark:text-gray-400">
                        Compare: Off
                    </span>
                @endif

                <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-3 py-1 font-medium text-amber-700 dark:bg-amber-500/10 dark:text-amber-400">
                    Scope: {{ $scopeLabel }}
                </span>

                <span
                    wire:loading.flex
                    wire:target="tableFilters,resetTableFiltersForm,setAnalyticsTab"
                    class="hidden items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1 font-medium text-gray-700 dark:bg-white/10 dark:text-gray-300"
                >
                    <x-filament::loading-indicator class="h-3.5 w-3.5" />
                    Updating analytics...
                </span>
            </div>

            @if ($compareSummary)
                <div class="mt-3 grid grid-cols-1 gap-3 rounded-lg border border-blue-200/70 bg-blue-50/50 p-3 text-xs dark:border-blue-500/20 dark:bg-blue-500/5 md:grid-cols-3">
                    <div>
                        <div class="text-gray-500 dark:text-gray-400">Selected ({{ $activeRange['label'] }})</div>
                        <div class="mt-0.5 text-sm font-semibold text-gray-950 dark:text-white">
                            {{ number_format($compareSummary['primary']['valid_orders']) }} orders • ₹{{ number_format($compareSummary['primary']['total_sales'], 2) }}
                        </div>
                    </div>

                    <div>
                        <div class="text-gray-500 dark:text-gray-400">Compare ({{ $compareRange['label'] }})</div>
                        <div class="mt-0.5 text-sm font-semibold text-gray-950 dark:text-white">
                            {{ number_format($compareSummary['compare']['valid_orders']) }} orders • ₹{{ number_format($compareSummary['compare']['total_sales'], 2) }}
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <div class="text-gray-500 dark:text-gray-400">Difference</div>
                            <div class="mt-0.5 flex flex-wrap items-center gap-2 text-sm font-semibold">
                                @php
                                    $sDelta = $compareSummary['sales_delta'];
                                    $oDelta = $compareSummary['orders_delta'];
                                @endphp
                                <span @class([
                                    'text-emerald-600 dark:text-emerald-400' => ($sDelta ?? 0) > 0,
                                    'text-rose-600 dark:text-rose-400' => ($sDelta ?? 0) < 0,
                                    'text-gray-600 dark:text-gray-300' => $sDelta === null || $sDelta == 0,
                                ])>
                                    Sales: {{ $sDelta === null ? 'New' : (($sDelta > 0 ? '+' : '') . number_format($sDelta, 1) . '%') }}
                                </span>
                                <span class="text-gray-400">|</span>
                                <span @class([
                                    'text-emerald-600 dark:text-emerald-400' => ($oDelta ?? 0) > 0,
                                    'text-rose-600 dark:text-rose-400' => ($oDelta ?? 0) < 0,
                                    'text-gray-600 dark:text-gray-300' => $oDelta === null || $oDelta == 0,
                                ])>
                                    Orders: {{ $oDelta === null ? 'New' : (($oDelta > 0 ? '+' : '') . number_format($oDelta, 1) . '%') }}
                                </span>
                            </div>
                        </div>

                        @if ($analyticsTab !== 'overview')
                            <button
                                type="button"
                                wire:click="setAnalyticsTab('overview')"
                                class="shrink-0 rounded-md bg-blue-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-blue-500"
                            >
                                View Graphs
                            </button>
                        @endif
                    </div>
                </div>
            @endif
        </x-filament::section>

        {{-- Inner Tabs: Overview & Graphs vs Orders Data & Export --}}
        <x-filament::tabs label="Sales Analytics Sections">
            <x-filament::tabs.item
                :active="$analyticsTab === 'overview'"
                icon="heroicon-m-chart-bar"
                wire:click="setAnalyticsTab('overview')"
            >
                Overview &amp; Graphs
            </x-filament::tabs.item>

            <x-filament::tabs.item
                :active="$analyticsTab === 'orders'"
                icon="heroicon-m-table-cells"
                wire:click="setAnalyticsTab('orders')"
            >
                Orders Data &amp; Export
            </x-filament::tabs.item>
        </x-filament::tabs>

        @if ($analyticsTab === 'overview')
            <div class="flex flex-col gap-y-6">
                @livewire(
                    \App\Filament\Resources\SalesAnalyticsResource\Widgets\SalesPeriodKpiOverview::class,
                    $widgetFilters,
                    key("sales-kpi-{$filterHash}")
                )

                <x-filament::grid :default="1" :lg="3" class="gap-6">
                    @livewire(
                        \App\Filament\Resources\SalesAnalyticsResource\Widgets\TotalSalesOverTimeChart::class,
                        $widgetFilters,
                        key("sales-line-{$filterHash}")
                    )

                    @livewire(
                        \App\Filament\Resources\SalesAnalyticsResource\Widgets\TotalSalesBreakdownWidget::class,
                        $widgetFilters,
                        key("sales-breakdown-{$filterHash}")
                    )
                </x-filament::grid>

                @livewire(
                    \App\Filament\Resources\SalesAnalyticsResource\Widgets\CategorySalesChart::class,
                    $widgetFilters,
                    key("sales-category-{$filterHash}")
                )

                <x-filament::grid :default="1" :lg="2" class="gap-6">
                    @livewire(
                        \App\Filament\Resources\SalesAnalyticsResource\Widgets\PaymentMethodComparisonWidget::class,
                        $widgetFilters,
                        key("sales-payment-{$filterHash}")
                    )

                    @livewire(
                        \App\Filament\Resources\SalesAnalyticsResource\Widgets\SuccessVsCancelWidget::class,
                        $widgetFilters,
                        key("sales-status-{$filterHash}")
                    )
                </x-filament::grid>
            </div>
        @endif

        @if ($analyticsTab === 'orders')
            {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}

            {{ $this->table }}

            {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
        @endif
    </div>
</x-filament-panels::page>
