<?php

namespace App\Filament\Resources\SalesTopSellingProductsResource\Widgets;

use App\Filament\Resources\SalesAnalyticsResource\Widgets\Concerns\ResolvesAnalyticsFilters;
use App\Models\OrderItem;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TopSellingProductsChart extends ChartWidget
{
    use ResolvesAnalyticsFilters;

    protected static ?string $heading = 'Top Selling Products Trend';

    protected static ?int $sort = 1;

    protected int | string | array $columnSpan = 'full';

    public ?int $productLimit = 10;

    public function getDescription(): string | Htmlable | null
    {
        $ctx = $this->resolveAnalyticsContext();
        $scope = $this->tableFilters['order_scope']['value'] ?? 'valid';
        $scopeLabel = match ($scope) {
            'completed' => 'Completed Only',
            'all' => 'All Orders (Incl. Cancelled)',
            'cancelled' => 'Cancelled / Failed Only',
            default => 'Valid Orders (Incl. Pending)',
        };

        return $ctx['primary']['label'] . ' • ' . $scopeLabel;
    }

    protected function getData(): array
    {
        $ctx = $this->resolveAnalyticsContext();
        $service = $ctx['service'];
        $primary = $ctx['primary'];
        $scope = $this->tableFilters['order_scope']['value'] ?? 'valid';

        $query = OrderItem::query()
            ->select([
                'products.id as product_id',
                'products.name as product_name',
                DB::raw('SUM(order_items.quantity * order_items.price) as total_revenue'),
                DB::raw('SUM(order_items.quantity) as total_quantity'),
                DB::raw('COUNT(DISTINCT order_items.order_id) as total_orders'),
            ])
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->whereNull('orders.deleted_at');

        $service->applyOrderScope($query, $scope, 'orders');

        if ($primary['start'] && $primary['end']) {
            $query->whereBetween('orders.created_at', [$primary['start'], $primary['end']]);
        }

        $data = $query
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('total_orders')
            ->limit($this->productLimit)
            ->toBase()
            ->get();

        return [
            'datasets' => [
                [
                    'label' => 'Order Count',
                    'data' => $data->map(fn ($item) => (int) $item->total_orders),
                    'backgroundColor' => '#3b82f6',
                    'borderColor' => '#3b82f6',
                    'borderWidth' => 2,
                    'yAxisID' => 'y',
                ],
                [
                    'label' => 'Quantity Sold',
                    'data' => $data->map(fn ($item) => (int) $item->total_quantity),
                    'backgroundColor' => '#10b981',
                    'borderColor' => '#10b981',
                    'borderWidth' => 2,
                    'yAxisID' => 'y1',
                ],
            ],
            'labels' => $data->map(fn ($item) => Str::limit($item->product_name ?: ('Product #' . $item->product_id), 25)),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'responsive' => true,
            'interaction' => [
                'intersect' => false,
                'mode' => 'index',
            ],
            'scales' => [
                'y' => [
                    'type' => 'linear',
                    'display' => true,
                    'position' => 'left',
                    'title' => [
                        'display' => true,
                        'text' => 'Order Count',
                    ],
                    'beginAtZero' => true,
                ],
                'y1' => [
                    'type' => 'linear',
                    'display' => true,
                    'position' => 'right',
                    'title' => [
                        'display' => true,
                        'text' => 'Quantity Sold',
                    ],
                    'beginAtZero' => true,
                    'grid' => [
                        'drawOnChartArea' => false,
                    ],
                ],
                'x' => [
                    'beginAtZero' => true,
                    'grid' => [
                        'drawOnChartArea' => true,
                    ],
                ],
            ],
        ];
    }
}
