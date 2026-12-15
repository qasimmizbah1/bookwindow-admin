<?php

namespace App\Filament\Resources\SalesAnalyticsResource\Widgets;

use App\Filament\Resources\SalesAnalyticsResource\Widgets\Concerns\ResolvesAnalyticsFilters;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;

class TotalSalesOverTimeChart extends ChartWidget
{
    use ResolvesAnalyticsFilters;

    protected static ?string $heading = 'Total Sales Over Time';

    protected static ?string $maxHeight = '300px';

    protected int | string | array $columnSpan = [
        'default' => 'full',
        'lg' => 2,
    ];

    public function getDescription(): string | Htmlable | null
    {
        $ctx = $this->resolveAnalyticsContext();
        $breakdown = $ctx['service']->getSalesBreakdown($ctx['primary']['start'], $ctx['primary']['end'], $ctx['filters']);

        $desc = $ctx['primary']['label'] . ' • ₹' . number_format($breakdown['total_sales'], 2);

        if ($ctx['compare']) {
            $prev = $ctx['service']->getSalesBreakdown($ctx['compare']['start'], $ctx['compare']['end'], $ctx['filters']);
            $delta = $ctx['service']->calculatePercentageDelta($breakdown['total_sales'], $prev['total_sales']);
            $desc .= ' vs ' . $ctx['compare']['label'];
            if ($delta !== null) {
                $desc .= ' (' . ($delta >= 0 ? '+' : '') . number_format($delta, 1) . '%)';
            }
        }

        return $desc;
    }

    protected function getData(): array
    {
        $ctx = $this->resolveAnalyticsContext();
        $service = $ctx['service'];
        $primarySeries = $service->getSalesOverTime($ctx['primary']['start'], $ctx['primary']['end'], $ctx['filters']);

        $datasets = [
            [
                'label' => $ctx['primary']['label'],
                'data' => $primarySeries['revenue'],
                'borderColor' => '#10b981',
                'backgroundColor' => 'rgba(16, 185, 129, 0.12)',
                'fill' => true,
                'tension' => 0.3,
                'borderWidth' => 2,
            ],
        ];

        $labels = $primarySeries['labels'];

        if ($ctx['compare']) {
            $compareSeries = $service->getSalesOverTime($ctx['compare']['start'], $ctx['compare']['end'], $ctx['filters']);
            $compareRevenue = $compareSeries['revenue'];

            // Align length to primary labels so both lines plot cleanly on the same X-axis.
            $targetCount = count($labels);
            if (count($compareRevenue) < $targetCount) {
                $compareRevenue = array_pad($compareRevenue, $targetCount, 0.0);
            } elseif (count($compareRevenue) > $targetCount && $targetCount > 0) {
                $compareRevenue = array_slice($compareRevenue, 0, $targetCount);
            }

            $datasets[] = [
                'label' => $ctx['compare']['label'] . ' (Compare)',
                'data' => $compareRevenue,
                'borderColor' => '#60a5fa',
                'backgroundColor' => 'transparent',
                'borderDash' => [6, 4],
                'fill' => false,
                'tension' => 0.3,
                'borderWidth' => 2,
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return [
            'responsive' => true,
            'maintainAspectRatio' => false,
            'interaction' => [
                'intersect' => false,
                'mode' => 'index',
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                ],
            ],
        ];
    }
}
