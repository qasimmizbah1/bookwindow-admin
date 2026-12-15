<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SalesOrdersResource\Pages;
use App\Models\Order;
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
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelWriter;
use pxlrbt\FilamentExcel\Actions\Tables\ExportAction;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

class SalesOrdersResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $navigationIcon = 'heroicon-o-shopping-bag';

    protected static ?string $navigationLabel = 'Sales Order By Payment';

    protected static ?string $slug = 'sales-order';

    protected static ?string $navigationGroup = 'Reports';

    protected static ?string $modelLabel = 'Sales by Payment Method';

    protected static ?int $navigationSort = 3;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasPermission('sales_orders') ?? false;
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
        $fromDate = $livewire?->tableFilters['date_range']['from_date'] ?? null;
        $toDate = $livewire?->tableFilters['date_range']['to_date'] ?? null;

        if (!empty($fromDate) || !empty($toDate)) {
            $range = app(SalesAnalyticsService::class)->resolveDateRange(null, $fromDate, $toDate);
            if ($range['start'] && $range['end']) {
                return 'sales-orders-by-payment-' . $range['start']->format('Y-m-d') . '-to-' . $range['end']->format('Y-m-d');
            }
        }

        return 'sales-orders-by-payment-' . date('Y-m-d');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(
                Order::query()->with(['customername'])
            )
            ->columns([
                Tables\Columns\TextColumn::make('order_number')
                    ->label('Order #')
                    ->formatStateUsing(fn ($state, Order $record): string => $state ?: ('#' . $record->id))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('customer_name')
                    ->label('Customer')
                    ->getStateUsing(function (Order $record): string {
                        $name = trim(
                            ($record->customername?->first_name ?? $record->first_name ?? '') . ' ' .
                            ($record->customername?->last_name ?? $record->last_name ?? '')
                        );

                        return $name !== '' ? $name : 'N/A';
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $q) use ($search) {
                            $q->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhereHas('customername', function (Builder $cq) use ($search) {
                                    $cq->where('first_name', 'like', "%{$search}%")
                                        ->orWhere('last_name', 'like', "%{$search}%");
                                });
                        });
                    }),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime('M d, Y h:i A')
                    ->sortable(),

                Tables\Columns\TextColumn::make('total_amount')
                    ->label('Total (' . currency_symbol() . ')')
                    ->money('INR')
                    ->sortable()
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()->money('INR'),
                    ]),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Str::title(str_replace('_', ' ', (string) ($state ?: 'N/A'))))
                    ->color(fn (?string $state): string => match (strtolower((string) $state)) {
                        'new' => 'gray',
                        'pending' => 'warning',
                        'processing' => 'info',
                        'order_shipped' => 'primary',
                        'completed' => 'success',
                        'cancelled', 'declined', 'payment_cancelled' => 'danger',
                        'refunded' => 'purple',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('payment_method')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match (strtolower((string) $state)) {
                        'cod', 'cash' => 'COD',
                        'razorpay' => 'Razor Pay',
                        default => (string) ($state ?: 'N/A'),
                    })
                    ->color(fn (?string $state): string => match (strtolower((string) $state)) {
                        'cod', 'cash' => 'warning',
                        'razorpay' => 'info',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('items_count')
                    ->label('Items')
                    ->counts('items')
                    ->sortable(),
            ])
            ->filters([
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

                Tables\Filters\SelectFilter::make('payment_method')
                    ->label('Payment Method')
                    ->placeholder('All Methods')
                    ->options([
                        'cod' => 'COD',
                        'razorpay' => 'Razor Pay',
                    ]),

                Tables\Filters\SelectFilter::make('order_scope')
                    ->label('Order Scope')
                    ->options([
                        'all' => 'All Orders (Valid + Cancelled)',
                        'valid' => 'Valid Orders Only',
                        'cancelled' => 'Cancelled / Failed Only',
                    ])
                    ->default('all')
                    ->selectablePlaceholder(false)
                    ->query(function (Builder $query, array $data): Builder {
                        $scope = $data['value'] ?? 'all';

                        if ($scope === 'valid') {
                            return Order::applyValidReportFilters($query, 'orders');
                        }

                        if ($scope === 'cancelled') {
                            return $query->where(function (Builder $q) {
                                $q->whereIn('orders.status', SalesAnalyticsService::CANCELLED_STATUSES)
                                    ->orWhere(function (Builder $rz) {
                                        $rz->where('orders.payment_method', 'razorpay')
                                            ->where(function (Builder $ps) {
                                                $ps->whereNull('orders.payment_status')
                                                    ->orWhere('orders.payment_status', '!=', 'paid');
                                            });
                                    });
                            });
                        }

                        return $query;
                    }),
            ], layout: FiltersLayout::Hidden)
            ->filtersFormColumns(4)
            ->actions([])
            ->bulkActions([
                ExportBulkAction::make()
                    ->label('Export Selected CSV')
                    ->exports([
                        ExcelExport::make()
                            ->fromTable()
                            ->withFilename(fn ($livewire = null) => static::getExportFilename($livewire))
                            ->withWriterType(ExcelWriter::CSV),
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
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSalesOrders::route('/'),
        ];
    }
}
