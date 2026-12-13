<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Order;
use App\Models\StockItem;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    public function notifyOrderNew(Order $order): void
    {
        $this->safeRun(function () use ($order) {
            $staffIds = $this->activeStaffIds();
            if (empty($staffIds)) {
                return;
            }

            $now = now();
            $rows = array_map(fn (int $userId) => [
                'user_id'    => $userId,
                'type'       => 'ORDER_NEW',
                'data'       => json_encode(['order_code' => $order->code]),
                'order_id'   => $order->id,
                'read_at'    => null,
                'created_at' => $now,
                'updated_at' => $now,
            ], $staffIds);

            Notification::insert($rows);
        });
    }

    public function notifyOrderStatus(Order $order, string $oldStatus, string $newStatus): void
    {
        if ($oldStatus === $newStatus || !$order->user_id) {
            return;
        }

        $this->safeRun(function () use ($order, $newStatus) {
            $type = $newStatus === 'DIBATALKAN' ? 'ORDER_CANCELLED' : 'ORDER_STATUS';

            Notification::create([
                'user_id'  => $order->user_id,
                'type'     => $type,
                'data'     => [
                    'order_code' => $order->code,
                    'status'     => $newStatus,
                ],
                'order_id' => $order->id,
            ]);
        });
    }

    public function notifyStockLow(StockItem $item, bool $wasLow): void
    {
        if ($wasLow || !$this->isStockLow($item)) {
            return;
        }

        $this->safeRun(function () use ($item) {
            $staffIds = $this->activeStaffIds();
            if (empty($staffIds)) {
                return;
            }

            $now = now();
            $rows = array_map(fn (int $userId) => [
                'user_id'    => $userId,
                'type'       => 'STOCK_LOW',
                'data'       => json_encode([
                    'item_name' => $item->name,
                    'jumlah'    => $item->quantity,
                ]),
                'order_id'   => null,
                'read_at'    => null,
                'created_at' => $now,
                'updated_at' => $now,
            ], $staffIds);

            Notification::insert($rows);
        });
    }

    public function isStockLow(StockItem $item): bool
    {
        return $item->min_quantity !== null
            && (float) $item->min_quantity > 0
            && (float) $item->quantity <= (float) $item->min_quantity;
    }

    /** @return array<int, int> */
    private function activeStaffIds(): array
    {
        return User::whereIn('role', ['admin', 'owner'])
            ->where('is_active', true)
            ->pluck('id')
            ->all();
    }

    private function safeRun(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            Log::warning('Gagal membuat notifikasi: '.$e->getMessage());
        }
    }
}
