<?php

namespace App\Filament\Resources\SalesOrdersResource\Pages;

use App\Filament\Resources\SalesOrdersResource;
use App\Services\SalesAnalyticsService;
use Filament\Resources\Pages\ListRecords;

class ListSalesOrders extends ListRecords
{
    protected static string $resource = SalesOrdersResource::class;

    protected static string $view = 'filament.resources.sales-orders-resource.pages.list-sales-orders';

    /**
     * Resolve active From-To date range for badges and widget keying.
     *
     * @return array{start: ?\Carbon\Carbon, end: ?\Carbon\Carbon, label: string, preset: string, is_all_time: bool}
     */
    public function getActiveDateRange(): array
    {
        $fromDate = $this->tableFilters['date_range']['from_date'] ?? null;
        $toDate = $this->tableFilters['date_range']['to_date'] ?? null;

        return app(SalesAnalyticsService::class)->resolveDateRange(null, $fromDate, $toDate);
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
