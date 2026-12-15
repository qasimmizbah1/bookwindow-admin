<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SalesByProductsAndCategoryResource\Pages;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Services\SalesAnalyticsService;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Table;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use pxlrbt\FilamentExcel\Exports\ExcelExport;
use Illuminate\Support\Facades\Session;

class SalesByProductsAndCategoryResource extends Resource
{
    protected static ?string $navigationIcon = 'heroicon-s-shopping-cart';
    protected static ?string $navigationLabel = 'Sales by products and category';
    protected static ?string $modelLabel = 'Sales Report';
    protected static ?string $navigationGroup = 'Reports';
    protected static ?string $model = \App\Models\SalesByProductsAndCategory::class;
    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasPermission('sales_by_product_category') ?? false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Item Name')
                    ->wrap()
                    ->width('400px'),
                TextColumn::make('total_sales')
                    ->label('Total Sales (' . currency_symbol() . ')')
                    ->numeric(decimalPlaces: 2)
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()
                            ->label('Total Sales')
                            ->money('inr'),
                    ]),
                TextColumn::make('total_quantity')
                    ->label('Total Quantity')
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()
                            ->label('Total Quantity'),
                    ]),
                TextColumn::make('completed_orders')
                    ->label('Completed')
                    ->badge()
                    ->color(fn ($state): string => (int) $state > 0 ? 'success' : 'gray')
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()
                            ->label('Completed'),
                    ]),
                TextColumn::make('pending_orders')
                    ->label('Pending / Active')
                    ->badge()
                    ->color(fn ($state): string => (int) $state > 0 ? 'warning' : 'gray')
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()
                            ->label('Pending / Active'),
                    ]),
                TextColumn::make('cancelled_orders')
                    ->label('Cancelled / Failed')
                    ->badge()
                    ->color(fn ($state): string => (int) $state > 0 ? 'danger' : 'gray')
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()
                            ->label('Cancelled / Failed'),
                    ]),
                TextColumn::make('last_order_date')
                    ->label('Last Order')
                    ->date(),
            ])
            ->filters([
                SelectFilter::make('report_type')
                    ->options([
                        'category' => 'By Category',
                        'product' => 'By Product',
                    ])
                    ->label('Report Type')
                    ->default('product')
                    ->selectablePlaceholder(false),
                Tables\Filters\Filter::make('date_range')
                    ->label('Date Range')
                    ->columnSpan(2)
                    ->form([
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\DatePicker::make('from_date')
                                    ->label('From Date')
                                    ->native(false)
                                    ->displayFormat('d M Y')
                                    ->closeOnDateSelection(),
                                Forms\Components\DatePicker::make('to_date')
                                    ->label('To Date')
                                    ->native(false)
                                    ->displayFormat('d M Y')
                                    ->closeOnDateSelection(),
                            ]),
                    ])
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if (!empty($data['from_date'])) {
                            $indicators[] = Indicator::make('From: ' . Carbon::parse($data['from_date'])->format('d M Y'))
                                ->removeField('from_date');
                        }
                        if (!empty($data['to_date'])) {
                            $indicators[] = Indicator::make('To: ' . Carbon::parse($data['to_date'])->format('d M Y'))
                                ->removeField('to_date');
                        }

                        return $indicators;
                    }),
                SelectFilter::make('order_scope')
                    ->label('Order Scope')
                    ->options([
                        'valid' => 'Valid Orders (Incl. Pending)',
                        'completed' => 'Completed Only',
                        'all' => 'All Orders (Incl. Cancelled)',
                        'cancelled' => 'Cancelled / Failed Only',
                    ])
                    ->default('valid')
                    ->selectablePlaceholder(false),
            ], layout: \Filament\Tables\Enums\FiltersLayout::AboveContent)
            ->filtersFormColumns(4)
           // ->modifyQueryUsing(function (Builder $query) {
           //      // Apply the filter from session
           //      $filter = Session::get('product_type_filter', 'all');
                
           //      if ($filter === 'category') {
           //          return Category::query()
           //              ->select([
           //                  'categories.id',
           //                  'categories.name',
           //                  DB::raw('SUM(order_items.price * order_items.quantity) as total_sales'),
           //                  DB::raw('SUM(order_items.quantity) as total_quantity'),
           //                  DB::raw('MAX(orders.created_at) as last_order_date'),
           //              ])
           //              ->leftJoin('products', 'products.category_id', '=', 'categories.id')
           //              ->leftJoin('order_items', 'order_items.product_id', '=', 'products.id')
           //              ->leftJoin('orders', 'orders.id', '=', 'order_items.order_id')
           //              ->groupBy('categories.id', 'categories.name')
           //              ->having('total_sales', '>', 0);
           //      } else {
           //          return Product::query()
           //              ->select([
           //                  'products.id',
           //                  'products.name',
           //                  DB::raw('SUM(order_items.price * order_items.quantity) as total_sales'),
           //                  DB::raw('SUM(order_items.quantity) as total_quantity'),
           //                  DB::raw('MAX(orders.created_at) as last_order_date'),
           //              ])
           //              ->leftJoin('order_items', 'order_items.product_id', '=', 'products.id')
           //              ->leftJoin('orders', 'orders.id', '=', 'order_items.order_id')
           //              ->groupBy('products.id', 'products.name')
           //              ->having('total_sales', '>', 0);
           //      }
           //  })
            ->bulkActions([
                ExportBulkAction::make()
                    ->label('Export Selected CSV')
                    ->exports([
                        ExcelExport::make()
                            ->fromTable()
                            ->withFilename(fn ($livewire = null) => static::getExportFilename($livewire))
                            ->withWriterType(\Maatwebsite\Excel\Excel::CSV),
                    ]),
            ])
            ->headerActions([
                \pxlrbt\FilamentExcel\Actions\Tables\ExportAction::make()
                    ->label('Export CSV')
                    ->exports([
                        ExcelExport::make()
                            ->fromTable()
                            ->withFilename(fn ($livewire = null) => static::getExportFilename($livewire))
                            ->withWriterType(\Maatwebsite\Excel\Excel::CSV),
                    ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return static::buildProductSalesQuery();
    }

    public static function getExportFilename(mixed $livewire = null): string
    {
        $reportType = $livewire?->tableFilters['report_type']['value'] ?? 'product';
        $slug = $reportType === 'category' ? 'category' : 'product';

        $fromDate = $livewire?->tableFilters['date_range']['from_date'] ?? null;
        $toDate = $livewire?->tableFilters['date_range']['to_date'] ?? null;

        if (!empty($fromDate) || !empty($toDate)) {
            $range = app(SalesAnalyticsService::class)->resolveDateRange(null, $fromDate, $toDate);
            if ($range['start'] && $range['end']) {
                return "sales-by-{$slug}-" . $range['start']->format('Y-m-d') . '-to-' . $range['end']->format('Y-m-d');
            }
        }

        return "sales-by-{$slug}-" . date('Y-m-d');
    }

    public static function buildCategorySalesQuery(?int $categoryId = null, ?string $fromDate = null, ?string $toDate = null, string $orderScope = 'valid'): Builder
    {
        $query = Category::query()
            ->when($categoryId, fn (Builder $q) => $q->where('categories.id', $categoryId))
            ->select(array_merge([
                'categories.id',
                'categories.name',
            ], static::salesAggregateSelects()))
            ->join('products', function ($join) {
                $join->whereRaw(
                    "(JSON_VALID(products.category_id) AND JSON_TYPE(products.category_id) = 'ARRAY' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(products.category_id, '$[0]')) AS UNSIGNED) = categories.id) OR ((NOT JSON_VALID(products.category_id) OR JSON_TYPE(products.category_id) != 'ARRAY') AND products.category_id = CAST(categories.id AS CHAR))"
                );
            })
            ->join('order_items', 'order_items.product_id', '=', 'products.id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNull('orders.deleted_at');

        static::applyOrderScopeAndDates($query, $orderScope, $fromDate, $toDate);

        return $query
            ->groupBy('categories.id', 'categories.name')
            ->having('total_sales', '>', 0);
    }

    public static function buildProductSalesQuery(?int $productId = null, ?string $fromDate = null, ?string $toDate = null, string $orderScope = 'valid'): Builder
    {
        $query = Product::query()
            ->when($productId, fn (Builder $q) => $q->where('products.id', $productId))
            ->select(array_merge([
                'products.id',
                'products.name',
            ], static::salesAggregateSelects()))
            ->join('order_items', 'order_items.product_id', '=', 'products.id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNull('orders.deleted_at');

        static::applyOrderScopeAndDates($query, $orderScope, $fromDate, $toDate);

        return $query
            ->groupBy('products.id', 'products.name')
            ->having('total_sales', '>', 0);
    }

    /**
     * Shared sales & order status breakdown SELECT expressions for category and product reports.
     *
     * @return array<int, \Illuminate\Database\Query\Expression>
     */
    protected static function salesAggregateSelects(): array
    {
        $cancelledList = "'" . implode("','", SalesAnalyticsService::CANCELLED_STATUSES) . "'";
        $cancelledCond = "(LOWER(COALESCE(orders.status, '')) IN ({$cancelledList}) OR (LOWER(COALESCE(orders.payment_method, '')) = 'razorpay' AND LOWER(COALESCE(orders.payment_status, '')) != 'paid'))";

        return [
            DB::raw('SUM(order_items.price * order_items.quantity) as total_sales'),
            DB::raw('SUM(order_items.quantity) as total_quantity'),
            DB::raw("COUNT(DISTINCT CASE WHEN NOT {$cancelledCond} AND LOWER(COALESCE(orders.status, '')) = 'completed' THEN order_items.order_id END) as completed_orders"),
            DB::raw("COUNT(DISTINCT CASE WHEN NOT {$cancelledCond} AND LOWER(COALESCE(orders.status, '')) != 'completed' THEN order_items.order_id END) as pending_orders"),
            DB::raw("COUNT(DISTINCT CASE WHEN {$cancelledCond} THEN order_items.order_id END) as cancelled_orders"),
            DB::raw('MAX(orders.created_at) as last_order_date'),
        ];
    }

    protected static function applyOrderScopeAndDates(Builder $query, string $orderScope, ?string $fromDate, ?string $toDate): void
    {
        $service = app(SalesAnalyticsService::class);
        $service->applyOrderScope($query, $orderScope, 'orders');

        if (!empty($fromDate) || !empty($toDate)) {
            $range = $service->resolveDateRange(null, $fromDate, $toDate);
            if ($range['start'] && $range['end']) {
                $query->whereBetween('orders.created_at', [$range['start'], $range['end']]);
            }
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSalesByProductsAndCategory::route('/'),
        ];
    }
}