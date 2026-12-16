<x-filament-panels::page>
    <div wire:init="loadReports" class="space-y-6">
        <x-filament::section>
            <div class="flex flex-col gap-4">
                {{ $this->form }}

                <div class="flex items-center justify-between gap-4">
                    <p class="text-sm text-gray-500">
                        Anonymous page counts are stored in Bookwindow. Location uses hosting-provided country/state headers; state may be unavailable on some hosts.
                    </p>
                    <x-filament::button wire:click="refreshReports" wire:loading.attr="disabled" icon="heroicon-o-arrow-path" size="sm">
                        Refresh
                    </x-filament::button>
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
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <x-filament::section>
                    <p class="text-sm text-gray-500">Page Views</p>
                    <p class="mt-2 text-2xl font-semibold">{{ number_format((int) ($analytics['totals']['page_views'] ?? 0)) }}</p>
                </x-filament::section>
                <x-filament::section>
                    <p class="text-sm text-gray-500">Regions Identified</p>
                    <p class="mt-2 text-2xl font-semibold">{{ collect($analytics['region_options'] ?? [])->filter(fn ($row) => ($row['region'] ?? 'Unknown') !== 'Unknown')->count() }}</p>
                </x-filament::section>
                <x-filament::section>
                    <p class="text-sm text-gray-500">Report Updated</p>
                    <p class="mt-2 text-base font-medium">
                        {{ ! empty($analytics['updated_at']) ? \Carbon\Carbon::parse($analytics['updated_at'])->timezone(config('app.timezone'))->format('d M Y, h:i A') : '—' }}
                    </p>
                </x-filament::section>
            </div>

            <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
                <x-filament::section>
                    <x-slot name="heading">Top 20 Pages</x-slot>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b text-xs uppercase text-gray-500">
                                    <th class="px-3 py-3">Page</th>
                                    <th class="px-3 py-3 text-right">Views</th>
                                    <th class="px-3 py-3 text-right">Share</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($analytics['pages'] ?? [] as $page)
                                    <tr class="border-b last:border-0">
                                        <td class="max-w-xl px-3 py-3">
                                            <div class="truncate font-medium" title="{{ $page['pageTitle'] ?? '' }}">{{ $page['pageTitle'] ?: $page['pagePath'] }}</div>
                                            <div class="truncate text-xs text-gray-500">{{ $page['pagePath'] }}</div>
                                        </td>
                                        <td class="px-3 py-3 text-right tabular-nums">{{ number_format((int) ($page['views'] ?? 0)) }}</td>
                                        <td class="px-3 py-3 text-right tabular-nums">{{ number_format((float) ($page['share'] ?? 0), 1) }}%</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="px-3 py-8 text-center text-gray-500">No page-view data for this selection.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>

                <x-filament::section>
                    <x-slot name="heading">Traffic Sources</x-slot>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b text-xs uppercase text-gray-500">
                                    <th class="px-3 py-3">Source</th>
                                    <th class="px-3 py-3 text-right">Page Views</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($analytics['sources'] ?? [] as $row)
                                    <tr class="border-b last:border-0">
                                        <td class="px-3 py-3 font-medium">{{ $row['sessionSource'] }}</td>
                                        <td class="px-3 py-3 text-right tabular-nums">{{ number_format((int) $row['views']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="px-3 py-8 text-center text-gray-500">No source data for this selection.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>

                <x-filament::section>
                    <x-slot name="heading">Estimated Location</x-slot>
                    <p class="mb-3 text-xs text-gray-500">Location is approximate. State/region is shown when available; otherwise the country is used.</p>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b text-xs uppercase text-gray-500">
                                    <th class="px-3 py-3">Country / State</th>
                                    <th class="px-3 py-3 text-right">Page Views</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($analytics['regions'] ?? [] as $row)
                                    <tr class="border-b last:border-0">
                                        <td class="px-3 py-3 font-medium">{{ ($row['region'] ?? '') ?: 'Unknown' }}</td>
                                        <td class="px-3 py-3 text-right tabular-nums">{{ number_format((int) ($row['views'] ?? 0)) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="px-3 py-8 text-center text-gray-500">No location data for this selection.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            </div>
        @endif
    </div>
</x-filament-panels::page>
