<?php

namespace App\Filament\Pages;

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
use Filament\Pages\Page;
use Filament\Forms\Set;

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
            'source' => 'all',
            'region' => 'all',
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('period')
                        ->label('Date Range')
                        ->options([
                            'all' => 'All Time',
                            'custom' => 'Custom Range',
                        ])
                        ->default('all')
                        ->selectablePlaceholder(false)
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set, $livewire): void {
                            if ($state === 'all') {
                                $set('from_date', null);
                                $set('to_date', null);
                            }
                            $livewire->loadReports();
                        })
                        ->columnSpan(1),
                    Select::make('source')
                        ->label('Traffic Source')
                        ->options([
                            'all' => 'All Sources',
                            'google' => 'Google',
                            'chatgpt' => 'ChatGPT / AI',
                            'instagram' => 'Instagram',
                            'facebook' => 'Facebook',
                            'direct' => 'Direct',
                            'other' => 'Other / Unknown',
                        ])
                        ->default('all')
                        ->selectablePlaceholder(false)
                        ->live()
                        ->afterStateUpdated(fn ($livewire) => $livewire->loadReports())
                        ->columnSpan(1),
                    Select::make('region')
                        ->label('Estimated State / Region')
                        ->options(fn (): array => collect($this->analytics['region_options'] ?? [])
                            ->mapWithKeys(fn (array $row): array => [($row['region'] ?? '') => (($row['region'] ?? '') ?: 'Unknown')])
                            ->prepend('All Locations', 'all')
                            ->all())
                        ->default('all')
                        ->selectablePlaceholder(false)
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(fn ($livewire) => $livewire->loadReports())
                        ->columnSpan(1),
                    Grid::make(['default' => 1, 'md' => 3])
                        ->visible(fn (Get $get): bool => $get('period') === 'custom')
                        ->schema([
                            DatePicker::make('from_date')
                                ->label('From')
                                ->native(false)
                                ->displayFormat('d M Y')
                                ->closeOnDateSelection()
                                ->live()
                                ->afterStateUpdated(function (Set $set, $livewire): void {
                                    $set('period', 'custom');
                                    $livewire->loadReports();
                                }),
                            DatePicker::make('to_date')
                                ->label('To')
                                ->native(false)
                                ->displayFormat('d M Y')
                                ->closeOnDateSelection()
                                ->live()
                                ->afterStateUpdated(function (Set $set, $livewire): void {
                                    $set('period', 'custom');
                                    $livewire->loadReports();
                                }),
                        ])
                        ->columnSpanFull(),
                ]),
            ]);
    }

    public function loadReports(): void
    {
        $state = $this->form->getState();
        $period = $state['period'] ?? 'all';
        $from = $state['from_date'] ?? null;
        $to = $state['to_date'] ?? null;

        if ($from && $to && Carbon::parse($from)->startOfDay()->greaterThan(Carbon::parse($to)->startOfDay())) {
            $this->error = 'From date must be on or before To date.';
            $this->analytics = [];
            return;
        }

        if ($period === 'all' && empty($from) && empty($to)) {
            $startDate = null;
            $endDate = null;
        } else {
            $range = app(SalesAnalyticsService::class)->resolveDateRange(
                $period === 'custom' ? null : $period,
                $from,
                $to
            );
            $startDate = $range['start']?->format('Y-m-d');
            $endDate = $range['end']?->format('Y-m-d');
        }

        try {
            $this->error = '';
            $this->analytics = app(PageAnalyticsService::class)->report(
                $startDate,
                $endDate,
                $state['source'] ?? 'all',
                $state['region'] ?? 'all',
            );
        } catch (\Throwable $exception) {
            report($exception);
            $this->error = 'Page Analytics could not load. Please refresh the report or contact an administrator.';
            $this->analytics = [];
        }
    }

    public function refreshReports(): void
    {
        $this->loadReports();
    }
}
