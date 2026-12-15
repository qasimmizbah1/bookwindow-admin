<?php

namespace Tests\Unit;

use App\Models\Cart;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\SalesAnalyticsService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SalesAnalyticsServiceTest extends TestCase
{
    private SalesAnalyticsService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Kolkata']);

        $this->buildTestSchema();
        $this->service = new SalesAnalyticsService();
    }

    private function buildTestSchema(): void
    {
        Schema::dropIfExists('carts');
        Schema::dropIfExists('shipping_details');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('category_product');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->text('category_id')->nullable();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('category_product', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('product_id');
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number')->unique();
            $table->string('email')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('state')->nullable();
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('discount_amount', 10, 2)->default(0);
            $table->decimal('tax_amount', 10, 2)->default(0);
            $table->decimal('shipping_amount', 10, 2)->default(0);
            $table->decimal('delivery_amount', 10, 2)->nullable();
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->string('payment_method')->default('cod');
            $table->string('payment_status')->default('pending');
            $table->string('status')->default('pending');
            $table->string('call_status')->nullable();
            $table->string('coupon_code')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name')->nullable();
            $table->integer('quantity')->default(1);
            $table->decimal('price', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('shipping_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('state')->nullable();
            $table->timestamps();
        });

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('session_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamp('abandoned_at')->nullable();
            $table->timestamp('recovered_at')->nullable();
            $table->unsignedBigInteger('recovered_order_id')->nullable();
            $table->unsignedInteger('reminder_sent_count')->default(0);
            $table->timestamps();
        });
    }

    public function test_resolves_today_weekly_monthly_quarterly_yearly_and_custom_ranges(): void
    {
        $ref = Carbon::create(2026, 12, 15, 14, 30, 0, 'Asia/Kolkata');

        $today = $this->service->resolveDateRange('today', null, null, $ref);
        $this->assertSame('15 Dec 2026', $today['label']);
        $this->assertSame('2026-12-15 00:00:00', $today['start']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-15 23:59:59', $today['end']->format('Y-m-d H:i:s'));

        $weekly = $this->service->resolveDateRange('weekly', null, null, $ref);
        $this->assertSame('14 Dec – 20 Dec 2026', $weekly['label']);

        $monthly = $this->service->resolveDateRange('monthly', null, null, $ref);
        $this->assertSame('01 Dec – 31 Dec 2026', $monthly['label']);

        $quarterly = $this->service->resolveDateRange('quarterly', null, null, $ref);
        $this->assertSame('01 Oct – 31 Dec 2026', $quarterly['label']);

        $yearly = $this->service->resolveDateRange('yearly', null, null, $ref);
        $this->assertSame('01 Jan – 31 Dec 2026', $yearly['label']);

        $custom = $this->service->resolveDateRange(null, '2026-12-10', '2026-12-01', $ref);
        $this->assertSame('custom', $custom['preset']);
        $this->assertSame('01 Dec – 10 Dec 2026', $custom['label']);
    }

    public function test_resolves_previous_period_and_last_year_comparison_ranges(): void
    {
        $ref = Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Kolkata');

        $custom = $this->service->resolveDateRange(null, '2026-12-01', '2026-12-15', $ref);
        $prev = $this->service->resolveComparisonRange($custom, 'previous_period');
        $this->assertSame('16 Nov – 30 Nov 2026', $prev['label']);

        $lastYear = $this->service->resolveComparisonRange($custom, 'last_year');
        $this->assertSame('01 Dec – 15 Dec 2025', $lastYear['label']);

        $monthly = $this->service->resolveDateRange('monthly', null, null, $ref);
        $prevMonth = $this->service->resolveComparisonRange($monthly, 'previous_period');
        $this->assertSame('01 Nov – 30 Nov 2026', $prevMonth['label']);
    }

    public function test_computes_gross_net_sales_and_all_phase_one_breakdowns(): void
    {
        $upsc = Category::create(['name' => 'UPSC Books', 'slug' => 'upsc']);
        $ssc = Category::create(['name' => 'SSC Books', 'slug' => 'ssc']);

        $p1 = Product::create(['name' => 'Polity', 'category_id' => [(string) $upsc->id], 'price' => 500]);
        $p2 = Product::create(['name' => 'Maths', 'category_id' => [(string) $ssc->id], 'price' => 300]);

        // Prior order before December so user_id 10 is a repeat customer in December
        Order::forceCreate([
            'order_number' => 'BW-OLD-1',
            'user_id' => 10,
            'email' => 'repeat@example.com',
            'state' => 'Rajasthan',
            'subtotal' => 400,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'shipping_amount' => 40,
            'total_amount' => 440,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'status' => 'completed',
            'created_at' => '2026-11-20 12:00:00',
        ]);

        // Dec Order 1: Valid COD repeat customer
        $o1 = Order::forceCreate([
            'order_number' => 'BW-101',
            'user_id' => 10,
            'email' => 'repeat@example.com',
            'state' => 'rajasthan',
            'subtotal' => 1000,
            'discount_amount' => 100,
            'tax_amount' => 0,
            'shipping_amount' => 50,
            'total_amount' => 950,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'status' => 'completed',
            'call_status' => Order::CALL_STATUS_CONFIRMED,
            'coupon_code' => 'SAVE100',
            'created_at' => '2026-12-05 11:00:00',
        ]);
        OrderItem::create(['order_id' => $o1->id, 'product_id' => $p1->id, 'quantity' => 2, 'price' => 500, 'total' => 1000]);

        // Dec Order 2: Valid Paid Razorpay new customer (with state in shipping_details fallback)
        $o2 = Order::forceCreate([
            'order_number' => 'BW-102',
            'user_id' => 20,
            'email' => 'new@example.com',
            'state' => null,
            'subtotal' => 300,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 300,
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'status' => 'order_shipped',
            'created_at' => '2026-12-10 15:00:00',
        ]);
        DB::table('shipping_details')->insert(['order_id' => $o2->id, 'state' => 'Delhi', 'created_at' => now(), 'updated_at' => now()]);
        OrderItem::create(['order_id' => $o2->id, 'product_id' => $p2->id, 'quantity' => 1, 'price' => 300, 'total' => 300]);

        // Dec Order 3: Cancelled COD order (should count in reversals & cancel count)
        Order::forceCreate([
            'order_number' => 'BW-103',
            'user_id' => 30,
            'email' => 'cancel@example.com',
            'state' => 'Uttar Pradesh',
            'subtotal' => 500,
            'discount_amount' => 50,
            'tax_amount' => 0,
            'shipping_amount' => 40,
            'total_amount' => 490,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'status' => 'cancelled',
            'created_at' => '2026-12-11 10:00:00',
        ]);

        // Dec Order 4: Unpaid Razorpay checkout attempt (excluded from valid & gross)
        Order::forceCreate([
            'order_number' => 'BW-104',
            'user_id' => 40,
            'email' => 'unpaid@example.com',
            'subtotal' => 700,
            'total_amount' => 700,
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'status' => 'pending',
            'created_at' => '2026-12-12 10:00:00',
        ]);

        // Carts for journey funnel
        Cart::forceCreate(['session_id' => 's1', 'created_at' => '2026-12-05 10:00:00']);
        Cart::forceCreate([
            'session_id' => 's2',
            'abandoned_at' => '2026-12-06 11:00:00',
            'reminder_sent_count' => 1,
            'recovered_order_id' => $o2->id,
            'created_at' => '2026-12-06 10:00:00',
        ]);

        $start = Carbon::parse('2026-12-01', 'Asia/Kolkata')->startOfDay();
        $end = Carbon::parse('2026-12-15', 'Asia/Kolkata')->endOfDay();

        // 1. Gross vs Net Breakdown
        $breakdown = $this->service->getSalesBreakdown($start, $end);
        $this->assertSame(1800.0, $breakdown['gross_sales']); // 1000 + 300 + 500
        $this->assertSame(150.0, $breakdown['discounts']);    // 100 + 0 + 50
        $this->assertSame(450.0, $breakdown['sales_reversals']); // 500 - 50
        $this->assertSame(1200.0, $breakdown['net_sales']);   // 1800 - 150 - 450
        $this->assertSame(50.0, $breakdown['shipping_charges']);
        $this->assertSame(1250.0, $breakdown['total_sales']); // 950 + 300
        $this->assertSame(2, $breakdown['valid_orders']);
        $this->assertSame(1, $breakdown['cancelled_orders']);
        $this->assertSame(1, $breakdown['unpaid_razorpay_orders']);

        // 2. Category Sales
        $categories = $this->service->getCategorySales($start, $end);
        $this->assertCount(2, $categories);
        $this->assertSame('UPSC Books', $categories[0]['category_name']);
        $this->assertSame(1000.0, $categories[0]['revenue']);

        // 3. State-wise Orders
        $states = $this->service->getStateWiseOrders($start, $end);
        $this->assertSame('Rajasthan', $states[0]['state']);
        $this->assertSame(950.0, $states[0]['revenue']);
        $this->assertSame('Delhi', $states[1]['state']);

        // 4. COD vs Razor Pay (including cancelled & unpaid counts)
        $payments = $this->service->getPaymentMethodBreakdown($start, $end);
        $this->assertSame(1, $payments['cod']['orders_count']);
        $this->assertSame(950.0, $payments['cod']['revenue']);
        $this->assertSame(1, $payments['cod']['cancelled_orders']);
        $this->assertSame(490.0, $payments['cod']['cancelled_revenue']);
        $this->assertSame(1, $payments['razorpay']['orders_count']);
        $this->assertSame(300.0, $payments['razorpay']['revenue']);
        $this->assertSame(1, $payments['razorpay']['unpaid_orders']);
        $this->assertSame(700.0, $payments['razorpay']['unpaid_revenue']);
        $this->assertSame(1, $payments['total_cancelled_orders']);

        // 5. Success vs Cancel
        $statusBreakdown = $this->service->getSuccessVsCancelBreakdown($start, $end);
        $this->assertSame(2, $statusBreakdown['success_orders']);
        $this->assertSame(1, $statusBreakdown['cancelled_orders']);
        $this->assertSame(1, $statusBreakdown['unpaid_razorpay_orders']);
        $this->assertSame(33.3, $statusBreakdown['cancellation_rate_percent']);

        // 6. Repeat vs New Customer
        $retention = $this->service->getCustomerRetentionBreakdown($start, $end);
        $this->assertSame(1, $retention['repeat_orders']);
        $this->assertSame(1, $retention['new_orders']);
        $this->assertSame(50.0, $retention['returning_customer_rate']);

        // 7. Cart-to-Order Journey
        $journey = $this->service->getCartToOrderJourney($start, $end);
        $this->assertSame(2, $journey['carts_created']);
        $this->assertSame(1, $journey['abandoned_carts']);
        $this->assertSame(1, $journey['reminders_sent']);
        $this->assertSame(1, $journey['recovered_orders']);
        $this->assertSame(3, $journey['orders_placed']);
        $this->assertSame(1, $journey['confirmed_on_call']);
        $this->assertSame(2, $journey['shipped_orders']); // 1 order_shipped + 1 completed
        $this->assertSame(1, $journey['completed_orders']);
        $this->assertSame(1, $journey['cancelled_orders']);

        // 8. Sales Over Time (multi-day daily + single-day hourly)
        $series = $this->service->getSalesOverTime($start, $end);
        $this->assertCount(15, $series['labels']);
        $this->assertSame('day', $series['granularity']);
        $this->assertSame(1250.0, array_sum($series['revenue']));
        $this->assertSame(2, array_sum($series['orders']));

        $singleDayStart = Carbon::parse('2026-12-05', 'Asia/Kolkata')->startOfDay();
        $singleDayEnd = Carbon::parse('2026-12-05', 'Asia/Kolkata')->endOfDay();
        $hourlySeries = $this->service->getSalesOverTime($singleDayStart, $singleDayEnd);
        $this->assertSame('hour', $hourlySeries['granularity']);
        $this->assertCount(24, $hourlySeries['labels']);
        $this->assertSame(950.0, array_sum($hourlySeries['revenue']));

        // 9. Quick Period Overview Cards
        $ref = Carbon::create(2026, 12, 15, 12, 0, 0, 'Asia/Kolkata');
        $cards = $this->service->getPeriodOverviewCards($ref);
        $this->assertSame('15 Dec 2026', $cards['today']['date_label']);
        $this->assertSame('14 Dec – 20 Dec 2026', $cards['weekly']['date_label']);
        $this->assertSame('01 Dec – 31 Dec 2026', $cards['monthly']['date_label']);
        $this->assertSame(2, $cards['monthly']['orders_count']);
        $this->assertSame(1250.0, $cards['monthly']['revenue']);

        // 10. Date-Range Report Export (Valid vs Cancelled)
        $validExport = new \App\Exports\SalesAnalyticsReportExport($start, $end, 'valid', []);
        $validRows = $validExport->query()->get();
        $this->assertCount(2, $validRows);
        $mapped = $validExport->map($validRows->first());
        $this->assertSame('BW-102', $mapped[0]);
        $this->assertSame('Delhi', $mapped[5]);
        $this->assertSame('Razor Pay', $mapped[6]);

        $cancelledExport = new \App\Exports\SalesAnalyticsReportExport($start, $end, 'cancelled', []);
        $this->assertCount(2, $cancelledExport->query()->get()); // 1 cancelled + 1 unpaid razorpay

        // 11. Payment Method Time Series (Valid & Cancelled for COD and Razor Pay)
        $paymentSeries = $this->service->getPaymentMethodTimeSeries($start, $end);
        $this->assertCount(15, $paymentSeries['labels']);
        $this->assertSame(950.0, array_sum($paymentSeries['cod_valid']));
        $this->assertSame(300.0, array_sum($paymentSeries['razorpay_valid']));
        $this->assertSame(490.0, array_sum($paymentSeries['cod_cancelled']));
        $this->assertSame(700.0, array_sum($paymentSeries['razorpay_cancelled']));

        // 12. Shared Order Scope Filter Helper
        $this->assertSame(2, $this->service->applyOrderScope(Order::whereBetween('created_at', [$start, $end]), 'valid')->count());
        $this->assertSame(1, $this->service->applyOrderScope(Order::whereBetween('created_at', [$start, $end]), 'completed')->count());
        $this->assertSame(2, $this->service->applyOrderScope(Order::whereBetween('created_at', [$start, $end]), 'cancelled')->count());
        $this->assertSame(4, $this->service->applyOrderScope(Order::whereBetween('created_at', [$start, $end]), 'all')->count());
    }
}
