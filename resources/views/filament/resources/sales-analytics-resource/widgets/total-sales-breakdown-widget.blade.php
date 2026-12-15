<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Total Sales Breakdown
        </x-slot>

        <x-slot name="headerEnd">
            <span class="text-xs text-gray-500 dark:text-gray-400">
                {{ $periodLabel }}
            </span>
        </x-slot>

        @if ($compareLabel)
            <div class="mb-2 flex items-center justify-between border-b border-gray-200 pb-2 text-[11px] font-medium uppercase tracking-wide text-gray-400 dark:border-white/10">
                <span>Metric</span>
                <div class="flex items-center gap-3">
                    <span class="text-right">Selected</span>
                    <span class="min-w-[82px] text-right">Compare</span>
                    <span class="min-w-[52px] text-right">Diff %</span>
                </div>
            </div>
        @endif

        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @foreach ($rows as $row)
                <div @class([
                    'flex items-center justify-between gap-2 py-2.5 text-sm',
                    'font-semibold text-gray-950 dark:text-white' => $row['highlight'],
                    'text-gray-600 dark:text-gray-300' => !$row['highlight'],
                ])>
                    <span>{{ $row['label'] }}</span>

                    <div class="flex shrink-0 items-center gap-3">
                        <span @class([
                            'whitespace-nowrap tabular-nums',
                            'text-rose-600 dark:text-rose-400' => $row['negative'] && $row['amount'] != 0,
                        ])>
                            {{ $row['negative'] && $row['amount'] != 0 ? '-' : '' }}₹{{ number_format(abs($row['amount']), 2) }}
                        </span>

                        @if ($compareLabel && $row['compare_amount'] !== null)
                            <span class="min-w-[82px] whitespace-nowrap text-right text-xs text-gray-500 tabular-nums dark:text-gray-400">
                                {{ $row['negative'] && $row['compare_amount'] != 0 ? '-' : '' }}₹{{ number_format(abs($row['compare_amount']), 2) }}
                            </span>

                            <span @class([
                                'min-w-[52px] whitespace-nowrap text-right text-xs font-medium tabular-nums',
                                'text-emerald-600 dark:text-emerald-400' => ($row['delta'] ?? 0) > 0,
                                'text-rose-600 dark:text-rose-400' => ($row['delta'] ?? 0) < 0,
                                'text-gray-500 dark:text-gray-400' => $row['delta'] === null || $row['delta'] == 0,
                            ])>
                                @if ($row['delta'] === null)
                                    New
                                @else
                                    {{ $row['delta'] > 0 ? '+' : '' }}{{ number_format($row['delta'], 1) }}%
                                @endif
                            </span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
