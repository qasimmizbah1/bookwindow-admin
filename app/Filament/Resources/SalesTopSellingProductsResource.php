<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SalesTopSellingProductsResource\Pages;
use App\Models\OrderItem;
use App\Services\SalesAnalyticsService;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Excel as ExcelWriter;
use pxlrbt\FilamentExcel\Actions\Tables\ExportAction;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

class SalesTopSellingProductsResource extends Resource
{
    protected static ?string $model = OrderItem::class;

    protected static ?string $navigationIcon = 'heroicon-s-arrow-up-right';

    protected static ?string $navigationLabel = 'Top Selling Products';

    protected static ?string $slug = 'top-selling-products';

    protected static ?string $navigationGroup = 'Reports';

    protected static ?string $modelLabel = 'Best Selling';

    protected static ?int $navigationSort = 4;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasPermission('sales_top_selling') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function getExportFilename(mixed $livewire = null): string
    {
        $preset = $livewire?->tableFilters['time_period']['value'] ?? null;
        $fromDate = $livewire?->tableFilters['date_range']['from_date'] ?? null;
        $toDate = $livewire?->tableFilters['date_range']['to_date'] ?? null;
        $range = app(SalesAnalyticsService::class)->resolveDateRange($preset, $fromDate, $toDate);

        if (!$range['is_all_time'] && $range['start'] && $range['end']) {
            return 'top-selling-products-' . $range['start']->format('Y-m-d') . '-to-' . $range['end']->format('Y-m-d');
        }

        return 'top-selling-products-' . date('Y-m-d');
    }

