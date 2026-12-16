<?php

namespace App\Filament\Pages\Widgets;

use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;

class TrafficSourcesChart extends ChartWidget
{
    protected static ?string $heading = 'Traffic by Origin';

    protected static ?string $maxHeight = '220px';

    protected int | string | array $columnSpan = 'full';

    /** @var array<int, array{sourceKey: string, sessionSource: string, views: int, share: float}> */
    public array $rows = [];

    public string $periodLabel = 'All Time';

    public function getDescription(): string | Htmlable | null
    {
        if (empty($this->rows)) {
            return $this->periodLabel . ' • No traffic source data yet';
        }

        $top = $this->rows[0];

        return $this->periodLabel . ' • Top Origin: ' . $top['sessionSource'] . ' (' . number_format($top['share'], 1) . '%)';
    }

    protected function getData(): array
    {
        return [
            'labels' => array_map(fn (array $r): string => $r['sessionSource'], $this->rows),
            'datasets' => [
                [
                    'label' => 'Page Views',
                    'data' => array_map(fn (array $r): int => (int) $r['views'], $this->rows),
                    'backgroundColor' => '#3b82f6',
                    'borderRadius' => 4,
                ],
            ],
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
                    'ticks' => [
                        'precision' => 0,
                    ],
                ],
            ],
        ];
    }
}
