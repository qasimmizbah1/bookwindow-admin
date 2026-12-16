@php
    $totals = $analytics['totals'] ?? [];
    $topPageType = $totals['top_page_type'] ?? null;
    $topSource = $totals['top_source'] ?? null;
    $pageTypes = $analytics['page_types'] ?? [];
    $sources = $analytics['sources'] ?? [];
    $chartHash = md5(json_encode([
        'periodLabel' => $periodLabel,
        'pageTypes' => $pageTypes,
        'sources' => $sources,
    ]));
@endphp

<x-filament-panels::page>
    <div wire:init="loadReports" class="space-y-6">
        <x-filament::section>
            <div class="flex flex-col gap-4">
                {{ $this->form }}

                <div class="flex flex-wrap items-center justify-between gap-4 border-t border-gray-200 pt-3 dark:border-white/10">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 font-medium text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
                            <x-filament::icon icon="heroicon-m-calendar" class="h-3.5 w-3.5" />
                            Period: {{ $periodLabel }}
                        </span>
                        <span class="text-gray-500 dark:text-gray-400">
                            Anonymous page counts stored in Bookwindow; locations use CDN headers or cached GeoIP.
                        </span>
                    </div>
                    <div class="flex items-center gap-2">
                        <x-filament::button wire:click="refreshReports" wire:loading.attr="disabled" icon="heroicon-o-arrow-path" size="sm">
                            Refresh
                        </x-filament::button>
                    </div>
                </div>
            </div>
        </x-filament::section>

        <div wire:loading.flex class="items-center gap-2 text-sm text-gray-500">
            <x-filament::loading-indicator class="h-5 w-5" />
            Loading Page Analytics...
        </div>

        @if ($error)
            <x-filament::section>
                <div class="text-sm text-danger-700">{{ $error }}</div>
            </x-filament::section>
        @elseif (! empty($analytics['configured']))
            {{-- Row 1: 4 KPI Cards --}}
            <x-filament::grid :default="1" :sm="2" :xl="4" class="gap-4">
                <x-filament::section>
                    <p class="text-sm text-gray-500">Total Page Views</p>
                    <p class="mt-2 text-2xl font-semibold">{{ number_format((int) ($totals['page_views'] ?? 0)) }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ $periodLabel }}</p>
                </x-filament::section>

                <x-filament::section>
                    <p class="text-sm text-gray-500">Most Opened Page Type</p>
                    <p class="mt-2 text-2xl font-semibold">{{ $topPageType['label'] ?? '—' }}</p>
                    <p class="mt-1 text-xs text-emerald-600 dark:text-emerald-400">
                        @if ($topPageType)
                            {{ number_format((int) $topPageType['views']) }} views ({{ number_format((float) $topPageType['share'], 1) }}%)
                        @else
                            No data yet
                        @endif
                    </p>
                </x-filament::section>

                <x-filament::section>
                    <p class="text-sm text-gray-500">Top Traffic Origin</p>
                    <p class="mt-2 text-2xl font-semibold">{{ $topSource['sessionSource'] ?? '—' }}</p>
                    <p class="mt-1 text-xs text-blue-600 dark:text-blue-400">
                        @if ($topSource)
                            {{ number_format((int) $topSource['views']) }} views ({{ number_format((float) $topSource['share'], 1) }}%)
                        @else
                            No data yet
                        @endif
                    </p>
                </x-filament::section>

                <x-filament::section>
                    <p class="text-sm text-gray-500">Regions Identified</p>
                    <p class="mt-2 text-2xl font-semibold">
                        {{ collect($analytics['region_options'] ?? [])->filter(fn ($row) => ! in_array($row['region'] ?? 'Unknown', ['Unknown', ''], true))->count() }}
                    </p>
                    <p class="mt-1 text-xs text-gray-500">
                        Updated: {{ ! empty($analytics['updated_at']) ? \Carbon\Carbon::parse($analytics['updated_at'])->timezone(config('app.timezone'))->format('d M, h:i A') : '—' }}
                    </p>
                </x-filament::section>
            </x-filament::grid>

            {{-- Row 2: Page Type Chart + Home vs Category vs Product Breakdown (2 Columns) --}}
            <x-filament::grid :default="1" :lg="2" class="gap-6">
                @livewire(
                    \App\Filament\Pages\Widgets\PageTypeBreakdownChart::class,
                    ['rows' => $pageTypes, 'periodLabel' => $periodLabel],
                    key("page-type-chart-{$chartHash}")
                )

                <x-filament::grid.column :default="1" :lg="1">
                    <x-filament::section class="h-full">
                        <x-slot name="heading">Home vs Category vs Product</x-slot>
                        <x-slot name="headerEnd">
                            <x-filament::button wire:click="exportSectionCsv('page_types')" wire:loading.attr="disabled" color="success" icon="heroicon-o-arrow-down-tray" size="xs">
                                Export CSV
                            </x-filament::button>
                        </x-slot>
                        <div class="space-y-3">
                            @forelse ($pageTypes as $pt)
                                <div class="rounded-lg border border-gray-200 px-3 py-2 dark:border-white/10">
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="font-medium">{{ $pt['label'] }}</span>
                                        <span class="font-semibold tabular-nums" style="color: #10b981;">
                                            {{ number_format((int) $pt['views']) }} ({{ number_format((float) $pt['share'], 1) }}%)
                                        </span>
                                    </div>
                                    <div class="mt-2 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-white/10" style="height: 6px;">
                                        <div class="rounded-full" style="width: {{ min(100, (float) $pt['share']) }}%; height: 6px; background-color: #10b981;"></div>
                                    </div>
                                </div>
                            @empty
                                <p class="text-sm text-gray-500">No page-type data for this selection.</p>
                            @endforelse
                        </div>
                    </x-filament::section>
                </x-filament::grid.column>
            </x-filament::grid>

            {{-- Row 3: Traffic by Origin (Full Width) --}}
            @livewire(
                \App\Filament\Pages\Widgets\TrafficSourcesChart::class,
                ['rows' => $sources, 'periodLabel' => $periodLabel],
                key("traffic-source-chart-{$chartHash}")
            )

            {{-- Row 4: Top 20 Pages (Full Width) --}}
            <x-filament::section>
                <x-slot name="heading">Top 20 Pages</x-slot>
                <x-slot name="headerEnd">
                    <x-filament::button wire:click="exportSectionCsv('pages')" wire:loading.attr="disabled" color="success" icon="heroicon-o-arrow-down-tray" size="xs">
                        Export CSV
                    </x-filament::button>
                </x-slot>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Page</th>
                                <th class="px-3 py-3">Type</th>
                                <th class="px-3 py-3 text-right">Views</th>
                                <th class="px-3 py-3 text-right">Share</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($analytics['pages'] ?? [] as $page)
                                <tr class="border-b last:border-0">
                                    <td class="px-3 py-3">
                                        <div class="font-medium" title="{{ $page['pageTitle'] ?? '' }}">
                                            {{ $page['pageTitle'] ?: $page['pagePath'] }}
                                        </div>
                                        <a
                                            href="{{ $page['pageUrl'] ?? $page['pagePath'] }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="block break-all text-xs text-primary-600 hover:underline dark:text-primary-400"
                                        >
                                            {{ $page['pageUrl'] ?? $page['pagePath'] }}
                                        </a>
                                    </td>
                                    <td class="px-3 py-3 text-xs">
                                        <span class="whitespace-nowrap rounded-full bg-gray-100 px-2.5 py-0.5 font-medium ring-1 ring-inset ring-gray-500/20 dark:bg-white/10 dark:ring-white/20">
                                            {{ $page['pageType'] ?? 'Other' }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-3 text-right whitespace-nowrap tabular-nums">{{ number_format((int) ($page['views'] ?? 0)) }}</td>
                                    <td class="px-3 py-3 text-right whitespace-nowrap tabular-nums">{{ number_format((float) ($page['share'] ?? 0), 1) }}%</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-3 py-8 text-center text-gray-500">No page-view data for this selection.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            {{-- Row 5: Traffic Sources & Estimated Location (2 Columns) --}}
            <x-filament::grid :default="1" :lg="2" class="gap-6">
                <x-filament::grid.column :default="1" :lg="1">
                    <x-filament::section class="h-full">
                        <x-slot name="heading">Traffic Sources (Top 20)</x-slot>
                        <x-slot name="headerEnd">
                            <x-filament::button wire:click="exportSectionCsv('sources')" wire:loading.attr="disabled" color="success" icon="heroicon-o-arrow-down-tray" size="xs">
                                Export CSV
                            </x-filament::button>
                        </x-slot>
                        <div class="overflow-x-auto overflow-y-auto" style="max-height: 340px;">
                            <table class="w-full text-left text-sm">
                                <thead class="sticky top-0 bg-white dark:bg-gray-900">
                                    <tr class="border-b text-xs uppercase text-gray-500">
                                        <th class="px-3 py-2">Source</th>
                                        <th class="px-3 py-2 text-right">Views</th>
                                        <th class="px-3 py-2 text-right">Share</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($sources as $row)
                                        <tr class="border-b last:border-0">
                                            <td class="px-3 py-2 font-medium">{{ $row['sessionSource'] }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format((int) $row['views']) }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format((float) ($row['share'] ?? 0), 1) }}%</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3" class="px-3 py-6 text-center text-gray-500">No source data for this selection.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </x-filament::section>
                </x-filament::grid.column>

                <x-filament::grid.column :default="1" :lg="1">
                    <x-filament::section class="h-full">
                        <x-slot name="heading">Estimated Location (Top 20)</x-slot>
                        <x-slot name="headerEnd">
                            <x-filament::button wire:click="exportSectionCsv('regions')" wire:loading.attr="disabled" color="success" icon="heroicon-o-arrow-down-tray" size="xs">
                                Export CSV
                            </x-filament::button>
                        </x-slot>
                        <div class="overflow-x-auto overflow-y-auto" style="max-height: 340px;">
                            <table class="w-full text-left text-sm">
                                <thead class="sticky top-0 bg-white dark:bg-gray-900">
                                    <tr class="border-b text-xs uppercase text-gray-500">
                                        <th class="px-3 py-2">Country / State / City</th>
                                        <th class="px-3 py-2 text-right">Views</th>
                                        <th class="px-3 py-2 text-right">Share</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($analytics['regions'] ?? [] as $row)
                                        <tr class="border-b last:border-0">
                                            <td class="px-3 py-2 font-medium">{{ ($row['region'] ?? '') ?: 'Unknown' }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format((int) ($row['views'] ?? 0)) }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format((float) ($row['share'] ?? 0), 1) }}%</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3" class="px-3 py-6 text-center text-gray-500">No location data for this selection.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </x-filament::section>
                </x-filament::grid.column>
            </x-filament::grid>
        @endif
    </div>
</x-filament-panels::page>
