<?php

namespace App\Filament\Resources\SalesAnalyticsResource\Widgets;

use App\Filament\Resources\SalesAnalyticsResource\Widgets\Concerns\ResolvesAnalyticsFilters;
use Filament\Widgets\Widget;

class PaymentMethodComparisonWidget extends Widget
{
    use ResolvesAnalyticsFilters;

    protected static string $view = 'filament.resources.sales-analytics-resource.widgets.payment-method-comparison-widget';

    protected int | string | array $columnSpan = 1;

    public function getViewData(): array
    {
        $ctx = $this->resolveAnalyticsContext();
        $service = $ctx['service'];

        $current = $service->getPaymentMethodBreakdown($ctx['primary']['start'], $ctx['primary']['end'], $ctx['filters']);
        $previous = $ctx['compare']
            ? $service->getPaymentMethodBreakdown($ctx['compare']['start'], $ctx['compare']['end'], $ctx['filters'])
            : null;

        $methods = [
            [
                'key' => 'cod',
                'label' => 'COD',
                'color' => 'bg-amber-500',
                'badge_bg' => 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400',
                'data' => $current['cod'],
                'compare' => $previous['cod'] ?? null,
                'rev_delta' => $previous ? $service->calculatePercentageDelta($current['cod']['revenue'], $previous['cod']['revenue']) : null,
                'cancel_delta' => $previous ? $service->calculatePercentageDelta($current['cod']['cancelled_orders'], $previous['cod']['cancelled_orders']) : null,
            ],
            [
                'key' => 'razorpay',
                'label' => 'Razor Pay',
                'color' => 'bg-blue-500',
                'badge_bg' => 'bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-400',
                'data' => $current['razorpay'],
                'compare' => $previous['razorpay'] ?? null,
                'rev_delta' => $previous ? $service->calculatePercentageDelta($current['razorpay']['revenue'], $previous['razorpay']['revenue']) : null,
                'cancel_delta' => $previous ? $service->calculatePercentageDelta($current['razorpay']['cancelled_orders'], $previous['razorpay']['cancelled_orders']) : null,
            ],
        ];

        if ($current['other']['orders_count'] > 0 || $current['other']['cancelled_orders'] > 0) {
            $methods[] = [
                'key' => 'other',
                'label' => 'Other / Legacy',
                'color' => 'bg-gray-500',
                'badge_bg' => 'bg-gray-100 text-gray-700 dark:bg-white/10 dark:text-gray-300',
                'data' => $current['other'],
                'compare' => $previous['other'] ?? null,
                'rev_delta' => $previous ? $service->calculatePercentageDelta($current['other']['revenue'], $previous['other']['revenue']) : null,
                'cancel_delta' => $previous ? $service->calculatePercentageDelta($current['other']['cancelled_orders'], $previous['other']['cancelled_orders']) : null,
            ];
        }

        return [
            'periodLabel' => $ctx['primary']['label'],
            'compareLabel' => $ctx['compare']['label'] ?? null,
            'current' => $current,
            'methods' => $methods,
        ];
    }
}
