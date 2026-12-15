<?php

namespace App\Filament\Resources\SalesAnalyticsResource\Widgets;

use App\Filament\Resources\SalesAnalyticsResource\Widgets\Concerns\ResolvesAnalyticsFilters;
use Filament\Widgets\Widget;

class TotalSalesBreakdownWidget extends Widget
{
    use ResolvesAnalyticsFilters;

    protected static string $view = 'filament.resources.sales-analytics-resource.widgets.total-sales-breakdown-widget';

    protected int | string | array $columnSpan = [
        'default' => 'full',
        'lg' => 1,
    ];

    public function getViewData(): array
    {
        $ctx = $this->resolveAnalyticsContext();
        $service = $ctx['service'];

        $current = $service->getSalesBreakdown($ctx['primary']['start'], $ctx['primary']['end'], $ctx['filters']);
        $previous = $ctx['compare']
            ? $service->getSalesBreakdown($ctx['compare']['start'], $ctx['compare']['end'], $ctx['filters'])
            : null;

        $otherCharges = round(
            $current['total_sales'] - ($current['net_sales'] + $current['shipping_charges'] + $current['taxes']),
            2
        );
        $prevOtherCharges = $previous
            ? round($previous['total_sales'] - ($previous['net_sales'] + $previous['shipping_charges'] + $previous['taxes']), 2)
            : null;

        $rows = [
            [
                'label' => 'Gross Sales',
                'amount' => $current['gross_sales'],
                'compare_amount' => $previous['gross_sales'] ?? null,
                'negative' => false,
                'highlight' => false,
                'delta' => $previous ? $service->calculatePercentageDelta($current['gross_sales'], $previous['gross_sales']) : null,
            ],
            [
                'label' => 'Discounts',
                'amount' => $current['discounts'],
                'compare_amount' => $previous['discounts'] ?? null,
                'negative' => true,
                'highlight' => false,
                'delta' => $previous ? $service->calculatePercentageDelta($current['discounts'], $previous['discounts']) : null,
            ],
            [
                'label' => 'Sales Reversals (Cancelled / Refunded)',
                'amount' => $current['sales_reversals'],
                'compare_amount' => $previous['sales_reversals'] ?? null,
                'negative' => true,
                'highlight' => false,
                'delta' => $previous ? $service->calculatePercentageDelta($current['sales_reversals'], $previous['sales_reversals']) : null,
            ],
            [
                'label' => 'Net Sales',
                'amount' => $current['net_sales'],
                'compare_amount' => $previous['net_sales'] ?? null,
                'negative' => false,
                'highlight' => true,
                'delta' => $previous ? $service->calculatePercentageDelta($current['net_sales'], $previous['net_sales']) : null,
            ],
            [
                'label' => 'Shipping Charges',
                'amount' => $current['shipping_charges'],
                'compare_amount' => $previous['shipping_charges'] ?? null,
                'negative' => false,
                'highlight' => false,
                'delta' => $previous ? $service->calculatePercentageDelta($current['shipping_charges'], $previous['shipping_charges']) : null,
            ],
            [
                'label' => 'Taxes',
                'amount' => $current['taxes'],
                'compare_amount' => $previous['taxes'] ?? null,
                'negative' => false,
                'highlight' => false,
                'delta' => $previous ? $service->calculatePercentageDelta($current['taxes'], $previous['taxes']) : null,
            ],
        ];

        if (abs($otherCharges) >= 0.01 || ($prevOtherCharges !== null && abs($prevOtherCharges) >= 0.01)) {
            $rows[] = [
                'label' => 'Other / COD Fees',
                'amount' => $otherCharges,
                'compare_amount' => $prevOtherCharges,
                'negative' => $otherCharges < 0,
                'highlight' => false,
                'delta' => $prevOtherCharges !== null ? $service->calculatePercentageDelta($otherCharges, $prevOtherCharges) : null,
            ];
        }

        $rows[] = [
            'label' => 'Total Sales',
            'amount' => $current['total_sales'],
            'compare_amount' => $previous['total_sales'] ?? null,
            'negative' => false,
            'highlight' => true,
            'delta' => $previous ? $service->calculatePercentageDelta($current['total_sales'], $previous['total_sales']) : null,
        ];

        return [
            'periodLabel' => $ctx['primary']['label'],
            'compareLabel' => $ctx['compare']['label'] ?? null,
            'rows' => $rows,
        ];
    }
}
