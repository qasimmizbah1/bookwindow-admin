<?php

namespace App\Filament\Pages;

use App\Exports\PageAnalyticsReportExport;
use App\Services\PageAnalyticsService;
use App\Services\SalesAnalyticsService;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Pages\Page;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;

class PageAnalytics extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar-square';
    protected static ?string $navigationLabel = 'Page Analytics';
    protected static ?string $title = 'Page Analytics';
    protected static ?string $navigationGroup = 'Reports';
    protected static ?int $navigationSort = 6;
    protected static string $view = 'filament.pages.page-analytics';

    public ?array $data = [];
    public array $analytics = [];
    public string $error = '';
    public string $periodLabel = 'All Time';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('page_analytics') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'period' => 'all',
            'from_date' => null,
            'to_date' => null,
            'page_type' => 'all',
            'source' => 'all',
            'region' => 'all',
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Grid::make(['default' => 1, 'md' => 4])->schema([
                    Select::make('period')
                        ->label('Quick Period')
                        ->options([
                            'all' => 'All Time',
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
                        ->default('all')
                        ->selectablePlaceholder(false)
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set, $livewire): void {
                            if ($state === 'all' || empty($state)) {
                                $set('from_date', null);
                                $set('to_date', null);
                            } elseif ($state !== 'custom') {
                                $range = app(SalesAnalyticsService::class)->resolveDateRange($state);
                                $set('from_date', $range['start']?->format('Y-m-d'));
                                $set('to_date', $range['end']?->format('Y-m-d'));
                            }
                            $livewire->loadReports();
                        }),
                    Select::make('page_type')
                        ->label('Page Type')
                        ->options(['all' => 'All Page Types'] + PageAnalyticsService::PAGE_TYPE_OPTIONS)
                        ->default('all')
                        ->selectablePlaceholder(false)
                        ->live()
                        ->afterStateUpdated(fn ($livewire) => $livewire->loadReports()),
                    Select::make('source')
                        ->label('Traffic Source')
                        ->options([
                            'all' => 'All Sources',
                            'google' => 'Google',
                            'bing' => 'Bing / Search',
                            'chatgpt' => 'ChatGPT',
                            'perplexity' => 'Perplexity AI',
                            'claude' => 'Claude AI',
                            'gemini' => 'Gemini AI',
                            'copilot' => 'Copilot AI',
                            'instagram' => 'Instagram',
                            'facebook' => 'Facebook',
                            'youtube' => 'YouTube',
                            'whatsapp' => 'WhatsApp',
                            'twitter' => 'X / Twitter',
                            'linkedin' => 'LinkedIn',
                            'direct' => 'Direct',
                            'other' => 'Other / Referral',
                        ])
                        ->default('all')
                        ->selectablePlaceholder(false)
                        ->live()
                        ->afterStateUpdated(fn ($livewire) => $livewire->loadReports()),
                    Select::make('region')
                        ->label('Estimated Location')
                        ->options(fn (): array => collect($this->analytics['region_options'] ?? [])
                            ->mapWithKeys(fn (array $row): array => [($row['region'] ?? '') => (($row['region'] ?? '') ?: 'Unknown')])
                            ->prepend('All Locations', 'all')
                            ->all())
                        ->default('all')
                        ->selectablePlaceholder(false)
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(fn ($livewire) => $livewire->loadReports()),
                    Grid::make(['default' => 1, 'md' => 2])
                        ->schema([
                            DatePicker::make('from_date')
                                ->label('From Date')
                                ->native(false)
                                ->displayFormat('d M Y')
                                ->closeOnDateSelection()
                                ->live()
                                ->afterStateUpdated(function (?string $state, Get $get, Set $set, $livewire): void {
                                    $set('period', ($state || $get('to_date')) ? 'custom' : 'all');
                                    $livewire->loadReports();
                                }),
                            DatePicker::make('to_date')
                                ->label('To Date')
                                ->native(false)
                                ->displayFormat('d M Y')
                                ->closeOnDateSelection()
                                ->live()
                                ->afterStateUpdated(function (?string $state, Get $get, Set $set, $livewire): void {
                                    $set('period', ($state || $get('from_date')) ? 'custom' : 'all');
                                    $livewire->loadReports();
                                }),
                        ])
                        ->columnSpanFull(),
                ]),
            ]);
    }

    public function loadReports(): void
    {
        [$startDate, $endDate, $state] = $this->resolveFilterDates();
        if ($startDate === false) {
            return;
        }

        try {
            $this->error = '';
            $this->analytics = app(PageAnalyticsService::class)->report(
                $startDate,
                $endDate,
                $state['source'] ?? 'all',
                $state['region'] ?? 'all',
                $state['page_type'] ?? 'all',
            );
        } catch (\Throwable $exception) {
            report($exception);
            $this->error = 'Page Analytics could not load. Please refresh the report or contact an administrator.';
            $this->analytics = [];
        }
    }

    public function exportCsv()
    {
        return $this->exportSectionCsv('all');
    }

    public function exportSectionCsv(string $section = 'pages')
    {
        [$startDate, $endDate, $state] = $this->resolveFilterDates();
        if ($startDate === false) {
            return null;
        }

        $section = in_array($section, ['page_types', 'pages', 'sources', 'regions', 'all'], true)
            ? $section
            : 'pages';

        $report = app(PageAnalyticsService::class)->report(
            $startDate,
            $endDate,
            $state['source'] ?? 'all',
            $state['region'] ?? 'all',
            $state['page_type'] ?? 'all',
            $section === 'pages' || $section === 'all' ? 500 : 20,
            $section === 'regions' || $section === 'all' ? 500 : 20,
        );

        $prefix = match ($section) {
            'page_types' => 'page-analytics-page-types',
            'pages' => 'page-analytics-top-pages',
            'sources' => 'page-analytics-traffic-sources',
            'regions' => 'page-analytics-locations',
            default => 'page-analytics',
        };

        $filename = ($startDate && $endDate)
            ? "{$prefix}-{$startDate}-to-{$endDate}.csv"
            : "{$prefix}-all-time-" . now()->format('Y-m-d') . '.csv';

        return Excel::download(
            new PageAnalyticsReportExport($report, $this->periodLabel, $section),
            $filename,
            ExcelWriter::CSV
        );
    }

    public function refreshReports(): void
    {
        $this->loadReports();
    }

    /**
     * @return array{0: string|null|false, 1: ?string, 2: array<string, mixed>}
     */
    protected function resolveFilterDates(): array
    {
        $state = $this->form->getState();
        $period = $state['period'] ?? 'all';
        $from = $state['from_date'] ?? null;
        $to = $state['to_date'] ?? null;

        if ($from && $to && Carbon::parse($from)->startOfDay()->greaterThan(Carbon::parse($to)->startOfDay())) {
            $this->error = 'From date must be on or before To date.';
            $this->analytics = [];

            return [false, null, $state];
        }

        if ($period === 'all' && empty($from) && empty($to)) {
            $this->periodLabel = 'All Time';

            return [null, null, $state];
        }

        $range = app(SalesAnalyticsService::class)->resolveDateRange(
            $period === 'custom' ? null : $period,
            $from,
            $to
        );
        $this->periodLabel = $range['label'];

        return [$range['start']?->format('Y-m-d'), $range['end']?->format('Y-m-d'), $state];
    }
}
