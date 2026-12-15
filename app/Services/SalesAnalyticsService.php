<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SalesAnalyticsService
{
    public const CANCELLED_STATUSES = [
        'cancelled',
        'declined',
        'refunded',
        'payment_cancelled',
    ];

    /**
     * Per-request in-memory cache so multiple widgets share query results.
     *
     * @var array<string, mixed>
     */
    private array $memo = [];

    /**
     * Resolve a date preset or custom From-To range into Carbon boundaries.
     *
     * @return array{start: ?Carbon, end: ?Carbon, label: string, preset: string, is_all_time: bool}
     */
    public function resolveDateRange(?string $preset = null, ?string $fromDate = null, ?string $toDate = null, ?Carbon $referenceNow = null): array
    {
        $now = ($referenceNow ? $referenceNow->copy() : now())->timezone(config('app.timezone', 'Asia/Kolkata'));
        $normalizedPreset = $preset ?: 'all';

        if (!empty($fromDate) || !empty($toDate)) {
            $start = !empty($fromDate)
                ? Carbon::parse($fromDate, $now->getTimezone())->startOfDay()
                : Carbon::parse($toDate, $now->getTimezone())->startOfDay();
            $end = !empty($toDate)
                ? Carbon::parse($toDate, $now->getTimezone())->endOfDay()
                : $now->copy()->endOfDay();

            if ($start->greaterThan($end)) {
                [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
            }

            return [
                'start' => $start,
                'end' => $end,
                'label' => $this->formatRangeLabel($start, $end),
                'preset' => 'custom',
                'is_all_time' => false,
            ];
        }

        [$start, $end] = match ($normalizedPreset) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            'weekly' => [$now->copy()->startOfWeek(Carbon::MONDAY), $now->copy()->endOfWeek(Carbon::SUNDAY)],
            'last_week' => [
                $now->copy()->subWeek()->startOfWeek(Carbon::MONDAY),
                $now->copy()->subWeek()->endOfWeek(Carbon::SUNDAY),
            ],
            'monthly' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'last_month' => [
                $now->copy()->subMonthNoOverflow()->startOfMonth(),
                $now->copy()->subMonthNoOverflow()->endOfMonth(),
            ],
            'quarterly' => [$now->copy()->startOfQuarter(), $now->copy()->endOfQuarter()],
            'yearly' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            default => [null, null],
        };

        if ($start === null || $end === null) {
            return [
                'start' => null,
                'end' => null,
                'label' => 'All Time',
                'preset' => 'all',
                'is_all_time' => true,
            ];
        }

        return [
            'start' => $start,
            'end' => $end,
            'label' => $this->formatRangeLabel($start, $end),
            'preset' => $normalizedPreset,
            'is_all_time' => false,
        ];
    }

    /**
     * Resolve the comparison range for a primary date range.
     *
     * @param  array{start: ?Carbon, end: ?Carbon, label: string, preset: string, is_all_time: bool}  $primaryRange
     * @return array{start: Carbon, end: Carbon, label: string, mode: string}|null
     */
    public function resolveComparisonRange(
        array $primaryRange,
        ?string $compareMode = null,
        ?string $compareFrom = null,
        ?string $compareTo = null
    ): ?array {
        $mode = $compareMode ?: 'none';
        if ($mode === 'none') {
            return null;
        }

        if ($mode === 'custom') {
            if (empty($compareFrom) && empty($compareTo)) {
                return null;
            }

            $tz = config('app.timezone', 'Asia/Kolkata');
            $start = Carbon::parse($compareFrom ?: $compareTo, $tz)->startOfDay();
            $end = Carbon::parse($compareTo ?: $compareFrom, $tz)->endOfDay();

            if ($start->greaterThan($end)) {
                [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
            }

            return [
                'start' => $start,
                'end' => $end,
                'label' => $this->formatRangeLabel($start, $end),
                'mode' => 'custom',
            ];
        }

        if ($primaryRange['is_all_time'] || !$primaryRange['start'] || !$primaryRange['end']) {
            return null;
        }

        $start = $primaryRange['start']->copy();
        $end = $primaryRange['end']->copy();
        $preset = $primaryRange['preset'] ?? 'custom';

        if ($mode === 'last_year') {
            $compareStart = $start->copy()->subYearNoOverflow()->startOfDay();
            $compareEnd = $end->copy()->subYearNoOverflow()->endOfDay();

            return [
                'start' => $compareStart,
                'end' => $compareEnd,
                'label' => $this->formatRangeLabel($compareStart, $compareEnd),
                'mode' => 'last_year',
            ];
        }

        if ($preset === 'monthly' || $preset === 'last_month') {
            $compareStart = $start->copy()->subMonthNoOverflow()->startOfMonth();
            $compareEnd = $compareStart->copy()->endOfMonth();
        } elseif ($preset === 'quarterly') {
            $compareStart = $start->copy()->subQuarterNoOverflow()->startOfQuarter();
            $compareEnd = $compareStart->copy()->endOfQuarter();
        } elseif ($preset === 'yearly') {
            $compareStart = $start->copy()->subYearNoOverflow()->startOfYear();
            $compareEnd = $compareStart->copy()->endOfYear();
        } else {
            $inclusiveDays = $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
            $compareEnd = $start->copy()->subDay()->endOfDay();
            $compareStart = $compareEnd->copy()->subDays($inclusiveDays - 1)->startOfDay();
        }

        return [
            'start' => $compareStart,
            'end' => $compareEnd,
            'label' => $this->formatRangeLabel($compareStart, $compareEnd),
            'mode' => 'previous_period',
        ];
    }

    /**
     * Format a human-readable date range label (e.g., "15 Dec 2026" or "01 Dec – 15 Dec 2026").
     */
    public function formatRangeLabel(Carbon $start, Carbon $end): string
    {
        if ($start->isSameDay($end)) {
            return $start->format('d M Y');
        }

        if ($start->year === $end->year) {
            return $start->format('d M') . ' – ' . $end->format('d M Y');
        }

        return $start->format('d M Y') . ' – ' . $end->format('d M Y');
    }

    /**
     * Calculate percentage change from previous to current value.
     */
    public function calculatePercentageDelta(float|int $current, float|int $previous): ?float
    {
        $prev = (float) $previous;
        $curr = (float) $current;

        if ($prev == 0.0) {
            return $curr == 0.0 ? 0.0 : null;
        }

        return round((($curr - $prev) / $prev) * 100, 1);
    }

    /**
     * Quick summary cards for Today, This Week, This Month, This Quarter, and This Year.
     *
     * @return array<string, array{key: string, title: string, date_label: string, start: Carbon, end: Carbon, orders_count: int, revenue: float}>
     */
    public function getPeriodOverviewCards(?Carbon $referenceNow = null): array
    {
        $compute = function () use ($referenceNow): array {
            $presets = [
                'today' => 'Today Orders',
                'weekly' => 'Weekly Orders',
                'monthly' => 'Monthly Orders',
                'quarterly' => 'Quarterly Orders',
                'yearly' => 'Yearly Orders',
            ];

            $cards = [];

            foreach ($presets as $key => $title) {
                $range = $this->resolveDateRange($key, null, null, $referenceNow);
                $summary = Order::validForReports()
                    ->whereBetween('created_at', [$range['start'], $range['end']])
                    ->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(total_amount), 0) as revenue')
                    ->toBase()
                    ->first();

                $cards[$key] = [
                    'key' => $key,
                    'title' => $title,
                    'date_label' => $range['label'],
                    'start' => $range['start'],
                    'end' => $range['end'],
                    'orders_count' => (int) ($summary->orders_count ?? 0),
                    'revenue' => round((float) ($summary->revenue ?? 0), 2),
                ];
            }

            return $cards;
        };

        if ($referenceNow !== null) {
            return $compute();
        }

        return Cache::remember('sales_analytics_period_overview_v1', 60, $compute);
    }

    /**
     * Compute Gross vs Net Sales Breakdown & core KPIs using a single SQL aggregate query.
     *
     * @return array{
     *     gross_sales: float,
     *     discounts: float,
     *     sales_reversals: float,
     *     net_sales: float,
     *     shipping_charges: float,
     *     taxes: float,
     *     total_sales: float,
     *     valid_orders: int,
     *     cancelled_orders: int,
     *     unpaid_razorpay_orders: int,
     *     average_order_value: float
     * }
     */
    public function getSalesBreakdown(?Carbon $start, ?Carbon $end, array $filters = []): array
    {
        return $this->memoize('breakdown', $start, $end, $filters, function () use ($start, $end, $filters): array {
            $cancelledList = "'" . implode("','", self::CANCELLED_STATUSES) . "'";
            $unpaidCond = "(LOWER(COALESCE(orders.payment_method, '')) = 'razorpay' AND LOWER(COALESCE(orders.payment_status, '')) != 'paid')";
            $cancelledCond = "(LOWER(COALESCE(orders.status, '')) IN ({$cancelledList}))";
            $placedCond = "NOT {$unpaidCond}";
            $validCond = "({$placedCond} AND NOT {$cancelledCond})";

            $row = $this->baseOrderQuery($start, $end, $filters)
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN {$placedCond} THEN COALESCE(orders.subtotal, 0) ELSE 0 END), 0) as gross_sales,
                    COALESCE(SUM(CASE WHEN {$placedCond} THEN COALESCE(orders.discount_amount, 0) ELSE 0 END), 0) as discounts,
                    COALESCE(SUM(CASE WHEN {$placedCond} AND {$cancelledCond} THEN (COALESCE(orders.subtotal, 0) - COALESCE(orders.discount_amount, 0)) ELSE 0 END), 0) as sales_reversals,
                    COALESCE(SUM(CASE WHEN {$validCond} THEN (COALESCE(orders.shipping_amount, 0) + COALESCE(orders.delivery_amount, 0)) ELSE 0 END), 0) as shipping_charges,
                    COALESCE(SUM(CASE WHEN {$validCond} THEN COALESCE(orders.tax_amount, 0) ELSE 0 END), 0) as taxes,
                    COALESCE(SUM(CASE WHEN {$validCond} THEN COALESCE(orders.total_amount, 0) ELSE 0 END), 0) as total_sales,
                    SUM(CASE WHEN {$validCond} THEN 1 ELSE 0 END) as valid_orders,
                    SUM(CASE WHEN {$placedCond} AND {$cancelledCond} THEN 1 ELSE 0 END) as cancelled_orders,
                    SUM(CASE WHEN {$unpaidCond} THEN 1 ELSE 0 END) as unpaid_razorpay_orders
                ")
                ->toBase()
                ->first();

            $grossSales = round((float) ($row->gross_sales ?? 0), 2);
            $discounts = round((float) ($row->discounts ?? 0), 2);
            $salesReversals = round((float) ($row->sales_reversals ?? 0), 2);
            $netSales = round($grossSales - $discounts - $salesReversals, 2);
            $totalSales = round((float) ($row->total_sales ?? 0), 2);
            $validOrders = (int) ($row->valid_orders ?? 0);

            return [
                'gross_sales' => $grossSales,
                'discounts' => $discounts,
                'sales_reversals' => $salesReversals,
                'net_sales' => $netSales,
                'shipping_charges' => round((float) ($row->shipping_charges ?? 0), 2),
                'taxes' => round((float) ($row->taxes ?? 0), 2),
                'total_sales' => $totalSales,
                'valid_orders' => $validOrders,
                'cancelled_orders' => (int) ($row->cancelled_orders ?? 0),
                'unpaid_razorpay_orders' => (int) ($row->unpaid_razorpay_orders ?? 0),
                'average_order_value' => $validOrders > 0 ? round($totalSales / $validOrders, 2) : 0.0,
            ];
        });
    }

    /**
     * Time-series revenue & order counts for line charts.
     *
     * @return array{labels: array<int, string>, revenue: array<int, float>, orders: array<int, int>, granularity: string}
     */
    public function getSalesOverTime(?Carbon $start, ?Carbon $end, array $filters = []): array
    {
        return $this->memoize('over_time', $start, $end, $filters, function () use ($start, $end, $filters): array {
            $orders = $this->validOrderQuery($start, $end, $filters)
                ->select(['orders.created_at', 'orders.total_amount'])
                ->orderBy('orders.created_at')
                ->toBase()
                ->get();

            if ($start === null || $end === null) {
                if ($orders->isEmpty()) {
                    return ['labels' => [], 'revenue' => [], 'orders' => [], 'granularity' => 'day'];
                }
                $start = Carbon::parse($orders->first()->created_at)->startOfDay();
                $end = Carbon::parse($orders->last()->created_at)->endOfDay();
            }

            if ($start->isSameDay($end)) {
                $buckets = [];
                $labels = [];
                for ($hour = 0; $hour < 24; $hour++) {
                    $key = str_pad((string) $hour, 2, '0', STR_PAD_LEFT);
                    $labels[$key] = Carbon::createFromTime($hour, 0)->format('h A');
                    $buckets[$key] = ['revenue' => 0.0, 'orders' => 0];
                }

                foreach ($orders as $order) {
                    $dt = Carbon::parse($order->created_at)->timezone(config('app.timezone', 'Asia/Kolkata'));
                    $key = $dt->format('H');
                    if (!isset($buckets[$key])) {
                        continue;
                    }
                    $buckets[$key]['revenue'] += (float) ($order->total_amount ?? 0);
                    $buckets[$key]['orders']++;
                }

                return [
                    'labels' => array_values($labels),
                    'revenue' => array_map(fn (array $b) => round($b['revenue'], 2), array_values($buckets)),
                    'orders' => array_map(fn (array $b) => $b['orders'], array_values($buckets)),
                    'granularity' => 'hour',
                ];
            }

            $daysSpan = $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
            $byMonth = $daysSpan > 92;

            $buckets = [];
            $labels = [];
            $cursor = $byMonth ? $start->copy()->startOfMonth() : $start->copy()->startOfDay();
            $endCursor = $byMonth ? $end->copy()->startOfMonth() : $end->copy()->startOfDay();

            while ($cursor->lessThanOrEqualTo($endCursor)) {
                $key = $byMonth ? $cursor->format('Y-m') : $cursor->format('Y-m-d');
                $labels[$key] = $byMonth ? $cursor->format('M Y') : $cursor->format('d M');
                $buckets[$key] = ['revenue' => 0.0, 'orders' => 0];
                $cursor = $byMonth ? $cursor->addMonth() : $cursor->addDay();
            }

            foreach ($orders as $order) {
                $dt = Carbon::parse($order->created_at)->timezone(config('app.timezone', 'Asia/Kolkata'));
                $key = $byMonth ? $dt->format('Y-m') : $dt->format('Y-m-d');
                if (!isset($buckets[$key])) {
                    continue;
                }
                $buckets[$key]['revenue'] += (float) ($order->total_amount ?? 0);
                $buckets[$key]['orders']++;
            }

            return [
                'labels' => array_values($labels),
                'revenue' => array_map(fn (array $b) => round($b['revenue'], 2), array_values($buckets)),
                'orders' => array_map(fn (array $b) => $b['orders'], array_values($buckets)),
                'granularity' => $byMonth ? 'month' : 'day',
            ];
        });
    }

    /**
     * Category-wise sales aggregated from order_items + products (handling JSON array or integer category_id + pivot).
     *
     * @return array<int, array{category_id: int, category_name: string, revenue: float, quantity: int, orders_count: int}>
     */
    public function getCategorySales(?Carbon $start, ?Carbon $end, array $filters = [], int $limit = 10): array
    {
        return $this->memoize('category_' . $limit, $start, $end, $filters, function () use ($start, $end, $filters, $limit): array {
            $items = $this->validOrderItemQuery($start, $end, $filters)
                ->join('products', 'order_items.product_id', '=', 'products.id')
                ->select([
                    'order_items.order_id',
                    'order_items.product_id',
                    'order_items.quantity',
                    'order_items.price',
                    'products.category_id as product_category_id',
                ])
                ->toBase()
                ->get();

            if ($items->isEmpty()) {
                return [];
            }

            $categoriesMap = Category::pluck('name', 'id')->toArray();
            $productIds = $items->pluck('product_id')->unique()->values()->all();

            $pivotMap = [];
            if (Schema::hasTable('category_product')) {
                $pivotRows = DB::table('category_product')
                    ->whereIn('product_id', $productIds)
                    ->get(['product_id', 'category_id']);

                foreach ($pivotRows as $row) {
                    $pivotMap[$row->product_id] ??= (int) $row->category_id;
                }
            }

            $grouped = [];

            foreach ($items as $item) {
                $catId = $this->resolvePrimaryCategoryId($item->product_category_id, $pivotMap[$item->product_id] ?? null);
                $catName = $catId && isset($categoriesMap[$catId]) ? $categoriesMap[$catId] : 'Uncategorized';
                $groupKey = $catId ?? 0;

                if (!isset($grouped[$groupKey])) {
                    $grouped[$groupKey] = [
                        'category_id' => (int) $groupKey,
                        'category_name' => $catName,
                        'revenue' => 0.0,
                        'quantity' => 0,
                        'order_ids' => [],
                    ];
                }

                $grouped[$groupKey]['revenue'] += (float) $item->price * (int) $item->quantity;
                $grouped[$groupKey]['quantity'] += (int) $item->quantity;
                $grouped[$groupKey]['order_ids'][$item->order_id] = true;
            }

            $result = array_map(function (array $row): array {
                return [
                    'category_id' => $row['category_id'],
                    'category_name' => $row['category_name'],
                    'revenue' => round($row['revenue'], 2),
                    'quantity' => $row['quantity'],
                    'orders_count' => count($row['order_ids']),
                ];
            }, array_values($grouped));

            usort($result, fn (array $a, array $b) => $b['revenue'] <=> $a['revenue']);

            return array_slice($result, 0, $limit);
        });
    }

    /**
     * State-wise valid orders & revenue (using orders.state with shipping_details.state fallback).
     *
     * @return array<int, array{state: string, orders_count: int, revenue: float}>
     */
    public function getStateWiseOrders(?Carbon $start, ?Carbon $end, array $filters = [], int $limit = 15): array
    {
        return $this->memoize('state_' . $limit, $start, $end, $filters, function () use ($start, $end, $filters, $limit): array {
            $hasOrderState = Schema::hasColumn('orders', 'state');
            $hasShippingTable = Schema::hasTable('shipping_details');

            $query = $this->validOrderQuery($start, $end, $filters);
            $selects = ['orders.id', 'orders.total_amount'];

            if ($hasOrderState) {
                $selects[] = 'orders.state as order_state';
            }

            if ($hasShippingTable) {
                $query->leftJoin('shipping_details', 'shipping_details.order_id', '=', 'orders.id');
                $selects[] = 'shipping_details.state as shipping_state';
            }

            $rows = $query->select($selects)->toBase()->get();
            $grouped = [];

            foreach ($rows as $row) {
                $rawState = trim((string) (($hasOrderState ? ($row->order_state ?? '') : '') ?: ($row->shipping_state ?? '')));
                $state = $rawState !== '' ? ucwords(strtolower($rawState)) : 'Unknown';

                if (!isset($grouped[$state])) {
                    $grouped[$state] = [
                        'state' => $state,
                        'orders_count' => 0,
                        'revenue' => 0.0,
                    ];
                }

                $grouped[$state]['orders_count']++;
                $grouped[$state]['revenue'] += (float) ($row->total_amount ?? 0);
            }

            $result = array_map(function (array $row): array {
                $row['revenue'] = round($row['revenue'], 2);

                return $row;
            }, array_values($grouped));

            usort($result, fn (array $a, array $b) => [$b['orders_count'], $b['revenue']] <=> [$a['orders_count'], $a['revenue']]);

            return array_slice($result, 0, $limit);
        });
    }

    /**
     * COD vs Razor Pay breakdown including valid, cancelled, and unpaid Razorpay orders (aggregated in SQL).
     *
     * @return array{
     *     cod: array{orders_count: int, revenue: float, share_percent: float, cancelled_orders: int, cancelled_revenue: float, unpaid_orders: int, unpaid_revenue: float},
     *     razorpay: array{orders_count: int, revenue: float, share_percent: float, cancelled_orders: int, cancelled_revenue: float, unpaid_orders: int, unpaid_revenue: float},
     *     other: array{orders_count: int, revenue: float, share_percent: float, cancelled_orders: int, cancelled_revenue: float, unpaid_orders: int, unpaid_revenue: float},
     *     total_orders: int,
     *     total_revenue: float,
     *     total_cancelled_orders: int,
     *     total_cancelled_revenue: float
     * }
     */
    public function getPaymentMethodBreakdown(?Carbon $start, ?Carbon $end, array $filters = []): array
    {
        return $this->memoize('payment_method', $start, $end, $filters, function () use ($start, $end, $filters): array {
            $cancelledList = "'" . implode("','", self::CANCELLED_STATUSES) . "'";
            $unpaidCond = "(LOWER(COALESCE(orders.payment_method, '')) = 'razorpay' AND LOWER(COALESCE(orders.payment_status, '')) != 'paid')";
            $cancelledCond = "(LOWER(COALESCE(orders.status, '')) IN ({$cancelledList}))";
            $validCond = "(NOT {$unpaidCond} AND NOT {$cancelledCond})";

            $rows = $this->baseOrderQuery($start, $end, $filters)
                ->selectRaw("
                    CASE
                        WHEN LOWER(TRIM(COALESCE(orders.payment_method, ''))) IN ('cod', 'cash') THEN 'cod'
                        WHEN LOWER(TRIM(COALESCE(orders.payment_method, ''))) = 'razorpay' THEN 'razorpay'
                        ELSE 'other'
                    END as method_bucket,
                    SUM(CASE WHEN {$validCond} THEN 1 ELSE 0 END) as orders_count,
                    COALESCE(SUM(CASE WHEN {$validCond} THEN COALESCE(orders.total_amount, 0) ELSE 0 END), 0) as revenue,
                    SUM(CASE WHEN NOT {$unpaidCond} AND {$cancelledCond} THEN 1 ELSE 0 END) as cancelled_orders,
                    COALESCE(SUM(CASE WHEN NOT {$unpaidCond} AND {$cancelledCond} THEN COALESCE(orders.total_amount, 0) ELSE 0 END), 0) as cancelled_revenue,
                    SUM(CASE WHEN {$unpaidCond} THEN 1 ELSE 0 END) as unpaid_orders,
                    COALESCE(SUM(CASE WHEN {$unpaidCond} THEN COALESCE(orders.total_amount, 0) ELSE 0 END), 0) as unpaid_revenue
                ")
                ->groupBy('method_bucket')
                ->toBase()
                ->get();

            $emptyBucket = [
                'orders_count' => 0,
                'revenue' => 0.0,
                'share_percent' => 0.0,
                'cancelled_orders' => 0,
                'cancelled_revenue' => 0.0,
                'unpaid_orders' => 0,
                'unpaid_revenue' => 0.0,
            ];

            $buckets = [
                'cod' => $emptyBucket,
                'razorpay' => $emptyBucket,
                'other' => $emptyBucket,
            ];

            $totalRevenue = 0.0;
            $totalOrders = 0;
            $totalCancelledOrders = 0;
            $totalCancelledRevenue = 0.0;

            foreach ($rows as $row) {
                $bucket = $row->method_bucket;
                if (!isset($buckets[$bucket])) {
                    continue;
                }
                $count = (int) $row->orders_count;
                $rev = (float) $row->revenue;
                $cancelCount = (int) $row->cancelled_orders;
                $cancelRev = (float) $row->cancelled_revenue;
                $unpaidCount = (int) $row->unpaid_orders;
                $unpaidRev = (float) $row->unpaid_revenue;

                $buckets[$bucket]['orders_count'] = $count;
                $buckets[$bucket]['revenue'] = $rev;
                $buckets[$bucket]['cancelled_orders'] = $cancelCount;
                $buckets[$bucket]['cancelled_revenue'] = round($cancelRev, 2);
                $buckets[$bucket]['unpaid_orders'] = $unpaidCount;
                $buckets[$bucket]['unpaid_revenue'] = round($unpaidRev, 2);

                $totalOrders += $count;
                $totalRevenue += $rev;
                $totalCancelledOrders += $cancelCount;
                $totalCancelledRevenue += $cancelRev;
            }

            foreach ($buckets as $key => $data) {
                $buckets[$key]['revenue'] = round($data['revenue'], 2);
                $buckets[$key]['share_percent'] = $totalRevenue > 0
                    ? round(($data['revenue'] / $totalRevenue) * 100, 1)
                    : 0.0;
            }

            return [
                'cod' => $buckets['cod'],
                'razorpay' => $buckets['razorpay'],
                'other' => $buckets['other'],
                'total_orders' => $totalOrders,
                'total_revenue' => round($totalRevenue, 2),
                'total_cancelled_orders' => $totalCancelledOrders,
                'total_cancelled_revenue' => round($totalCancelledRevenue, 2),
            ];
        });
    }

    /**
     * Time-series for COD & Razor Pay (valid and cancelled/unpaid) for charts.
     *
     * @return array{
     *     labels: array<int, string>,
     *     granularity: string,
     *     date_label: string,
     *     cod_valid: array<int, float>,
     *     razorpay_valid: array<int, float>,
     *     cod_cancelled: array<int, float>,
     *     razorpay_cancelled: array<int, float>
     * }
     */
    public function getPaymentMethodTimeSeries(?Carbon $start, ?Carbon $end, array $filters = []): array
    {
        return $this->memoize('payment_time_series', $start, $end, $filters, function () use ($start, $end): array {
            $tz = config('app.timezone', 'Asia/Kolkata');
            if ($start === null || $end === null) {
                $end = now($tz)->endOfDay();
                $start = $end->copy()->subDays(29)->startOfDay();
            }

            $orders = Order::query()
                ->whereBetween('orders.created_at', [$start, $end])
                ->select(['orders.created_at', 'orders.payment_method', 'orders.payment_status', 'orders.status', 'orders.total_amount'])
                ->orderBy('orders.created_at')
                ->toBase()
                ->get();

            $isSingleDay = $start->isSameDay($end);
            $daysSpan = $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
            $byMonth = !$isSingleDay && $daysSpan > 92;

            $labels = [];
            $buckets = [];
            $empty = ['cod_valid' => 0.0, 'razorpay_valid' => 0.0, 'cod_cancelled' => 0.0, 'razorpay_cancelled' => 0.0];

            if ($isSingleDay) {
                for ($hour = 0; $hour < 24; $hour++) {
                    $key = str_pad((string) $hour, 2, '0', STR_PAD_LEFT);
                    $labels[$key] = Carbon::createFromTime($hour, 0)->format('h A');
                    $buckets[$key] = $empty;
                }
            } else {
                $cursor = $byMonth ? $start->copy()->startOfMonth() : $start->copy()->startOfDay();
                $endCursor = $byMonth ? $end->copy()->startOfMonth() : $end->copy()->startOfDay();
                while ($cursor->lessThanOrEqualTo($endCursor)) {
                    $key = $byMonth ? $cursor->format('Y-m') : $cursor->format('Y-m-d');
                    $labels[$key] = $byMonth ? $cursor->format('M Y') : $cursor->format('d M');
                    $buckets[$key] = $empty;
                    $cursor = $byMonth ? $cursor->addMonth() : $cursor->addDay();
                }
            }

            foreach ($orders as $order) {
                $dt = Carbon::parse($order->created_at)->timezone($tz);
                $key = $isSingleDay ? $dt->format('H') : ($byMonth ? $dt->format('Y-m') : $dt->format('Y-m-d'));
                if (!isset($buckets[$key])) {
                    continue;
                }

                $method = strtolower(trim((string) ($order->payment_method ?? '')));
                $status = strtolower(trim((string) ($order->status ?? '')));
                $paymentStatus = strtolower(trim((string) ($order->payment_status ?? '')));
                $amount = (float) ($order->total_amount ?? 0);
                $isCancelled = in_array($status, self::CANCELLED_STATUSES, true);

                if (in_array($method, ['cod', 'cash'], true)) {
                    $buckets[$key][$isCancelled ? 'cod_cancelled' : 'cod_valid'] += $amount;
                } elseif ($method === 'razorpay') {
                    $isPaidValid = !$isCancelled && $paymentStatus === 'paid';
                    $buckets[$key][$isPaidValid ? 'razorpay_valid' : 'razorpay_cancelled'] += $amount;
                }
            }

            $values = array_values($buckets);

            return [
                'labels' => array_values($labels),
                'granularity' => $isSingleDay ? 'hour' : ($byMonth ? 'month' : 'day'),
                'date_label' => $this->formatRangeLabel($start, $end),
                'cod_valid' => array_map(fn (array $b) => round($b['cod_valid'], 2), $values),
                'razorpay_valid' => array_map(fn (array $b) => round($b['razorpay_valid'], 2), $values),
                'cod_cancelled' => array_map(fn (array $b) => round($b['cod_cancelled'], 2), $values),
                'razorpay_cancelled' => array_map(fn (array $b) => round($b['razorpay_cancelled'], 2), $values),
            ];
        });
    }

    /**
     * Success (valid) vs Cancelled/Declined/Refunded vs Unpaid Razorpay breakdown (single SQL aggregate).
     *
     * @return array{
     *     success_orders: int,
     *     success_revenue: float,
     *     cancelled_orders: int,
     *     cancelled_revenue: float,
     *     unpaid_razorpay_orders: int,
     *     unpaid_razorpay_revenue: float,
     *     total_orders: int,
     *     cancellation_rate_percent: float
     * }
     */
    public function getSuccessVsCancelBreakdown(?Carbon $start, ?Carbon $end, array $filters = []): array
    {
        return $this->memoize('success_vs_cancel', $start, $end, $filters, function () use ($start, $end, $filters): array {
            $cancelledList = "'" . implode("','", self::CANCELLED_STATUSES) . "'";
            $unpaidCond = "(LOWER(COALESCE(orders.payment_method, '')) = 'razorpay' AND LOWER(COALESCE(orders.payment_status, '')) != 'paid')";
            $cancelledCond = "(LOWER(COALESCE(orders.status, '')) IN ({$cancelledList}))";

            $row = $this->baseOrderQuery($start, $end, $filters)
                ->selectRaw("
                    COUNT(*) as total_orders,
                    SUM(CASE WHEN {$unpaidCond} THEN 1 ELSE 0 END) as unpaid_razorpay_orders,
                    COALESCE(SUM(CASE WHEN {$unpaidCond} THEN COALESCE(orders.total_amount, 0) ELSE 0 END), 0) as unpaid_razorpay_revenue,
                    SUM(CASE WHEN NOT {$unpaidCond} AND {$cancelledCond} THEN 1 ELSE 0 END) as cancelled_orders,
                    COALESCE(SUM(CASE WHEN NOT {$unpaidCond} AND {$cancelledCond} THEN COALESCE(orders.total_amount, 0) ELSE 0 END), 0) as cancelled_revenue,
                    SUM(CASE WHEN NOT {$unpaidCond} AND NOT {$cancelledCond} THEN 1 ELSE 0 END) as success_orders,
                    COALESCE(SUM(CASE WHEN NOT {$unpaidCond} AND NOT {$cancelledCond} THEN COALESCE(orders.total_amount, 0) ELSE 0 END), 0) as success_revenue
                ")
                ->toBase()
                ->first();

            $successOrders = (int) ($row->success_orders ?? 0);
            $cancelledOrders = (int) ($row->cancelled_orders ?? 0);
            $placedDenominator = $successOrders + $cancelledOrders;

            return [
                'success_orders' => $successOrders,
                'success_revenue' => round((float) ($row->success_revenue ?? 0), 2),
                'cancelled_orders' => $cancelledOrders,
                'cancelled_revenue' => round((float) ($row->cancelled_revenue ?? 0), 2),
                'unpaid_razorpay_orders' => (int) ($row->unpaid_razorpay_orders ?? 0),
                'unpaid_razorpay_revenue' => round((float) ($row->unpaid_razorpay_revenue ?? 0), 2),
                'total_orders' => (int) ($row->total_orders ?? 0),
                'cancellation_rate_percent' => $placedDenominator > 0
                    ? round(($cancelledOrders / $placedDenominator) * 100, 1)
                    : 0.0,
            ];
        });
    }

    /**
     * Repeat vs New customer orders and revenue within the selected date range.
     *
     * @return array{
     *     new_orders: int,
     *     new_revenue: float,
     *     repeat_orders: int,
     *     repeat_revenue: float,
     *     new_customers: int,
     *     repeat_customers: int,
     *     total_customers: int,
     *     returning_customer_rate: float
     * }
     */
    public function getCustomerRetentionBreakdown(?Carbon $start, ?Carbon $end, array $filters = []): array
    {
        return $this->memoize('retention', $start, $end, $filters, function () use ($start, $end, $filters): array {
            $ordersInPeriod = $this->validOrderQuery($start, $end, $filters)
                ->select(['orders.id', 'orders.user_id', 'orders.email', 'orders.customer_phone', 'orders.total_amount', 'orders.created_at'])
                ->orderBy('orders.created_at')
                ->orderBy('orders.id')
                ->toBase()
                ->get();

            if ($ordersInPeriod->isEmpty()) {
                return [
                    'new_orders' => 0,
                    'new_revenue' => 0.0,
                    'repeat_orders' => 0,
                    'repeat_revenue' => 0.0,
                    'new_customers' => 0,
                    'repeat_customers' => 0,
                    'total_customers' => 0,
                    'returning_customer_rate' => 0.0,
                ];
            }

            $userIds = $ordersInPeriod->pluck('user_id')->filter()->unique()->values()->all();
            $emails = $ordersInPeriod
                ->filter(fn ($o) => empty($o->user_id) && !empty($o->email))
                ->map(fn ($o) => strtolower(trim((string) $o->email)))
                ->unique()
                ->values()
                ->all();
            $phones = $ordersInPeriod
                ->filter(fn ($o) => empty($o->user_id) && empty($o->email) && !empty($o->customer_phone))
                ->map(fn ($o) => $this->normalizePhone((string) $o->customer_phone))
                ->filter()
                ->unique()
                ->values()
                ->all();

            $priorKeys = [];
            if ($start !== null && (!empty($userIds) || !empty($emails) || !empty($phones))) {
                $priorOrders = Order::validForReports()
                    ->where('created_at', '<', $start)
                    ->where(function (Builder $q) use ($userIds, $emails, $phones) {
                        if (!empty($userIds)) {
                            $q->orWhereIn('user_id', $userIds);
                        }
                        if (!empty($emails)) {
                            $q->orWhereIn(DB::raw('LOWER(email)'), $emails);
                        }
                        if (!empty($phones)) {
                            foreach ($phones as $phone) {
                                $q->orWhere('customer_phone', 'like', '%' . $phone);
                            }
                        }
                    })
                    ->select(['user_id', 'email', 'customer_phone'])
                    ->distinct()
                    ->toBase()
                    ->get();

                foreach ($priorOrders as $prior) {
                    $key = $this->resolveCustomerIdentityKey($prior);
                    if ($key !== null) {
                        $priorKeys[$key] = true;
                    }
                }
            }

            $seenInPeriod = [];
            $newOrders = 0;
            $newRevenue = 0.0;
            $repeatOrders = 0;
            $repeatRevenue = 0.0;
            $customerTypes = [];

            foreach ($ordersInPeriod as $order) {
                $key = $this->resolveCustomerIdentityKey($order) ?? ('order:' . $order->id);
                $amount = (float) ($order->total_amount ?? 0);

                $isRepeat = isset($priorKeys[$key]) || isset($seenInPeriod[$key]);
                $seenInPeriod[$key] = true;

                if ($isRepeat) {
                    $repeatOrders++;
                    $repeatRevenue += $amount;
                    $customerTypes[$key] = 'repeat';
                } else {
                    $newOrders++;
                    $newRevenue += $amount;
                    $customerTypes[$key] ??= 'new';
                }
            }

            $repeatCustomers = count(array_filter($customerTypes, fn (string $type) => $type === 'repeat'));
            $newCustomers = count($customerTypes) - $repeatCustomers;
            $totalCustomers = count($customerTypes);

            return [
                'new_orders' => $newOrders,
                'new_revenue' => round($newRevenue, 2),
                'repeat_orders' => $repeatOrders,
                'repeat_revenue' => round($repeatRevenue, 2),
                'new_customers' => $newCustomers,
                'repeat_customers' => $repeatCustomers,
                'total_customers' => $totalCustomers,
                'returning_customer_rate' => $totalCustomers > 0
                    ? round(($repeatCustomers / $totalCustomers) * 100, 1)
                    : 0.0,
            ];
        });
    }

    /**
     * Cart-to-Order Journey funnel using SQL aggregates on carts & orders tables.
     *
     * @return array{
     *     carts_created: int,
     *     abandoned_carts: int,
     *     reminders_sent: int,
     *     recovered_orders: int,
     *     orders_placed: int,
     *     confirmed_on_call: int,
     *     shipped_orders: int,
     *     completed_orders: int,
     *     cancelled_orders: int
     * }
     */
    public function getCartToOrderJourney(?Carbon $start, ?Carbon $end, array $filters = []): array
    {
        return $this->memoize('journey', $start, $end, $filters, function () use ($start, $end, $filters): array {
            $cartsQuery = Cart::query();
            if ($start && $end) {
                $cartsQuery->whereBetween('created_at', [$start, $end]);
            }

            $cartRow = $cartsQuery->selectRaw('
                COUNT(*) as carts_created,
                SUM(CASE WHEN abandoned_at IS NOT NULL THEN 1 ELSE 0 END) as abandoned_carts,
                SUM(CASE WHEN reminder_sent_count > 0 THEN 1 ELSE 0 END) as reminders_sent,
                SUM(CASE WHEN recovered_order_id IS NOT NULL THEN 1 ELSE 0 END) as recovered_orders
            ')->toBase()->first();

            $cancelledList = "'" . implode("','", self::CANCELLED_STATUSES) . "'";
            $unpaidCond = "(LOWER(COALESCE(orders.payment_method, '')) = 'razorpay' AND LOWER(COALESCE(orders.payment_status, '')) != 'paid')";
            $cancelledCond = "(LOWER(COALESCE(orders.status, '')) IN ({$cancelledList}))";
            $validCond = "(NOT {$unpaidCond} AND NOT {$cancelledCond})";
            $confirmedStatus = Order::CALL_STATUS_CONFIRMED;

            $orderRow = $this->baseOrderQuery($start, $end, $filters)
                ->selectRaw("
                    SUM(CASE WHEN NOT {$unpaidCond} THEN 1 ELSE 0 END) as orders_placed,
                    SUM(CASE WHEN NOT {$unpaidCond} AND {$cancelledCond} THEN 1 ELSE 0 END) as cancelled_orders,
                    SUM(CASE WHEN {$validCond} AND LOWER(COALESCE(orders.call_status, '')) = '{$confirmedStatus}' THEN 1 ELSE 0 END) as confirmed_on_call,
                    SUM(CASE WHEN {$validCond} AND LOWER(COALESCE(orders.status, '')) IN ('order_shipped', 'completed') THEN 1 ELSE 0 END) as shipped_orders,
                    SUM(CASE WHEN {$validCond} AND LOWER(COALESCE(orders.status, '')) = 'completed' THEN 1 ELSE 0 END) as completed_orders
                ")
                ->toBase()
                ->first();

            return [
                'carts_created' => (int) ($cartRow->carts_created ?? 0),
                'abandoned_carts' => (int) ($cartRow->abandoned_carts ?? 0),
                'reminders_sent' => (int) ($cartRow->reminders_sent ?? 0),
                'recovered_orders' => (int) ($cartRow->recovered_orders ?? 0),
                'orders_placed' => (int) ($orderRow->orders_placed ?? 0),
                'confirmed_on_call' => (int) ($orderRow->confirmed_on_call ?? 0),
                'shipped_orders' => (int) ($orderRow->shipped_orders ?? 0),
                'completed_orders' => (int) ($orderRow->completed_orders ?? 0),
                'cancelled_orders' => (int) ($orderRow->cancelled_orders ?? 0),
            ];
        });
    }

    /**
     * Apply order scope filter ('valid', 'completed', 'cancelled', 'all') to an orders-joined query.
     */
    public function applyOrderScope(Builder $query, string $orderScope = 'valid', string $table = 'orders'): Builder
    {
        if ($orderScope === 'valid') {
            return Order::applyValidReportFilters($query, $table);
        }

        if ($orderScope === 'completed') {
            return $query->whereRaw("LOWER(COALESCE({$table}.status, '')) = 'completed'");
        }

        if ($orderScope === 'cancelled') {
            return $query->where(function (Builder $q) use ($table) {
                $q->whereIn(DB::raw("LOWER(COALESCE({$table}.status, ''))"), self::CANCELLED_STATUSES)
                    ->orWhere(function (Builder $rz) use ($table) {
                        $rz->whereRaw("LOWER(COALESCE({$table}.payment_method, '')) = 'razorpay'")
                            ->whereRaw("LOWER(COALESCE({$table}.payment_status, '')) != 'paid'");
                    });
            });
        }

        return $query;
    }

    /**
     * Apply common analytics filters (payment_method, has_coupon) to an Order query.
     */
    public function applyCommonFilters(Builder $query, array $filters = [], string $table = 'orders'): Builder
    {
        if (!empty($filters['payment_method']) && $filters['payment_method'] !== 'all') {
            $query->where("{$table}.payment_method", $filters['payment_method']);
        }

        if (array_key_exists('has_coupon', $filters) && $filters['has_coupon'] !== null && $filters['has_coupon'] !== '') {
            $hasCoupon = filter_var($filters['has_coupon'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($hasCoupon === true) {
                $query->whereNotNull("{$table}.coupon_code")->where("{$table}.coupon_code", '!=', '');
            } elseif ($hasCoupon === false) {
                $query->where(function (Builder $q) use ($table) {
                    $q->whereNull("{$table}.coupon_code")->orWhere("{$table}.coupon_code", '');
                });
            }
        }

        return $query;
    }

    protected function memoize(string $prefix, ?Carbon $start, ?Carbon $end, array $filters, callable $resolver): mixed
    {
        $key = $prefix . '|' . ($start?->toIso8601String() ?? 'null') . '|' . ($end?->toIso8601String() ?? 'null') . '|' . json_encode($filters);

        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }

        return $this->memo[$key] = $resolver();
    }

    protected function baseOrderQuery(?Carbon $start, ?Carbon $end, array $filters = []): Builder
    {
        $query = Order::query();

        if ($start && $end) {
            $query->whereBetween('orders.created_at', [$start, $end]);
        }

        return $this->applyCommonFilters($query, $filters, 'orders');
    }

    protected function validOrderQuery(?Carbon $start, ?Carbon $end, array $filters = []): Builder
    {
        $query = Order::validForReports('orders');

        if ($start && $end) {
            $query->whereBetween('orders.created_at', [$start, $end]);
        }

        return $this->applyCommonFilters($query, $filters, 'orders');
    }

    protected function validOrderItemQuery(?Carbon $start, ?Carbon $end, array $filters = []): Builder
    {
        $query = OrderItem::query()
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->whereNull('orders.deleted_at')
            ->where(fn (Builder $q) => Order::applyValidReportFilters($q, 'orders'));

        if ($start && $end) {
            $query->whereBetween('orders.created_at', [$start, $end]);
        }

        return $this->applyCommonFilters($query, $filters, 'orders');
    }

    protected function resolvePrimaryCategoryId(mixed $rawCategoryId, ?int $pivotCategoryId): ?int
    {
        if (is_int($rawCategoryId) && $rawCategoryId > 0) {
            return $rawCategoryId;
        }

        if (is_numeric($rawCategoryId) && (int) $rawCategoryId > 0) {
            return (int) $rawCategoryId;
        }

        if (is_array($rawCategoryId) && !empty($rawCategoryId)) {
            $first = reset($rawCategoryId);
            return is_numeric($first) && (int) $first > 0 ? (int) $first : $pivotCategoryId;
        }

        if (is_string($rawCategoryId) && $rawCategoryId !== '') {
            $decoded = json_decode($rawCategoryId, true);
            if (is_array($decoded) && !empty($decoded)) {
                $first = reset($decoded);
                if (is_numeric($first) && (int) $first > 0) {
                    return (int) $first;
                }
            }
        }

        return $pivotCategoryId;
    }

    protected function resolveCustomerIdentityKey(object $order): ?string
    {
        if (!empty($order->user_id)) {
            return 'user:' . (int) $order->user_id;
        }

        if (!empty($order->email)) {
            return 'email:' . strtolower(trim((string) $order->email));
        }

        if (!empty($order->customer_phone)) {
            $digits = $this->normalizePhone((string) $order->customer_phone);
            if ($digits !== '') {
                return 'phone:' . $digits;
            }
        }

        return null;
    }

    protected function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        return strlen($digits) >= 10 ? substr($digits, -10) : $digits;
    }
}
