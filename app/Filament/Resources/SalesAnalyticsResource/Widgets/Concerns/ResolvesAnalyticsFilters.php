<?php

namespace App\Filament\Resources\SalesAnalyticsResource\Widgets\Concerns;

use App\Services\SalesAnalyticsService;

trait ResolvesAnalyticsFilters
{
    public ?array $tableFilters = null;

    /**
     * Resolve primary range, compare range, and common filters from $tableFilters.
     *
     * @return array{
     *     service: SalesAnalyticsService,
     *     primary: array{start: ?\Carbon\Carbon, end: ?\Carbon\Carbon, label: string, preset: string, is_all_time: bool},
     *     compare: ?array{start: \Carbon\Carbon, end: \Carbon\Carbon, label: string, mode: string},
     *     filters: array{payment_method: ?string, has_coupon: mixed}
     * }
     */
    protected function resolveAnalyticsContext(): array
    {
        $service = app(SalesAnalyticsService::class);
        $tableFilters = $this->tableFilters ?? [];

        $preset = $tableFilters['time_period']['value'] ?? null;
        $fromDate = $tableFilters['date_range']['from_date'] ?? null;
        $toDate = $tableFilters['date_range']['to_date'] ?? null;

        $primary = $service->resolveDateRange($preset, $fromDate, $toDate);

        $compareMode = $tableFilters['compare']['compare_mode'] ?? 'none';
        $compareFrom = $tableFilters['compare']['compare_from'] ?? null;
        $compareTo = $tableFilters['compare']['compare_to'] ?? null;

        $compare = $service->resolveComparisonRange($primary, $compareMode, $compareFrom, $compareTo);

        $filters = [
            'payment_method' => $tableFilters['payment_method']['value'] ?? null,
            'has_coupon' => $tableFilters['has_coupon']['value'] ?? null,
        ];

        return [
            'service' => $service,
            'primary' => $primary,
            'compare' => $compare,
            'filters' => $filters,
        ];
    }

    /**
     * Format a comparison delta into text, icon, and color.
     *
     * @return array{text: string, icon: ?string, color: string}
     */
    protected function formatDeltaMeta(?float $delta, string $fallbackLabel): array
    {
        if ($delta === null) {
            return [
                'text' => $fallbackLabel,
                'icon' => null,
                'color' => 'gray',
            ];
        }

        if ($delta > 0) {
            return [
                'text' => '+' . number_format($delta, 1) . '% vs compare',
                'icon' => 'heroicon-m-arrow-trending-up',
                'color' => 'success',
            ];
        }

        if ($delta < 0) {
            return [
                'text' => number_format($delta, 1) . '% vs compare',
                'icon' => 'heroicon-m-arrow-trending-down',
                'color' => 'danger',
            ];
        }

        return [
            'text' => '0.0% vs compare',
            'icon' => 'heroicon-m-minus',
            'color' => 'gray',
        ];
    }
}
