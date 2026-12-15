<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Success Orders vs Cancel Orders
        </x-slot>

        <x-slot name="headerEnd">
            <span class="text-xs text-gray-500 dark:text-gray-400">
                {{ $periodLabel }}
            </span>
        </x-slot>

        {{-- Order Status Split Bar --}}
        <div class="mb-4">
            <div class="mb-1.5 flex items-center justify-between text-xs text-gray-500 dark:text-gray-400">
                <span>All Order Attempts: {{ number_format($current['total_orders']) }}</span>
                <span class="font-medium text-rose-600 dark:text-rose-400">
                    Cancel Rate: {{ number_format($current['cancellation_rate_percent'], 1) }}%
                    @if ($compareLabel && $previous)
                        <span class="text-gray-400">(vs {{ number_format($previous['cancellation_rate_percent'], 1) }}%)</span>
                    @endif
                </span>
            </div>

            <div class="flex h-3 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                @if ($successPct > 0)
                    <div class="h-full bg-emerald-500" style="width: {{ $successPct }}%" title="Success: {{ $successPct }}%"></div>
                @endif
                @if ($cancelPct > 0)
                    <div class="h-full bg-rose-500" style="width: {{ $cancelPct }}%" title="Cancelled: {{ $cancelPct }}%"></div>
                @endif
                @if ($unpaidPct > 0)
                    <div class="h-full bg-amber-400" style="width: {{ $unpaidPct }}%" title="Unpaid Razorpay: {{ $unpaidPct }}%"></div>
                @endif
            </div>
        </div>

        <div class="divide-y divide-gray-200 dark:divide-white/10">
            <div class="flex items-center justify-between py-2.5 text-sm">
                <div class="flex items-center gap-2">
                    <span class="h-2.5 w-2.5 rounded-full bg-emerald-500"></span>
                    <span class="font-medium text-gray-900 dark:text-white">Success / Active Orders</span>
                </div>
                <div class="text-right">
                    <span class="font-semibold text-gray-950 tabular-nums dark:text-white">
                        {{ number_format($current['success_orders']) }}
                    </span>
                    <span class="ml-1 text-xs text-gray-500 tabular-nums dark:text-gray-400">
                        (₹{{ number_format($current['success_revenue'], 2) }})
                    </span>
                    @if ($compareLabel && $successDelta !== null)
                        <span @class([
                            'ml-1.5 text-xs font-medium tabular-nums',
                            'text-emerald-600 dark:text-emerald-400' => $successDelta > 0,
                            'text-rose-600 dark:text-rose-400' => $successDelta < 0,
                            'text-gray-500' => $successDelta == 0,
                        ])>
                            {{ $successDelta > 0 ? '+' : '' }}{{ number_format($successDelta, 1) }}%
                        </span>
                    @endif
                </div>
            </div>

            <div class="flex items-center justify-between py-2.5 text-sm">
                <div class="flex items-center gap-2">
                    <span class="h-2.5 w-2.5 rounded-full bg-rose-500"></span>
                    <span class="font-medium text-gray-900 dark:text-white">Cancelled / Declined / Refunded</span>
                </div>
                <div class="text-right">
                    <span class="font-semibold text-rose-600 tabular-nums dark:text-rose-400">
                        {{ number_format($current['cancelled_orders']) }}
                    </span>
                    <span class="ml-1 text-xs text-gray-500 tabular-nums dark:text-gray-400">
                        (₹{{ number_format($current['cancelled_revenue'], 2) }})
                    </span>
                    @if ($compareLabel && $cancelDelta !== null)
                        <span @class([
                            'ml-1.5 text-xs font-medium tabular-nums',
                            'text-rose-600 dark:text-rose-400' => $cancelDelta > 0,
                            'text-emerald-600 dark:text-emerald-400' => $cancelDelta < 0,
                            'text-gray-500' => $cancelDelta == 0,
                        ])>
                            {{ $cancelDelta > 0 ? '+' : '' }}{{ number_format($cancelDelta, 1) }}%
                        </span>
                    @endif
                </div>
            </div>

            <div class="flex items-center justify-between py-2.5 text-sm">
                <div class="flex items-center gap-2">
                    <span class="h-2.5 w-2.5 rounded-full bg-amber-400"></span>
                    <span class="font-medium text-gray-700 dark:text-gray-300">Unpaid Razorpay Attempts</span>
                </div>
                <div class="text-right">
                    <span class="font-semibold text-amber-600 tabular-nums dark:text-amber-400">
                        {{ number_format($current['unpaid_razorpay_orders']) }}
                    </span>
                    <span class="ml-1 text-xs text-gray-500 tabular-nums dark:text-gray-400">
                        (₹{{ number_format($current['unpaid_razorpay_revenue'], 2) }})
                    </span>
                </div>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
