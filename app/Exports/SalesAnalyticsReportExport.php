<?php

namespace App\Exports;

use App\Models\Order;
use App\Services\SalesAnalyticsService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class SalesAnalyticsReportExport implements FromQuery, WithHeadings, WithMapping
{
    public function __construct(
        protected ?Carbon $start = null,
        protected ?Carbon $end = null,
        protected string $orderScope = 'valid',
        protected array $filters = [],
    ) {}

    public function query(): Builder
    {
        $query = Order::query()
            ->with(['customername', 'shippingDetail'])
            ->orderByDesc('orders.created_at');

        if ($this->start && $this->end) {
            $query->whereBetween('orders.created_at', [$this->start, $this->end]);
        }

        if ($this->orderScope === 'valid') {
            Order::applyValidReportFilters($query, 'orders');
        } elseif ($this->orderScope === 'cancelled') {
            $query->where(function (Builder $q) {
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

        app(SalesAnalyticsService::class)->applyCommonFilters($query, $this->filters, 'orders');

        return $query;
    }

    public function headings(): array
    {
        return [
            'Order #',
            'Order Date',
            'Customer Name',
            'Email',
            'Phone',
            'State',
            'Payment Method',
            'Payment Status',
            'Order Status',
            'Coupon Code',
            'Subtotal (INR)',
            'Discount (INR)',
            'Shipping (INR)',
            'Tax (INR)',
            'Total Amount (INR)',
        ];
    }

    /**
     * @param  Order  $order
     */
    public function map($order): array
    {
        $customerName = trim(
            ($order->customername?->first_name ?? $order->first_name ?? '') . ' ' .
            ($order->customername?->last_name ?? $order->last_name ?? '')
        );

        $state = trim((string) ($order->state ?: ($order->shippingDetail?->state ?? '')));

        return [
            $order->order_number ?: ('#' . $order->id),
            $order->created_at?->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d H:i:s'),
            $customerName !== '' ? $customerName : 'N/A',
            $order->email ?: ($order->customername?->email ?? ''),
            $order->customer_phone ?: ($order->customername?->phone ?? ''),
            $state !== '' ? ucwords(strtolower($state)) : 'Unknown',
            match (strtolower((string) $order->payment_method)) {
                'cod' => 'COD',
                'razorpay' => 'Razor Pay',
                default => (string) $order->payment_method,
            },
            ucfirst((string) ($order->payment_status ?? 'pending')),
            ucfirst(str_replace('_', ' ', (string) ($order->status ?? ''))),
            $order->coupon_code ?: 'None',
            number_format((float) ($order->subtotal ?? 0), 2, '.', ''),
            number_format((float) ($order->discount_amount ?? 0), 2, '.', ''),
            number_format((float) ($order->shipping_amount ?? 0) + (float) ($order->delivery_amount ?? 0), 2, '.', ''),
            number_format((float) ($order->tax_amount ?? 0), 2, '.', ''),
            number_format((float) ($order->total_amount ?? 0), 2, '.', ''),
        ];
    }
}
