<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class StockService
{
    /**
     * Atomically deduct product stock for an order once (idempotent via stock_deducted flag).
     */
    public function deductForOrder(Order $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $lockedOrder || $lockedOrder->stock_deducted) {
                return false;
            }

            $quantitiesByProduct = $this->getOrderQuantitiesByProduct($lockedOrder->id);
            if ($quantitiesByProduct->isNotEmpty()) {
                $products = Product::whereIn('id', $quantitiesByProduct->keys())
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($quantitiesByProduct as $productId => $qty) {
                    $product = $products->get($productId);
                    if (! $product) {
                        continue;
                    }

                    $currentStock = (int) ($product->quantity ?? 0);
                    $product->quantity = max(0, $currentStock - $qty);
                    $product->save();
                }
            }

            $lockedOrder->stock_deducted = true;
            $lockedOrder->saveQuietly();
            $order->stock_deducted = true;

            return true;
        });
    }

    /**
     * Atomically restore product stock for an order if it was previously deducted.
     */
    public function restoreForOrder(Order $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $lockedOrder || ! $lockedOrder->stock_deducted) {
                return false;
            }

            $quantitiesByProduct = $this->getOrderQuantitiesByProduct($lockedOrder->id);
            if ($quantitiesByProduct->isNotEmpty()) {
                $products = Product::whereIn('id', $quantitiesByProduct->keys())
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($quantitiesByProduct as $productId => $qty) {
                    $product = $products->get($productId);
                    if (! $product) {
                        continue;
                    }

                    $currentStock = (int) ($product->quantity ?? 0);
                    $product->quantity = $currentStock + $qty;
                    $product->save();
                }
            }

            $lockedOrder->stock_deducted = false;
            $lockedOrder->saveQuietly();
            $order->stock_deducted = false;

            return true;
        });
    }

    protected function getOrderQuantitiesByProduct(int $orderId)
    {
        return OrderItem::where('order_id', $orderId)
            ->whereNotNull('product_id')
            ->get(['product_id', 'quantity'])
            ->groupBy('product_id')
            ->map(fn ($items): int => (int) $items->sum('quantity'))
            ->filter(fn (int $qty): bool => $qty > 0);
    }
}
