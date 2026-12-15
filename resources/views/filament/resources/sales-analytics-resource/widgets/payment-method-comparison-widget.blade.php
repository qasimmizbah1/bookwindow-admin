<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            COD vs Razor Pay (Valid &amp; Cancelled)
        </x-slot>

        <x-slot name="headerEnd">
            <span class="text-xs text-gray-500 dark:text-gray-400">
                {{ $periodLabel }}
            </span>
        </x-slot>

        {{-- Revenue Split Bar --}}
        <div class="mb-4">
            <div class="mb-1.5 flex items-center justify-between text-xs text-gray-500 dark:text-gray-400">
                <span>Valid Revenue Share</span>
                <span class="font-medium text-gray-900 dark:text-white">
                    ₹{{ number_format($current['total_revenue'], 2) }} ({{ number_format($current['total_orders']) }} orders)
                </span>
            </div>

            <div class="flex h-3 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                @foreach ($methods as $method)
                    @if ($method['data']['share_percent'] > 0)
                        <div
                            class="{{ $method['color'] }} h-full transition-all"
                            style="width: {{ $method['data']['share_percent'] }}%"
                            title="{{ $method['label'] }}: {{ $method['data']['share_percent'] }}%"
                        ></div>
                    @endif
                @endforeach
            </div>
        </div>

        <div class="space-y-3">
            @foreach ($methods as $method)
                @php
                    $d = $method['data'];
                    $revDelta = $method['rev_delta'];
                @endphp
                <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-full {{ $method['color'] }}"></span>
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $method['label'] }}</span>
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $method['badge_bg'] }}">
                                {{ number_format($d['share_percent'], 1) }}% share
                            </span>
                        </div>

                        <div class="text-right">
                            <span class="text-sm font-semibold text-gray-950 tabular-nums dark:text-white">
                                ₹{{ number_format($d['revenue'], 2) }}
                            </span>
                            @if ($compareLabel && $revDelta !== null)
                                <span @class([
                                    'ml-1.5 text-xs font-medium tabular-nums',
                                    'text-emerald-600 dark:text-emerald-400' => $revDelta > 0,
                                    'text-rose-600 dark:text-rose-400' => $revDelta < 0,
                                    'text-gray-500 dark:text-gray-400' => $revDelta == 0,
                                ])>
                                    {{ $revDelta > 0 ? '+' : '' }}{{ number_format($revDelta, 1) }}%
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="mt-2 grid grid-cols-2 gap-2 text-xs text-gray-600 dark:text-gray-300">
                        <div>
                            Valid Orders: <span class="font-semibold text-gray-950 dark:text-white">{{ number_format($d['orders_count']) }}</span>
                            @if ($compareLabel && $method['compare'])
                                <span class="text-gray-400">(vs {{ number_format($method['compare']['orders_count']) }})</span>
                            @endif
                        </div>

                        <div class="text-right">
                            Cancelled:
                            <span class="font-semibold text-rose-600 dark:text-rose-400">
                                {{ number_format($d['cancelled_orders']) }} (₹{{ number_format($d['cancelled_revenue'], 2) }})
                            </span>
                        </div>
                    </div>

                    @if ($method['key'] === 'razorpay' && $d['unpaid_orders'] > 0)
                        <div class="mt-1.5 border-t border-gray-100 pt-1.5 text-xs text-amber-600 dark:border-white/5 dark:text-amber-400">
                            Unpaid / Abandoned Razorpay Attempts: {{ number_format($d['unpaid_orders']) }} (₹{{ number_format($d['unpaid_revenue'], 2) }})
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
