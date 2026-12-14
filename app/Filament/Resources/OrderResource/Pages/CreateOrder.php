<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Services\RazorpayService;
use App\Services\ShippingCalculationService;
use App\Services\StockService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;

    protected static ?string $title = 'New Order';

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Order {
            $lines = collect($data['items'] ?? [])
                ->filter(fn (array $line) => filled($line['product_id'] ?? null))
                ->values();

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['data.items' => 'Add at least one product to the order.']);
            }

            $productIds = $lines->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->all();
            $products = Product::query()
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $quantitiesByProduct = $lines->groupBy(fn (array $line) => (int) $line['product_id'])
                ->map(fn ($productLines) => (int) $productLines->sum(fn (array $line) => max(1, (int) ($line['quantity'] ?? 1))));

            foreach ($quantitiesByProduct as $productId => $quantity) {
                $product = $products->get($productId);

                if (! $product) {
                    throw ValidationException::withMessages(['data.items' => 'A selected product is no longer available. Refresh the form and try again.']);
                }

                if ((int) $product->quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'data.items' => "Only {$product->quantity} unit(s) of {$product->name} are in stock.",
                    ]);
                }
            }

            $subtotal = 0.0;
            $totalWeight = 0.0;
            $totalQuantity = 0;
            $hasVendorItems = false;

            foreach ($lines as $line) {
                $product = $products->get((int) $line['product_id']);
                $quantity = max(1, (int) ($line['quantity'] ?? 1));
                $subtotal += (float) $product->price * $quantity;
                $totalWeight += (float) ($product->weight ?? 0) * $quantity;
                $totalQuantity += $quantity;
                $hasVendorItems = $hasVendorItems || (bool) $product->vendor_id;
            }

            $shippingMethod = ShippingMethod::query()
                ->where('is_active', true)
                ->where(function ($query) {
                    $query->where('code', 'standard')
                        ->orWhere('name', 'like', '%Standard%');
                })
                ->orderBy('sort_order')
                ->first();

            if (! $shippingMethod) {
                throw ValidationException::withMessages([
                    'data.items' => 'No active Standard Shipping method is configured. Please configure it before creating an order.',
                ]);
            }

            $shippingRate = (float) $shippingMethod->price;
            $shippingAmount = $shippingRate > 0 ? $shippingRate * $totalQuantity : 0.0;
            $isCod = ($data['payment_choice'] ?? null) === 'cod';
            $codAmount = 0.0;

            if ($isCod) {
                $codResult = app(ShippingCalculationService::class)
                    ->calculate($subtotal, $totalWeight, 'cod', null, $hasVendorItems);

                if (! $codResult['is_cod_allowed']) {
                    throw ValidationException::withMessages([
                        'data.payment_choice' => $codResult['cod_rejection_reason'] ?: 'COD is unavailable for this order.',
                    ]);
                }

                $codAmount = (float) $codResult['cod_amount'];
            }

            $paymentStatus = $isCod ? 'pending' : 'paid';
            $orderStatus = $isCod ? 'pending' : 'processing';
            $paymentMethod = $isCod ? 'cod' : ($data['received_payment_method'] ?? 'other');
            $paymentReference = $isCod ? null : trim((string) ($data['payment_reference'] ?? ''));

            $order = Order::create([
                'order_number' => 'TEMP-' . Str::uuid(),
                'order_type' => 'custom_order',
                'email' => $data['email'] ?? null,
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'] ?? null,
                'customer_phone' => trim($data['customer_phone']),
                'address' => $data['address'],
                'address_2' => $data['address_2'] ?? null,
                'city' => $data['city'],
                'district' => $data['district'] ?? null,
                'state' => $data['state'],
                'zip_code' => $data['zip_code'],
                'country' => 'India',
                'subtotal' => round($subtotal, 2),
                'discount_amount' => 0,
                'tax_amount' => 0,
                'shipping_amount' => round($shippingAmount, 2),
                'delivery_amount' => round($codAmount, 2),
                'total_amount' => round($subtotal + $shippingAmount + $codAmount, 2),
                'payment_method' => $paymentMethod,
                'payment_reference' => $paymentReference ?: null,
                'payment_status' => $paymentStatus,
                'status' => $orderStatus,
                'shipping_method' => $shippingMethod->name,
                'call_status' => 'pending',
                'stock_deducted' => false,
            ]);

            $orderNumber = 'OR-' . $order->id;
            if (Order::where('order_number', $orderNumber)->whereKeyNot($order->id)->exists()) {
                $orderNumber .= '-C';
            }
            $order->update(['order_number' => $orderNumber]);

            foreach ($lines as $line) {
                $product = $products->get((int) $line['product_id']);
                $quantity = max(1, (int) ($line['quantity'] ?? 1));
                $unitPrice = (float) $product->price;

                $order->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_image' => $product->image,
                    'quantity' => $quantity,
                    'price' => $unitPrice,
                    'total' => round($unitPrice * $quantity, 2),
                    'product_weight' => $product->weight,
                    'payment_method' => $paymentMethod,
                    'vendor_id' => $product->vendor_id,
                ]);
            }

            app(StockService::class)->deductForOrder($order);

            DB::afterCommit(function () use ($order): void {
                try {
                    $savedOrder = Order::find($order->id);

                    if ($savedOrder) {
                        app(RazorpayService::class)->sendOrderEmailsSafely($savedOrder);
                    }
                } catch (\Throwable $exception) {
                    Log::error("Custom order email dispatch failed for #{$order->order_number}: {$exception->getMessage()}");
                }
            });

            return $order->refresh();
        });
    }
}
