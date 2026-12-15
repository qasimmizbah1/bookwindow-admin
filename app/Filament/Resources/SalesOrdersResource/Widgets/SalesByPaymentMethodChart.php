<?php

namespace App\Filament\Resources\SalesOrdersResource\Widgets;

use App\Filament\Resources\SalesAnalyticsResource\Widgets\Concerns\ResolvesAnalyticsFilters;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;

class SalesByPaymentMethodChart extends ChartWidget
{
    use ResolvesAnalyticsFilters;

    protected static ?string $heading = 'Sales & Cancellations by Payment Method';

    protected static ?string $maxHeight = '320px';

    protected int | string | array $columnSpan = [
        'default' => 'full',
        'lg' => 2,
    ];

    public function getDescription(): string | Htmlable | null
    {
        $ctx = $this->resolveAnalyticsContext();
        $series = $ctx['service']->getPaymentMethodTimeSeries(
            $ctx['primary']['start'],
            $ctx['primary']['end'],
            $ctx['filters']
        );

        return $series['date_label'] . ' • Valid vs Cancelled/Failed (₹)';
    }

    protected function getData(): array
    {
        $ctx = $this->resolveAnalyticsContext();
        $series = $ctx['service']->getPaymentMethodTimeSeries(
            $ctx['primary']['start'],
            $ctx['primary']['end'],
            $ctx['filters']
        );

        $paymentFilter = $this->tableFilters['payment_method']['value'] ?? 'all';
        $orderScope = $this->tableFilters['order_scope']['value'] ?? 'all';

        $showCod = in_array($paymentFilter, ['all', '', null, 'cod'], true);
        $showRazorpay = in_array($paymentFilter, ['all', '', null, 'razorpay'], true);
        $showValid = in_array($orderScope, ['all', '', null, 'valid'], true);
        $showCancelled = in_array($orderScope, ['all', '', null, 'cancelled'], true);

        $datasets = [];

        if ($showCod && $showValid) {
            $datasets[] = [
                'label' => 'COD (Valid)',
                'data' => $series['cod_valid'],
                'backgroundColor' => '#f59e0b',
                'borderColor' => '#f59e0b',
                'fill' => false,
                'tension' => 0.25,
            ];
        }

        if ($showRazorpay && $showValid) {
            $datasets[] = [
                'label' => 'Razor Pay (Paid)',
                'data' => $series['razorpay_valid'],
                'backgroundColor' => '#3b82f6',
                'borderColor' => '#3b82f6',
                'fill' => false,
                'tension' => 0.25,
            ];
        }

        if ($showCod && $showCancelled) {
            $datasets[] = [
                'label' => 'COD (Cancelled)',
                'data' => $series['cod_cancelled'],
                'backgroundColor' => '#f43f5e',
                'borderColor' => '#f43f5e',
                'borderDash' => [5, 4],
                'fill' => false,
                'tension' => 0.25,
            ];
        }

        if ($showRazorpay && $showCancelled) {
            $datasets[] = [
                'label' => 'Razor Pay (Cancelled / Unpaid)',
                'data' => $series['razorpay_cancelled'],
                'backgroundColor' => '#a855f7',
                'borderColor' => '#a855f7',
                'borderDash' => [5, 4],
                'fill' => false,
                'tension' => 0.25,
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => $series['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return [
            'responsive' => true,
            'maintainAspectRatio' => false,
            'interaction' => [
                'intersect' => false,
                'mode' => 'index',
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                ],
            ],
        ];
    }
}
