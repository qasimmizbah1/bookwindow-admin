<?php

namespace App\Filament\Resources\SalesAnalyticsResource\Pages;

use App\Exports\SalesAnalyticsReportExport;
use App\Filament\Resources\SalesAnalyticsResource;
use App\Models\Order;
use App\Services\SalesAnalyticsService;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Forms;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use pxlrbt\FilamentExcel\Actions\Tables\ExportAction;
use pxlrbt\FilamentExcel\Actions\Tables\ExportBulkAction;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

class ListSalesAnalytics extends ListRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = SalesAnalyticsResource::class;

    protected static string $view = 'filament.resources.sales-analytics-resource.pages.list-sales-analytics';

    public string $analyticsTab = 'overview';

    public function setAnalyticsTab(string $tab): void
    {
        if (in_array($tab, ['overview', 'orders'], true)) {
            $this->analyticsTab = $tab;
        }
    }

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
     * Resolve currently selected date range from table filters.
     *
     * @return array{start: ?Carbon, end: ?Carbon, label: string, preset: string, is_all_time: bool}
     */
    public function getActiveDateRange(): array
    {
        $preset = $this->tableFilters['time_period']['value'] ?? null;
        $fromDate = $this->tableFilters['date_range']['from_date'] ?? null;
        $toDate = $this->tableFilters['date_range']['to_date'] ?? null;

        return app(SalesAnalyticsService::class)->resolveDateRange($preset, $fromDate, $toDate);
    }

    /**
     * Resolve currently selected comparison range from table filters.
     *
     * @return array{start: Carbon, end: Carbon, label: string, mode: string}|null
     */
    public function getActiveCompareRange(): ?array
    {
        $compareMode = $this->tableFilters['compare']['compare_mode'] ?? 'none';
        $compareFrom = $this->tableFilters['compare']['compare_from'] ?? null;
        $compareTo = $this->tableFilters['compare']['compare_to'] ?? null;

        return app(SalesAnalyticsService::class)->resolveComparisonRange(
            $this->getActiveDateRange(),
            $compareMode,
            $compareFrom,
            $compareTo
        );
    }

    public function getExportFilename(): string
    {
        $range = $this->getActiveDateRange();

        if (!$range['is_all_time'] && $range['start'] && $range['end']) {
            return 'sales-analytics-' . $range['start']->format('Y-m-d') . '-to-' . $range['end']->format('Y-m-d');
        }

        return 'sales-analytics-' . now()->format('Y-m-d');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Order::query()->with(['customername', 'shippingDetail'])
            )
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('order_number')
                    ->label('Order #')
                    ->formatStateUsing(fn ($state, Order $record): string => $state ?: ('#' . $record->id))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Order Date')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),

                Tables\Columns\TextColumn::make('customer_display')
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
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhereHas('customername', function (Builder $cq) use ($search) {
                                    $cq->where('first_name', 'like', "%{$search}%")
                                        ->orWhere('last_name', 'like', "%{$search}%");
                                });
                        });
                    }),

                Tables\Columns\TextColumn::make('state')
                    ->label('State')
                    ->getStateUsing(function (Order $record): string {
                        $raw = trim((string) ($record->state ?: ($record->shippingDetail?->state ?? '')));

                        return $raw !== '' ? ucwords(strtolower($raw)) : '—';
                    })
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('payment_method')
                    ->label('Payment')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match (strtolower((string) $state)) {
                        'cod' => 'COD',
                        'razorpay' => 'Razor Pay',
                        default => Str::upper((string) ($state ?: 'N/A')),
                    })
                    ->color(fn (?string $state): string => match (strtolower((string) $state)) {
                        'cod' => 'warning',
                        'razorpay' => 'info',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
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

                Tables\Columns\TextColumn::make('subtotal')
                    ->label('Subtotal (' . currency_symbol() . ')')
                    ->money('INR')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()->money('INR'),
                    ]),

                Tables\Columns\TextColumn::make('coupon_code')
                    ->label('Coupon')
                    ->searchable()
                    ->badge()
                    ->color(fn (?string $state): string => $state ? 'success' : 'gray')
                    ->formatStateUsing(fn (?string $state): string => $state ?: 'None'),

                Tables\Columns\TextColumn::make('discount_amount')
                    ->label('Discount (' . currency_symbol() . ')')
                    ->money('INR')
                    ->sortable()
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()->money('INR'),
                    ]),

                Tables\Columns\TextColumn::make('total_amount')
                    ->label('Total (' . currency_symbol() . ')')
                    ->money('INR')
                    ->sortable()
                    ->summarize([
                        Tables\Columns\Summarizers\Sum::make()->money('INR'),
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
                        if (!empty($this->tableFilters['date_range']['from_date']) || !empty($this->tableFilters['date_range']['to_date'])) {
                            return [];
                        }
                        $range = app(SalesAnalyticsService::class)->resolveDateRange($data['value']);

                        return [
                            Indicator::make('Period: ' . $range['label'])
                                ->removeField('value'),
                        ];
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        if (!empty($this->tableFilters['date_range']['from_date']) || !empty($this->tableFilters['date_range']['to_date'])) {
                            return $query;
                        }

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

                Tables\Filters\Filter::make('compare')
                    ->label('Compare Period')
                    ->columnSpan(fn (): int => ($this->tableFilters['compare']['compare_mode'] ?? 'none') === 'custom' ? 2 : 1)
                    ->form([
                        Forms\Components\Grid::make(1)
                            ->schema([
                                Forms\Components\Select::make('compare_mode')
                                    ->label('Compare With')
                                    ->helperText('Shows side-by-side comparison in KPI cards, Charts & Breakdown.')
                                    ->options([
                                        'none' => 'No Comparison',
                                        'previous_period' => 'Previous Period',
                                        'last_year' => 'Same Period Last Year',
                                        'custom' => 'Custom Compare Range',
                                    ])
                                    ->default('none')
                                    ->selectablePlaceholder(false)
                                    ->live(),
                                Forms\Components\Grid::make(2)
                                    ->visible(fn (Forms\Get $get): bool => $get('compare_mode') === 'custom')
                                    ->schema([
                                        Forms\Components\DatePicker::make('compare_from')
                                            ->label('Compare From')
                                            ->native(false)
                                            ->displayFormat('d M Y')
                                            ->closeOnDateSelection(),
                                        Forms\Components\DatePicker::make('compare_to')
                                            ->label('Compare To')
                                            ->native(false)
                                            ->displayFormat('d M Y')
                                            ->closeOnDateSelection(),
                                    ]),
                            ]),
                    ])
                    ->indicateUsing(function (array $data): array {
                        $mode = $data['compare_mode'] ?? 'none';
                        if ($mode === 'none') {
                            return [];
                        }

                        $compareRange = app(SalesAnalyticsService::class)->resolveComparisonRange(
                            $this->getActiveDateRange(),
                            $mode,
                            $data['compare_from'] ?? null,
                            $data['compare_to'] ?? null
                        );

                        if (!$compareRange) {
                            return [];
                        }

                        return [
                            Indicator::make('Compare: ' . $compareRange['label'])
                                ->removeField('compare_mode'),
                        ];
                    })
                    ->query(fn (Builder $query): Builder => $query),

                Tables\Filters\SelectFilter::make('order_scope')
                    ->label('Table & Export Scope')
                    ->options([
                        'valid' => 'Valid Orders Only',
                        'cancelled' => 'Cancelled / Failed Only',
                        'all' => 'All Orders',
                    ])
                    ->default('valid')
                    ->selectablePlaceholder(false)
                    ->query(function (Builder $query, array $data): Builder {
                        $scope = $data['value'] ?? 'valid';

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

                Tables\Filters\SelectFilter::make('payment_method')
                    ->label('Payment Method')
                    ->placeholder('All Methods')
                    ->options([
                        'cod' => 'COD',
                        'razorpay' => 'Razor Pay',
                    ]),

                Tables\Filters\TernaryFilter::make('has_coupon')
                    ->label('Coupon Used')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('coupon_code')->where('coupon_code', '!=', ''),
                        false: fn (Builder $query) => $query->where(function (Builder $q) {
                            $q->whereNull('coupon_code')->orWhere('coupon_code', '');
                        }),
                    ),
            ], layout: FiltersLayout::Hidden)
            ->filtersFormColumns(3)
            ->bulkActions([
                ExportBulkAction::make()
                    ->label('Export Selected (CSV)')
                    ->exports([
                        ExcelExport::make()
                            ->fromTable()
                            ->withFilename(fn () => $this->getExportFilename())
                            ->withWriterType(ExcelWriter::CSV),
                    ]),
            ])
            ->headerActions([
                ExportAction::make()
                    ->label('Export Filtered (CSV)')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->exports([
                        ExcelExport::make()
                            ->fromTable()
                            ->withFilename(fn () => $this->getExportFilename())
                            ->withWriterType(ExcelWriter::CSV),
                    ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('download_date_range_report')
                ->label('Download Report (From – To)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('primary')
                ->modalHeading('Download Sales Analytics Report')
                ->modalDescription('Select a From – To date range and format to download the report.')
                ->form(function (): array {
                    $activeRange = $this->getActiveDateRange();
                    $defaultFrom = $activeRange['start']?->format('Y-m-d') ?? now()->startOfMonth()->format('Y-m-d');
                    $defaultTo = $activeRange['end']?->format('Y-m-d') ?? now()->format('Y-m-d');

                    return [
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\DatePicker::make('from_date')
                                    ->label('From Date')
                                    ->required()
                                    ->native(false)
                                    ->displayFormat('d M Y')
                                    ->default($defaultFrom),
                                Forms\Components\DatePicker::make('to_date')
                                    ->label('To Date')
                                    ->required()
                                    ->native(false)
                                    ->displayFormat('d M Y')
                                    ->default($defaultTo),
                            ]),
                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\Select::make('order_scope')
                                    ->label('Order Scope')
                                    ->options([
                                        'valid' => 'Valid Orders Only',
                                        'cancelled' => 'Cancelled / Failed Only',
                                        'all' => 'All Orders',
                                    ])
                                    ->default($this->tableFilters['order_scope']['value'] ?? 'valid')
                                    ->required(),
                                Forms\Components\Select::make('payment_method')
                                    ->label('Payment Method')
                                    ->options([
                                        'all' => 'All Methods',
                                        'cod' => 'COD',
                                        'razorpay' => 'Razor Pay',
                                    ])
                                    ->default($this->tableFilters['payment_method']['value'] ?? 'all')
                                    ->required(),
                                Forms\Components\Select::make('format')
                                    ->label('File Format')
                                    ->options([
                                        'csv' => 'CSV (.csv)',
                                        'xlsx' => 'Excel (.xlsx)',
                                    ])
                                    ->default('csv')
                                    ->required(),
                            ]),
                    ];
                })
                ->action(function (array $data) {
                    $service = app(SalesAnalyticsService::class);
                    $range = $service->resolveDateRange(null, $data['from_date'], $data['to_date']);
                    $format = ($data['format'] ?? 'csv') === 'xlsx' ? 'xlsx' : 'csv';
                    $writerType = $format === 'csv' ? ExcelWriter::CSV : ExcelWriter::XLSX;

                    $filename = 'sales-analytics-'
                        . ($range['start']?->format('Y-m-d') ?? 'all')
                        . '-to-'
                        . ($range['end']?->format('Y-m-d') ?? 'all')
                        . '.' . $format;

                    return Excel::download(
                        new SalesAnalyticsReportExport(
                            $range['start'],
                            $range['end'],
                            $data['order_scope'] ?? 'valid',
                            ['payment_method' => $data['payment_method'] ?? 'all']
                        ),
                        $filename,
                        $writerType
                    );
                }),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            SalesAnalyticsResource\Widgets\SalesOverview::class,
        ];
    }
}
