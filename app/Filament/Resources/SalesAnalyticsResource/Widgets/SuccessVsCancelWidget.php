<?php

namespace App\Filament\Resources\SalesAnalyticsResource\Widgets;

use App\Filament\Resources\SalesAnalyticsResource\Widgets\Concerns\ResolvesAnalyticsFilters;
use Filament\Widgets\Widget;

class SuccessVsCancelWidget extends Widget
{
    use ResolvesAnalyticsFilters;

    protected static string $view = 'filament.resources.sales-analytics-resource.widgets.success-vs-cancel-widget';

    protected int | string | array $columnSpan = 1;

    public function getViewData(): array
    {
        $ctx = $this->resolveAnalyticsContext();
        $service = $ctx['service'];

        $current = $service->getSuccessVsCancelBreakdown($ctx['primary']['start'], $ctx['primary']['end'], $ctx['filters']);
        $previous = $ctx['compare']
            ? $service->getSuccessVsCancelBreakdown($ctx['compare']['start'], $ctx['compare']['end'], $ctx['filters'])
            : null;

        $totalOrders = max($current['total_orders'], 1);
        $successPct = round(($current['success_orders'] / $totalOrders) * 100, 1);
        $cancelPct = round(($current['cancelled_orders'] / $totalOrders) * 100, 1);
        $unpaidPct = max(0.0, round(100 - $successPct - $cancelPct, 1));

        return [
            'periodLabel' => $ctx['primary']['label'],
            'compareLabel' => $ctx['compare']['label'] ?? null,
            'current' => $current,
            'previous' => $previous,
            'successPct' => $current['total_orders'] > 0 ? $successPct : 0.0,
            'cancelPct' => $current['total_orders'] > 0 ? $cancelPct : 0.0,
            'unpaidPct' => $current['total_orders'] > 0 ? $unpaidPct : 0.0,
            'successDelta' => $previous ? $service->calculatePercentageDelta($current['success_orders'], $previous['success_orders']) : null,
            'cancelDelta' => $previous ? $service->calculatePercentageDelta($current['cancelled_orders'], $previous['cancelled_orders']) : null,
        ];
    }
}
