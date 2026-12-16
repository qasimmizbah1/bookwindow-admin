<?php

namespace App\Filament\Pages\Widgets;

use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;

class PageTypeBreakdownChart extends ChartWidget
{
    protected static ?string $heading = 'Views by Page Type';

    protected static ?string $maxHeight = '240px';

    protected int | string | array $columnSpan = 1;

    /** @var array<int, array{key: string, label: string, views: int, share: float}> */
    public array $rows = [];

    public string $periodLabel = 'All Time';

    public function getDescription(): string | Htmlable | null
    {
        if (empty($this->rows)) {
            return $this->periodLabel . ' • No page views recorded yet';
        }

        $top = $this->rows[0];

        return $this->periodLabel . ' • Top: ' . $top['label'] . ' (' . number_format($top['share'], 1) . '%)';
    }

    protected function getData(): array
    {
        $palette = [
            '#10b981',
            '#3b82f6',
            '#f59e0b',
            '#8b5cf6',
            '#ec4899',
            '#06b6d4',
            '#f97316',
            '#64748b',
        ];

        return [
            'labels' => array_map(fn (array $r): string => $r['label'], $this->rows),
            'datasets' => [
                [
                    'label' => 'Views',
                    'data' => array_map(fn (array $r): int => (int) $r['views'], $this->rows),
                    'backgroundColor' => array_slice($palette, 0, count($this->rows)),
                    'borderWidth' => 0,
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getOptions(): array
    {
        return [
            'responsive' => true,
            'maintainAspectRatio' => false,
            'scales' => [
                'x' => ['display' => false],
                'y' => ['display' => false],
            ],
            'plugins' => [
                'legend' => [
                    'position' => 'bottom',
                ],
            ],
        ];
    }
}
