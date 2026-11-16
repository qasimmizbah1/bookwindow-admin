<?php

namespace App\Http\Controllers\Api;

use App\Models\Order;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class OrderApiController extends Controller
{
            public function show($orderNumber)
            {
            
            $order = DB::table('orders')
                ->where('order_number', $orderNumber)
                ->first();

            if (!$order) {
                return response()->json(['message' => 'Order not found'], 404);
            }

           
            $items = DB::table('order_items')
                ->where('order_id', $order->id)
                ->join('products', 'order_items.product_id', '=', 'products.id')
                ->select(
                    'order_items.*',
                    'products.name as product_name',
                    'products.image as product_image'  // Assuming 'image' is the field in products table
                )
                ->get();

           
            $customer = DB::table('customers')
                ->where('id', $order->user_id)
                ->first();

            return response()->json([
                'data' => [
                    'order' => $order,
                    'items' => $items,
                    'customer' => $customer,
                ]
            ]);
            }

                    public function userOrders($user_id)
            {
            // Get all orders for the user
            $orders = DB::table('orders')
                ->where('user_id', $user_id)
                ->get();

            if ($orders->isEmpty()) {
                return response()->json(['message' => 'No orders found for this user'], 404);
            }

            $result = [];

            foreach ($orders as $order) {
                // Get items for each order
                $items = DB::table('order_items')
                    ->where('order_id', $order->id)
                    ->join('products', 'order_items.product_id', '=', 'products.id')
                    ->select(
                        'order_items.*',
                        'products.name as product_name',
                        'products.image as product_image'
                    )
                    ->get();

                // Add each order to the result array
                $result['orders'][] = [
                        
                        'order_details' => $order,
                        'items' => $items
                        
                    
                ];
            }

            return response()->json([
                'data' => $result
            ]);
            }

    public function cancelOrder(Request $request)
    {
        $request->validate([
            'order_number' => 'required',
            'reason' => 'required|string|max:500',
        ]);

        $user = auth('customer')->user();
        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthorized. Please login to continue.'
            ], 401);
        }

        $cleanOrderNum = trim(str_replace('OR-', '', $request->order_number));

        $order = Order::where(function ($query) use ($request, $cleanOrderNum) {
                $query->where('order_number', $request->order_number)
                      ->orWhere('order_number', 'OR-' . $cleanOrderNum)
                      ->orWhere('order_number', $cleanOrderNum)
                      ->orWhere('id', $cleanOrderNum);
            })
            ->where('user_id', $user->id)
            ->first();

        if (!$order) {
            return response()->json([
                'status' => false,
                'message' => 'Order not found.'
            ], 404);
        }

        $currentStatus = strtolower(trim($order->status));

        // Shipping Guard: Cannot cancel if shipped, completed, or delivered
        if (in_array($currentStatus, ['order_shipped', 'shipped', 'completed', 'delivered']) || str_contains($currentStatus, 'ship') || str_contains($currentStatus, 'deliver')) {
            return response()->json([
                'status' => false,
                'message' => 'Order cannot be cancelled because it has already been shipped or completed.'
            ], 422);
        }

        // Already cancelled or refunded guard (including payment_cancelled, failed, declined, refunded)
        if (in_array($currentStatus, ['cancelled', 'payment_cancelled', 'declined', 'failed', 'refunded']) || str_contains($currentStatus, 'cancel') || str_contains($currentStatus, 'refund')) {
            return response()->json([
                'status' => false,
                'message' => 'This order cannot be cancelled as its status is ' . $order->status . '.'
            ], 422);
        }

        // Update order status
        $order->status = 'cancelled';
        $order->cancelled_by = 'customer';
        $order->cancellation_reason = $request->reason;
        $order->save();

        return response()->json([
            'status' => true,
            'message' => 'Order cancelled successfully.',
            'data' => [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'cancelled_by' => $order->cancelled_by,
                'cancellation_reason' => $order->cancellation_reason,
            ]
        ]);
    }

    /**
     * Get order details by customer phone number.
     * Protected for WhatsApp Bot integration via API Key.
     * Sanitizes input to match the last 10 digits across orders, customer, and shipping details.
     */
    public function ordersByPhone(Request $request, $phone)
    {
        // 1. Security Check: Validate WhatsApp API Key
        $configuredKey = config('services.whatsapp.api_key') 
            ?: env('WHATSAPP_API_KEY') 
            ?: 'bw_wa_sec_9f82d1c7a54b3e6a81c0d4f2e9b7a1c5';

        $providedKey = $request->header('X-API-KEY')
            ?? $request->bearerToken()
            ?? $request->query('api_key');

        if (empty($configuredKey) || empty($providedKey) || !hash_equals((string) $configuredKey, (string) $providedKey)) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthorized. Missing or invalid API key.',
                'total_orders' => 0,
                'orders' => [],
            ], 401);
        }

        // 2. Extract digits only from phone
        $digits = preg_replace('/\D/', '', (string) $phone);

        if (empty($digits) || strlen($digits) < 10) {
            return response()->json([
                'status' => false,
                'message' => 'Please provide a valid 10-digit phone number.',
                'total_orders' => 0,
                'orders' => [],
            ], 400);
        }

        $last10 = substr($digits, -10);

        // 3. Fetch matching orders with eager loading
        $orders = Order::with(['items.product', 'customer', 'shippingDetail'])
            ->where(function ($query) use ($last10) {
                $query->where('customer_phone', 'LIKE', '%' . $last10)
                      ->orWhereHas('customer', function ($q) use ($last10) {
                          $q->where('phone', 'LIKE', '%' . $last10);
                      })
                      ->orWhereHas('shippingDetail', function ($q) use ($last10) {
                          $q->where('phone', 'LIKE', '%' . $last10);
                      });
            })
            ->orderBy('id', 'desc')
            ->get();

        if ($orders->isEmpty()) {
            return response()->json([
                'status' => true,
                'message' => 'No orders found for this phone number.',
                'total_orders' => 0,
                'orders' => [],
            ], 200);
        }

        $formattedOrders = $orders->map(function ($order) {
            $shippingDetail = $order->shippingDetail;

            $firstName = $order->first_name ?: ($shippingDetail->first_name ?? ($order->customer->first_name ?? ''));
            $lastName = $order->last_name ?: ($shippingDetail->last_name ?? ($order->customer->last_name ?? ''));
            $fullName = trim($firstName . ' ' . $lastName);

            $phone = $order->customer_phone ?: ($shippingDetail->phone ?? ($order->customer->phone ?? ''));
            $email = $order->email ?: ($shippingDetail->email ?? ($order->customer->email ?? ''));

            $address = $order->address ?: ($shippingDetail->address ?? '');
            $address2 = $order->address_2 ?? null;
            $city = $order->city ?: ($shippingDetail->city ?? '');
            $district = $order->district ?: ($shippingDetail->district ?? '');
            $state = $order->state ?: ($shippingDetail->state ?? '');
            $zipCode = $order->zip_code ?: ($shippingDetail->postal_code ?? '');
            $country = $order->country ?: ($shippingDetail->country ?? 'India');

            $courierPartner = $order->courier_partner;
            $trackingId = $order->tracking_id;
            $trackingUrl = $this->getTrackingUrl($courierPartner, $trackingId);

            $items = $order->items->map(function ($item) {
                $product = $item->product;
                $imagePath = $item->product_image ?: ($product->image ?? null);

                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name ?: ($product->name ?? 'Book'),
                    'product_slug' => $product->slug ?? null,
                    'product_image' => $this->formatImageUrl($imagePath),
                    'author' => $product->author ?? null,
                    'book_language' => $product->book_language ?? null,
                    'price' => (float) $item->price,
                    'quantity' => (int) $item->quantity,
                    'total' => (float) ($item->total ?? ($item->price * $item->quantity)),
                ];
            });

            // Ready-made text message for WhatsApp Bot reply
            $itemsSummary = $items->map(function ($it, $idx) {
                return ($idx + 1) . '. ' . $it['product_name'] . ' (Qty: ' . $it['quantity'] . ') - ₹' . number_format($it['total'], 2);
            })->implode("\n");

            $trackingText = $trackingId
                ? "🚚 *Courier:* " . ($courierPartner ?: 'Standard Courier') . "\n📦 *Tracking ID:* {$trackingId}" . ($trackingUrl ? "\n🔗 *Track Link:* {$trackingUrl}" : "")
                : "🚚 *Tracking:* Shipment details will be updated once dispatched.";

            $whatsappMessage = "📚 *Order #{$order->order_number}*\n"
                . "📅 *Date:* " . ($order->created_at?->format('d M Y, h:i A') ?? 'N/A') . "\n"
                . "📌 *Status:* " . ucfirst(str_replace('_', ' ', (string) $order->status)) . "\n"
                . "💳 *Payment:* " . ucfirst((string) $order->payment_status) . " (" . strtoupper((string) ($order->payment_method ?? 'COD')) . ")\n"
                . "💰 *Total Amount:* ₹" . number_format((float) $order->total_amount, 2) . "\n\n"
                . "📖 *Items:*\n" . $itemsSummary . "\n\n"
                . $trackingText;

            return [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'payment_method' => $order->payment_method,
                'currency' => 'INR',
                'total_amount' => (float) $order->total_amount,
                'subtotal' => (float) $order->subtotal,
                'discount_amount' => (float) ($order->discount_amount ?? 0),
                'shipping_amount' => (float) ($order->shipping_amount ?? 0),
                'tax_amount' => (float) ($order->tax_amount ?? 0),
                'coupon_code' => $order->coupon_code,
                'created_at' => $order->created_at?->toIso8601String(),
                'order_date' => $order->created_at?->format('d M Y, h:i A'),
                'whatsapp_message' => $whatsappMessage,
                'tracking' => [
                    'courier_partner' => $courierPartner,
                    'tracking_id' => $trackingId,
                    'tracking_url' => $trackingUrl,
                ],
                'shipping_address' => [
                    'name' => $fullName,
                    'phone' => Order::formatPhoneNumber($phone),
                    'email' => $email,
                    'address' => $address,
                    'address_2' => $address2,
                    'city' => $city,
                    'district' => $district,
                    'state' => $state,
                    'zip_code' => $zipCode,
                    'country' => $country,
                ],
                'customer' => [
                    'user_id' => $order->user_id,
                    'name' => $fullName,
                    'email' => $email,
                    'phone' => Order::formatPhoneNumber($phone),
                ],
                'items_count' => $items->count(),
                'items' => $items,
            ];
        });

        return response()->json([
            'status' => true,
            'total_orders' => $formattedOrders->count(),
            'orders' => $formattedOrders,
        ]);
    }

    /**
     * Build full public URL for product image.
     */
    private function formatImageUrl(?string $image): ?string
    {
        if (empty($image)) {
            return null;
        }

        if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://')) {
            return $image;
        }

        $cleanPath = ltrim($image, '/');

        if (str_starts_with($cleanPath, 'storage/app/public/')) {
            return url($cleanPath);
        }

        if (str_starts_with($cleanPath, 'storage/')) {
            return url($cleanPath);
        }

        return url('storage/app/public/' . $cleanPath);
    }

    /**
     * Generate direct tracking URL for known Indian courier partners.
     */
    private function getTrackingUrl(?string $partner, ?string $trackingId): ?string
    {
        if (empty($trackingId)) {
            return null;
        }

        $partnerLower = strtolower(trim($partner ?? ''));

        if (str_contains($partnerLower, 'delhivery')) {
            return 'https://www.delhivery.com/track/package/' . urlencode($trackingId);
        }
        if (str_contains($partnerLower, 'dtdc')) {
            return 'https://www.dtdc.in/tracking.asp?tracking_no=' . urlencode($trackingId);
        }
        if (str_contains($partnerLower, 'india post') || str_contains($partnerLower, 'speed post') || str_contains($partnerLower, 'post')) {
            return 'https://www.indiapost.gov.in/_layouts/15/dpt.ept.trackndtrace/tracking.aspx';
        }
        if (str_contains($partnerLower, 'bluedart') || str_contains($partnerLower, 'blue dart')) {
            return 'https://www.bluedart.com/tracking?trackNumber=' . urlencode($trackingId);
        }
        if (str_contains($partnerLower, 'ekart')) {
            return 'https://ekartlogistics.com/shipmenttrack/' . urlencode($trackingId);
        }
        if (str_contains($partnerLower, 'xpressbees')) {
            return 'https://www.xpressbees.com/shipment/tracking?awb=' . urlencode($trackingId);
        }
        if (str_contains($partnerLower, 'shadowfax')) {
            return 'https://tracker.shadowfax.in/#/track/' . urlencode($trackingId);
        }

        return null;
    }
}