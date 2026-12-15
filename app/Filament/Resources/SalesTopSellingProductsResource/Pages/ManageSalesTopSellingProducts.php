<?php

namespace App\Filament\Resources\SalesTopSellingProductsResource\Pages;

use App\Filament\Resources\SalesTopSellingProductsResource;
use App\Services\SalesAnalyticsService;
use Filament\Resources\Pages\ManageRecords;

class ManageSalesTopSellingProducts extends ManageRecords
{
    protected static string $resource = SalesTopSellingProductsResource::class;

    protected static string $view = 'filament.resources.sales-top-selling-products-resource.pages.manage-sales-top-selling-products';

    public function updatedTableFilters(mixed $value = null, ?string $key = null): void
    {
        if ($key === 'time_period.value') {
            if (empty($value) || in_array($value, ['all', 'custom'], true)) {
                if ($value !== 'custom') {
                    $this->tableFilters['date_range']['from_date'] = null;
                    $this->tableFilters['date_range']['to_date'] = null;
                }
            } else {
                $range = app(SalesAnalyticsService::class)->resolveDateRange((string) $value);
                $this->tableFilters['date_range']['from_date'] = $range['start']?->format('Y-m-d');
                $this->tableFilters['date_range']['to_date'] = $range['end']?->format('Y-m-d');
            }
        } elseif (in_array($key, ['date_range.from_date', 'date_range.to_date'], true)) {
            $from = $this->tableFilters['date_range']['from_date'] ?? null;
            $to = $this->tableFilters['date_range']['to_date'] ?? null;
            $this->tableFilters['time_period']['value'] = (!empty($from) || !empty($to)) ? 'custom' : null;
        }

        parent::updatedTableFilters();
    }

    /**
     * Resolve active date range from table filters.
     *
     * @return array{start: ?\Carbon\Carbon, end: ?\Carbon\Carbon, label: string, preset: string, is_all_time: bool}
     */
    public function getActiveDateRange(): array
    {
        $preset = $this->tableFilters['time_period']['value'] ?? null;
        $fromDate = $this->tableFilters['date_range']['from_date'] ?? null;
        $toDate = $this->tableFilters['date_range']['to_date'] ?? null;

        return app(SalesAnalyticsService::class)->resolveDateRange($preset, $fromDate, $toDate);
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getHeaderWidgets(): array
    {
        return [];
    }
}
