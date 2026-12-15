<?php

namespace App\Filament\Resources\SalesAnalyticsResource\Widgets;

use App\Filament\Resources\SalesAnalyticsResource\Widgets\Concerns\ResolvesAnalyticsFilters;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SalesPeriodKpiOverview extends BaseWidget
{
    use ResolvesAnalyticsFilters;

    protected int | string | array $columnSpan = 'full';

    protected function getStats(): array
    {
        $this->columns = 4;

        $ctx = $this->resolveAnalyticsContext();
        $service = $ctx['service'];
        $primary = $ctx['primary'];
        $compare = $ctx['compare'];
        $filters = $ctx['filters'];

        $current = $service->getSalesBreakdown($primary['start'], $primary['end'], $filters);
        $retention = $service->getCustomerRetentionBreakdown($primary['start'], $primary['end'], $filters);
        $series = $service->getSalesOverTime($primary['start'], $primary['end'], $filters);

        $previous = $compare
            ? $service->getSalesBreakdown($compare['start'], $compare['end'], $filters)
            : null;
        $previousRetention = $compare
            ? $service->getCustomerRetentionBreakdown($compare['start'], $compare['end'], $filters)
            : null;

        $grossDelta = $previous ? $service->calculatePercentageDelta($current['gross_sales'], $previous['gross_sales']) : null;
        $grossMeta = $this->formatDeltaWithBaseline(
            $grossDelta,
            $previous ? '₹' . number_format($previous['gross_sales'], 2) : null,
            $primary['label']
        );

        $returningDelta = $previousRetention
            ? round($retention['returning_customer_rate'] - $previousRetention['returning_customer_rate'], 1)
            : null;
        $returningMeta = $this->formatDeltaWithBaseline(
            $returningDelta,
            $previousRetention ? number_format($previousRetention['returning_customer_rate'], 1) . '%' : null,
            'Repeat: ' . $retention['repeat_orders'] . ' | New: ' . $retention['new_orders'],
            ' pts'
        );

        $ordersDelta = $previous ? $service->calculatePercentageDelta($current['valid_orders'], $previous['valid_orders']) : null;
        $ordersMeta = $this->formatDeltaWithBaseline(
            $ordersDelta,
            $previous ? number_format($previous['valid_orders']) . ' orders' : null,
            'AOV: ₹' . number_format($current['average_order_value'], 2)
        );

        $netDelta = $previous ? $service->calculatePercentageDelta($current['net_sales'], $previous['net_sales']) : null;
        $netMeta = $this->formatDeltaWithBaseline(
            $netDelta,
            $previous ? '₹' . number_format($previous['net_sales'], 2) : null,
            'Total Sales: ₹' . number_format($current['total_sales'], 2)
        );

        return [
            Stat::make('Gross Sales', '₹' . number_format($current['gross_sales'], 2))
                ->description($grossMeta['text'])
                ->descriptionIcon($grossMeta['icon'])
                ->color($grossMeta['color'] === 'gray' ? 'primary' : $grossMeta['color'])
                ->chart(array_slice($series['revenue'], -14)),

            Stat::make('Returning Customer Rate', number_format($retention['returning_customer_rate'], 1) . '%')
                ->description($returningMeta['text'])
                ->descriptionIcon($returningMeta['icon'])
                ->color($returningMeta['color'] === 'gray' ? 'info' : $returningMeta['color']),

            Stat::make('Valid Orders', number_format($current['valid_orders']))
                ->description($ordersMeta['text'])
                ->descriptionIcon($ordersMeta['icon'])
                ->color($ordersMeta['color'] === 'gray' ? 'warning' : $ordersMeta['color'])
                ->chart(array_slice($series['orders'], -14)),

            Stat::make('Net Sales', '₹' . number_format($current['net_sales'], 2))
                ->description($netMeta['text'])
                ->descriptionIcon($netMeta['icon'])
                ->color($netMeta['color'] === 'gray' ? 'success' : $netMeta['color']),
        ];
    }

    /**
     * Format comparison text showing both baseline value and percentage change.
     *
     * @return array{text: string, icon: ?string, color: string}
     */
    protected function formatDeltaWithBaseline(?float $delta, ?string $baselineValue, string $fallbackLabel, string $suffix = '%'): array
    {
        if ($baselineValue === null) {
            return $this->formatDeltaMeta(null, $fallbackLabel);
        }

        if ($delta === null) {
            return [
                'text' => 'vs ' . $baselineValue . ' (New)',
                'icon' => 'heroicon-m-arrow-trending-up',
                'color' => 'success',
            ];
        }

        $sign = $delta > 0 ? '+' : '';
        $icon = $delta > 0 ? 'heroicon-m-arrow-trending-up' : ($delta < 0 ? 'heroicon-m-arrow-trending-down' : 'heroicon-m-minus');
        $color = $delta > 0 ? 'success' : ($delta < 0 ? 'danger' : 'gray');

        return [
            'text' => 'vs ' . $baselineValue . ' (' . $sign . number_format($delta, 1) . $suffix . ')',
            'icon' => $icon,
            'color' => $color,
        ];
    }
}
