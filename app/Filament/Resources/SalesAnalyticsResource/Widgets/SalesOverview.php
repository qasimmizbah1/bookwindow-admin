<?php

namespace App\Filament\Resources\SalesAnalyticsResource\Widgets;

use App\Models\Order;
use App\Services\SalesAnalyticsService;
use Carbon\Carbon;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SalesOverview extends BaseWidget
{
    protected function getStats(): array
    {
        $service = app(SalesAnalyticsService::class);
        $cards = $service->getPeriodOverviewCards();

        $sparklines = Cache::remember('sales_analytics_overview_sparklines_v1', 60, function () use ($cards): array {
            return [
                'today' => $this->getTodayOrderChartData($cards['today']['start'], $cards['today']['end']),
                'weekly' => $this->getWeeklyOrderChartData($cards['weekly']['start'], $cards['weekly']['end']),
                'monthly' => $this->getMonthlyOrderChartData($cards['monthly']['start'], $cards['monthly']['end']),
                'quarterly' => $this->getQuarterlyOrderChartData($cards['quarterly']['start'], $cards['quarterly']['end']),
                'yearly' => $this->getYearlyOrderChartData($cards['yearly']['start'], $cards['yearly']['end']),
            ];
        });

        $colors = [
            'today' => 'success',
            'weekly' => 'info',
            'monthly' => 'warning',
            'quarterly' => 'danger',
            'yearly' => 'primary',
        ];

        $stats = [];

        foreach ($cards as $key => $card) {
            $stats[] = Stat::make($card['title'], number_format($card['orders_count']))
                ->description($card['date_label'] . ' • ₹' . number_format($card['revenue'], 2))
                ->descriptionIcon('heroicon-m-calendar-days')
                ->chart($sparklines[$key] ?? [])
                ->color($colors[$key] ?? 'primary');
        }

        return $stats;
    }

    protected function getTodayOrderChartData(Carbon $start, Carbon $end): array
    {
        $data = Order::validForReports()
            ->whereBetween('created_at', [$start, $end])
            ->select(DB::raw('HOUR(created_at) as hour'), DB::raw('count(*) as count'))
            ->groupBy('hour')
            ->orderBy('hour')
            ->pluck('count', 'hour')
            ->toArray();

        return array_values($data);
    }

    protected function getWeeklyOrderChartData(Carbon $start, Carbon $end): array
    {
        $data = Order::validForReports()
            ->whereBetween('created_at', [$start, $end])
            ->select(DB::raw('DAYNAME(created_at) as day'), DB::raw('count(*) as count'))
            ->groupBy('day')
            ->pluck('count', 'day')
            ->toArray();

        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $result = [];
        foreach ($days as $day) {
            $result[] = (int) ($data[$day] ?? 0);
        }

        return $result;
    }

    protected function getMonthlyOrderChartData(Carbon $start, Carbon $end): array
    {
        $data = Order::validForReports()
            ->whereBetween('created_at', [$start, $end])
            ->select(DB::raw('DAY(created_at) as day'), DB::raw('count(*) as count'))
            ->groupBy('day')
            ->pluck('count', 'day')
            ->toArray();

        $daysInMonth = $start->daysInMonth;
        $result = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $result[] = (int) ($data[$day] ?? 0);
        }

        return $result;
    }

    protected function getQuarterlyOrderChartData(Carbon $start, Carbon $end): array
    {
        $data = Order::validForReports()
            ->whereBetween('created_at', [$start, $end])
            ->select(DB::raw('MONTH(created_at) as month_num'), DB::raw('count(*) as count'))
            ->groupBy('month_num')
            ->pluck('count', 'month_num')
            ->toArray();

        $result = [];
        $cursor = $start->copy()->startOfMonth();
        while ($cursor->lessThanOrEqualTo($end)) {
            $result[] = (int) ($data[$cursor->month] ?? 0);
            $cursor->addMonth();
        }

        return $result;
    }

    protected function getYearlyOrderChartData(Carbon $start, Carbon $end): array
    {
        $data = Order::validForReports()
            ->whereBetween('created_at', [$start, $end])
            ->select(DB::raw('MONTHNAME(created_at) as month'), DB::raw('count(*) as count'))
            ->groupBy('month')
            ->pluck('count', 'month')
            ->toArray();

        $months = [
            'January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December',
        ];
        $result = [];
        foreach ($months as $month) {
            $result[] = (int) ($data[$month] ?? 0);
        }

        return $result;
    }
}
