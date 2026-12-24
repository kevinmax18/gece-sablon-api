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

            foreach ($staffIds as $userId) {
                $notification = Notification::create([
                    'user_id'  => $userId,
                    'type'     => 'ORDER_NEW',
                    'data'     => ['order_code' => $order->code],
                    'order_id' => $order->id,
                ]);

                $this->dispatchPush($userId, [
                    'type'            => 'ORDER_NEW',
                    'order_code'      => $order->code,
                    'order_id'        => $order->id,
                    'notification_id' => $notification->id,
                ]);
            }
        });
    }

    public function notifyOrderStatus(Order $order, string $oldStatus, string $newStatus): void
    {
        if ($oldStatus === $newStatus || !$order->user_id) {
            return;
        }

        $this->safeRun(function () use ($order, $newStatus) {
            $type = $newStatus === 'DIBATALKAN' ? 'ORDER_CANCELLED' : 'ORDER_STATUS';

            $notification = Notification::create([
                'user_id'  => $order->user_id,
                'type'     => $type,
                'data'     => [
                    'order_code' => $order->code,
                    'status'     => $newStatus,
                ],
                'order_id' => $order->id,
            ]);

            $this->dispatchPush((int) $order->user_id, [
                'type'            => $type,
                'order_code'      => $order->code,
                'order_id'        => $order->id,
                'status'          => $newStatus,
                'notification_id' => $notification->id,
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

            foreach ($staffIds as $userId) {
                $notification = Notification::create([
                    'user_id'  => $userId,
                    'type'     => 'STOCK_LOW',
                    'data'     => [
                        'item_name' => $item->name,
                        'jumlah'    => $item->quantity,
                    ],
                    'order_id' => null,
                ]);

                $this->dispatchPush($userId, [
                    'type'            => 'STOCK_LOW',
                    'item_name'       => $item->name,
                    'jumlah'          => $item->quantity,
                    'notification_id' => $notification->id,
                ]);
            }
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

    /** @param array<string, mixed> $payload */
    private function dispatchPush(int $userId, array $payload): void
    {
        dispatch(static function () use ($userId, $payload) {
            app(FcmSender::class)->sendToUser($userId, $payload);
        })->afterResponse();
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
