<?php

namespace App\Filament\Resources\SalesAnalyticsResource\Widgets;

use App\Filament\Resources\SalesAnalyticsResource\Widgets\Concerns\ResolvesAnalyticsFilters;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

class CategorySalesChart extends ChartWidget
{
    use ResolvesAnalyticsFilters;

    protected static ?string $heading = 'Sales by Category';

    protected static ?string $maxHeight = '340px';

    protected int | string | array $columnSpan = 'full';

    public function getDescription(): string | Htmlable | null
    {
        $ctx = $this->resolveAnalyticsContext();
        $rows = $ctx['service']->getCategorySales($ctx['primary']['start'], $ctx['primary']['end'], $ctx['filters'], 10);

        if (empty($rows)) {
            return $ctx['primary']['label'] . ' • No category sales in this period';
        }

        $top = $rows[0];

        return $ctx['primary']['label'] . ' • Top Category: ' . $top['category_name'] . ' (₹' . number_format($top['revenue'], 2) . ')';
    }

    protected function getData(): array
    {
        $ctx = $this->resolveAnalyticsContext();
        $service = $ctx['service'];

        $primaryRows = $service->getCategorySales($ctx['primary']['start'], $ctx['primary']['end'], $ctx['filters'], 10);
        if (empty($primaryRows)) {
            return [
                'datasets' => [],
                'labels' => [],
            ];
        }

        $labels = array_map(fn (array $r) => Str::limit($r['category_name'], 28), $primaryRows);
        $primaryValues = array_map(fn (array $r) => $r['revenue'], $primaryRows);

        $datasets = [
            [
                'label' => $ctx['primary']['label'] . ' (₹)',
                'data' => $primaryValues,
                'backgroundColor' => '#10b981',
                'borderRadius' => 4,
            ],
        ];

        if ($ctx['compare']) {
            $compareRows = $service->getCategorySales($ctx['compare']['start'], $ctx['compare']['end'], $ctx['filters'], 50);
            $compareById = [];
            foreach ($compareRows as $cRow) {
                $compareById[$cRow['category_id']] = $cRow['revenue'];
            }

            $compareValues = array_map(
                fn (array $r) => $compareById[$r['category_id']] ?? 0.0,
                $primaryRows
            );

            $datasets[] = [
                'label' => $ctx['compare']['label'] . ' (Compare ₹)',
                'data' => $compareValues,
                'backgroundColor' => '#60a5fa',
                'borderRadius' => 4,
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'responsive' => true,
            'maintainAspectRatio' => false,
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                ],
            ],
        ];
    }
}
