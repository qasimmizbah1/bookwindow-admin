<?php

namespace App\Filament\Resources\SalesByProductsAndCategoryResource\Pages;

use App\Filament\Resources\SalesByProductsAndCategoryResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListSalesByProductsAndCategory extends ListRecords
{
    protected static string $resource = SalesByProductsAndCategoryResource::class;

    protected function getTableQuery(): Builder
    {
        $filters = $this->tableFilters;

        $reportType = $filters['report_type']['value'] ?? 'product';
        $categoryId = $filters['category_id']['value'] ?? null;
        $productId = $filters['product_id']['value'] ?? null;
        $fromDate = $filters['date_range']['from_date'] ?? null;
        $toDate = $filters['date_range']['to_date'] ?? null;
        $orderScope = $filters['order_scope']['value'] ?? 'valid';

        if ($reportType === 'category') {
            return SalesByProductsAndCategoryResource::buildCategorySalesQuery(
                $categoryId ? (int) $categoryId : null,
                $fromDate,
                $toDate,
                $orderScope
            );
        }

        return SalesByProductsAndCategoryResource::buildProductSalesQuery(
            $productId ? (int) $productId : null,
            $fromDate,
            $toDate,
            $orderScope
        );
    }

    protected function getDefaultTableSortColumn(): ?string
    {
        return 'total_sales';
    }

    protected function getDefaultTableSortDirection(): ?string
    {
        return 'desc';
    }

    protected function applyFiltersToTableQuery(Builder $query): Builder
    {
        // Report type switching is handled directly in getTableQuery().
        return $query;
    }
}