    public static function table(Table $table): Table
    {
        $cancelledList = "'" . implode("','", SalesAnalyticsService::CANCELLED_STATUSES) . "'";
        $cancelledCond = "(LOWER(COALESCE(orders.status, '')) IN ({$cancelledList}) OR (LOWER(COALESCE(orders.payment_method, '')) = 'razorpay' AND LOWER(COALESCE(orders.payment_status, '')) != 'paid'))";

        return $table
            ->modifyQueryUsing(function (Builder $query) use ($cancelledCond): Builder {
                return $query->select([
                    'products.id as id',
                    'products.id as product_id',
                    'products.name as product_name',
                    DB::raw('COUNT(DISTINCT order_items.order_id) as total_orders'),
                    DB::raw("COUNT(DISTINCT CASE WHEN NOT {$cancelledCond} AND LOWER(COALESCE(orders.status, '')) = 'completed' THEN order_items.order_id END) as completed_orders"),
                    DB::raw("COUNT(DISTINCT CASE WHEN NOT {$cancelledCond} AND LOWER(COALESCE(orders.status, '')) != 'completed' THEN order_items.order_id END) as pending_orders"),
                    DB::raw("COUNT(DISTINCT CASE WHEN {$cancelledCond} THEN order_items.order_id END) as cancelled_orders"),
                    DB::raw('SUM(order_items.quantity) as total_quantity'),
                    DB::raw('SUM(order_items.quantity * order_items.price) as total_revenue'),
                ])
                    ->join('products', 'order_items.product_id', '=', 'products.id')
                    ->join('orders', 'order_items.order_id', '=', 'orders.id')
                    ->whereNull('orders.deleted_at')
                    ->groupBy('products.id', 'products.name');
            })
            ->defaultSort('total_orders', 'desc')
            ->defaultPaginationPageOption(10)
            ->paginated([5, 10, 25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('product_id')
                    ->label('Product ID')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('products.id', $direction))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('products.id', 'like', "%{$search}%")),

                Tables\Columns\TextColumn::make('product_name')
                    ->label('Product')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('products.name', $direction))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('products.name', 'like', "%{$search}%"))
                    ->wrap()
                    ->width('350px'),

                Tables\Columns\TextColumn::make('total_orders')
                    ->label('Total Orders')
                    ->sortable()
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()->label('Total Orders'),
                    ]),

                Tables\Columns\TextColumn::make('completed_orders')
                    ->label('Completed')
                    ->badge()
                    ->color(fn ($state): string => (int) $state > 0 ? 'success' : 'gray')
                    ->sortable()
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()->label('Completed'),
                    ]),

                Tables\Columns\TextColumn::make('pending_orders')
                    ->label('Pending / Active')
                    ->badge()
                    ->color(fn ($state): string => (int) $state > 0 ? 'warning' : 'gray')
                    ->sortable()
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()->label('Pending / Active'),
                    ]),

                Tables\Columns\TextColumn::make('cancelled_orders')
                    ->label('Cancelled / Failed')
                    ->badge()
                    ->color(fn ($state): string => (int) $state > 0 ? 'danger' : 'gray')
                    ->sortable()
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()->label('Cancelled / Failed'),
                    ]),

                Tables\Columns\TextColumn::make('total_quantity')
                    ->label('Total Quantity')
                    ->sortable()
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()->label('Total Quantity'),
                    ]),

                Tables\Columns\TextColumn::make('total_revenue')
                    ->label('Total Revenue (' . currency_symbol() . ')')
                    ->numeric(decimalPlaces: 2)
                    ->sortable()
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()
                            ->label('Total Revenue')
                            ->money('INR'),
                    ]),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('time_period')
                    ->label('Quick Period')
                    ->placeholder('All Time')
                    ->options([
                        'today' => 'Today',
                        'yesterday' => 'Yesterday',
                        'weekly' => 'This Week (Mon–Sun)',
                        'last_week' => 'Last Week',
                        'monthly' => 'This Month',
                        'last_month' => 'Last Month',
                        'quarterly' => 'This Quarter',
                        'yearly' => 'This Year',
                        'custom' => 'Custom Range',
                    ])
                    ->indicateUsing(function (array $data): array {
                        if (empty($data['value']) || $data['value'] === 'custom') {
                            return [];
                        }
                        $range = app(SalesAnalyticsService::class)->resolveDateRange($data['value']);

                        return [
                            Indicator::make('Period: ' . $range['label'])->removeField('value'),
                        ];
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        if (empty($data['value']) || $data['value'] === 'custom') {
                            return $query;
                        }

                        $range = app(SalesAnalyticsService::class)->resolveDateRange($data['value']);
                        if ($range['start'] && $range['end']) {
                            $query->whereBetween('orders.created_at', [$range['start'], $range['end']]);
                        }

                        return $query;
                    }),

                Tables\Filters\Filter::make('date_range')
                    ->label('Date Range (From – To)')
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
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        if (empty($data['from_date']) && empty($data['to_date'])) {
                            return $query;
                        }

                        $range = app(SalesAnalyticsService::class)->resolveDateRange(
                            null,
                            $data['from_date'] ?? null,
                            $data['to_date'] ?? null
                        );

                        if ($range['start'] && $range['end']) {
                            $query->whereBetween('orders.created_at', [$range['start'], $range['end']]);
                        }

                        return $query;
                    }),

                Tables\Filters\SelectFilter::make('order_scope')
                    ->label('Order Scope')
                    ->options([
                        'valid' => 'Valid Orders (Incl. Pending)',
                        'completed' => 'Completed Only',
                        'all' => 'All Orders (Incl. Cancelled)',
                        'cancelled' => 'Cancelled / Failed Only',
                    ])
                    ->default('valid')
                    ->selectablePlaceholder(false)
                    ->query(function (Builder $query, array $data): Builder {
                        $scope = $data['value'] ?? 'valid';

                        return app(SalesAnalyticsService::class)->applyOrderScope($query, $scope, 'orders');
                    }),
            ], layout: FiltersLayout::Hidden)
            ->filtersFormColumns(4)
            ->actions([])
            ->bulkActions([
                ExportBulkAction::make()
                    ->label('Export Selected CSV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->exports([
                        ExcelExport::make()
                            ->fromTable()
                            ->withFilename(fn ($livewire = null) => static::getExportFilename($livewire))
                            ->withWriterType(ExcelWriter::CSV)
                            ->except(['id']),
                    ]),
            ])
            ->headerActions([
                ExportAction::make()
                    ->label('Export CSV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->exports([
                        ExcelExport::make()
                            ->fromTable()
                            ->withFilename(fn ($livewire = null) => static::getExportFilename($livewire))
                            ->withWriterType(ExcelWriter::CSV),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSalesTopSellingProducts::route('/'),
        ];
    }

    public static function getRecordKey(Model $record): string
    {
        return (string) $record->id;
    }
}
