<?php

namespace App\Filament\Widgets;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Carbon\Carbon;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class StatsOverview extends BaseWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    protected function getStats(): array
    {
        $this->columns = 2;

        $last7DaysRevenue = (float) Order::validForReports()
            ->where('created_at', '>=', Carbon::now()->subDays(7))
            ->sum('total_amount');

        $lastMonthRevenue = (float) Order::validForReports()
            ->where('created_at', '>=', Carbon::now()->subDays(30))
            ->sum('total_amount');

        $bestSeller = OrderItem::query()
            ->select([
                'order_items.product_id',
                'products.name as product_name',
                DB::raw('SUM(order_items.quantity) as total_qty'),
            ])
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->whereNull('orders.deleted_at')
            ->where(fn (Builder $q) => Order::applyValidReportFilters($q, 'orders'))
            ->groupBy('order_items.product_id', 'products.name')
            ->orderByDesc('total_qty')
            ->first();

        return [
            Stat::make('Total Customers', number_format(Customer::count()))
                ->description('Last 7 days signups')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success')
                ->chart($this->getLast7DaysTrend(Customer::query())),

            Stat::make('Total Products', number_format(Product::count()))
                ->description('Total products in catalog')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('info')
                ->chart($this->getLast7DaysTrend(Product::query())),

            Stat::make('Total Orders', number_format(Order::validForReports()->count()))
                ->description('Valid orders (excl. cancelled/unpaid)')
                ->color('warning')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->chart($this->getLast7DaysTrend(Order::validForReports())),

            Stat::make('Last 7 Days Revenue', '₹' . number_format($last7DaysRevenue, 2))
                ->description('Valid revenue from last 7 days')
                ->color('rose')
                ->descriptionIcon('heroicon-m-arrow-trending-up'),

            Stat::make('Last Month Revenue', '₹' . number_format($lastMonthRevenue, 2))
                ->description('Valid revenue from last 30 days')
                ->color('danger')
                ->descriptionIcon('heroicon-m-arrow-trending-up'),

            Stat::make(
                'Best Selling Product',
                $bestSeller
                    ? "{$bestSeller->product_name} ({$bestSeller->total_qty} sold)"
                    : 'No sales yet'
            )
                ->description('By quantity sold')
                ->color('info')
                ->descriptionIcon('heroicon-m-star'),
        ];
    }

    /**
     * Build a real 7-day daily count array for Stat sparklines.
     */
    protected function getLast7DaysTrend(Builder $query): array
    {
        $start = Carbon::today()->subDays(6);
        $counts = $query
            ->where('created_at', '>=', $start)
            ->select(DB::raw('DATE(created_at) as day'), DB::raw('COUNT(*) as total'))
            ->groupBy('day')
            ->pluck('total', 'day')
            ->toArray();

        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = Carbon::today()->subDays($i)->toDateString();
            $trend[] = (int) ($counts[$date] ?? 0);
        }

        return $trend;
    }
}
