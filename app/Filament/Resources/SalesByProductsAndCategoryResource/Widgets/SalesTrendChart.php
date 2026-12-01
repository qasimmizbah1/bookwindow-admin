<?php

namespace App\Filament\Resources\SalesByProductsAndCategoryResource\Widgets;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class SalesTrendChart extends ChartWidget
{
    protected static ?string $heading = 'Sales Overview';

    protected static ?int $sort = -1;

    protected int | string | array $columnSpan = 'full';

    public ?string $filter = 'product';

    public function mount(): void
    {
        $saved = Session::get('product_type_filter', 'product');
        $this->filter = in_array($saved, ['category', 'product'], true) ? $saved : 'product';
    }

    protected function getData(): array
    {
        $reportType = $this->filter ?? 'product';

        if ($reportType === 'category') {
            $categoryData = $this->getCategorySalesData();

            return [
                'datasets' => [
                    [
                        'label' => 'Category Sales',
                        'data' => $categoryData->pluck('total_sales'),
                        'backgroundColor' => '#4f46e5',
                    ],
                ],
                'labels' => $categoryData->pluck('label'),
            ];
        }

        $productData = $this->getProductSalesData();

        return [
            'datasets' => [
                [
                    'label' => 'Product Sales',
                    'data' => $productData->pluck('total_sales'),
                    'backgroundColor' => '#10b981',
                ],
            ],
            'labels' => $productData->pluck('label'),
        ];
    }

    protected function getProductSalesData()
    {
        return Product::select('products.name as label', DB::raw('SUM(order_items.price * order_items.quantity) as total_sales'))
            ->join('order_items', 'order_items.product_id', '=', 'products.id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNull('orders.deleted_at')
            ->where(fn (Builder $q) => Order::applyValidReportFilters($q, 'orders'))
            ->groupBy('products.id', 'products.name')
            ->having('total_sales', '>', 0)
            ->orderByDesc('total_sales')
            ->limit(20)
            ->get();
    }

    protected function getCategorySalesData()
    {
        return Category::select('categories.name as label', DB::raw('SUM(order_items.price * order_items.quantity) as total_sales'))
            ->join('products', 'products.category_id', '=', 'categories.id')
            ->join('order_items', 'order_items.product_id', '=', 'products.id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNull('orders.deleted_at')
            ->where(fn (Builder $q) => Order::applyValidReportFilters($q, 'orders'))
            ->groupBy('categories.id', 'categories.name')
            ->having('total_sales', '>', 0)
            ->orderByDesc('total_sales')
            ->limit(20)
            ->get();
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getFilters(): ?array
    {
        return [
            'product' => 'By Product',
            'category' => 'By Category',
        ];
    }

    public function updatedFilter(): void
    {
        Session::put('product_type_filter', $this->filter);
        $this->redirect(request()->header('Referer'));
    }
}
