<?php

namespace App\Observers;

use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use App\Services\StockService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class OrderObserver
{
    private const RESTORE_STOCK_STATUSES = ['cancelled', 'declined', 'refunded'];

    public function updated(Order $order): void
    {
        if (! $order->isDirty('status')) {
            return;
        }

        $newStatus = (string) $order->status;
        $oldStatus = (string) $order->getOriginal('status');

        $this->syncStockOnStatusChange($order, $oldStatus, $newStatus);

        $customerEmail = $order->email ?? ($order->customer->email ?? null);
        if ($customerEmail) {
            try {
                Mail::to($customerEmail)->send(new OrderStatusUpdatedMail($order, $newStatus));
            } catch (\Throwable $e) {
                Log::warning("OrderObserver status email sending failed for Order #{$order->order_number}: " . $e->getMessage());
            }
        }
    }

    protected function syncStockOnStatusChange(Order $order, string $oldStatus, string $newStatus): void
    {
        try {
            $stockService = app(StockService::class);

            if (in_array($newStatus, self::RESTORE_STOCK_STATUSES, true)) {
                $stockService->restoreForOrder($order);
                return;
            }

            // Re-deduct stock if an admin moves a cancelled/declined/refunded order back to active
            if (in_array($oldStatus, self::RESTORE_STOCK_STATUSES, true)) {
                $isCod = in_array(strtolower((string) $order->payment_method), ['cod', 'cash_on_delivery'], true);
                if ($isCod || $order->payment_status === 'paid') {
                    $stockService->deductForOrder($order);
                }
            }
        } catch (\Throwable $e) {
            Log::error("OrderObserver stock sync failed for Order #{$order->order_number}: " . $e->getMessage());
        }
    }
}
