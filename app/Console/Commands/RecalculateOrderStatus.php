<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecalculateOrderStatus extends Command
{
    protected $signature = 'orders:recalculate-status {--dry-run : Tampilkan perubahan tanpa menyimpan ke database}';

    protected $description = 'Hitung ulang status pesanan aktif (DITERIMA..SIAP_DIAMBIL) dari production_stages';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $checked = 0;
        $changed = 0;

        Order::whereIn('status', Order::ACTIVE_PRODUCTION_STATUSES)
            ->orderBy('id')
            ->chunkById(100, function ($orders) use ($dryRun, &$checked, &$changed) {
                foreach ($orders as $order) {
                    $checked++;
                    $oldStatus = $order->status;
                    $newStatus = $order->deriveProductionStatus();

                    if ($oldStatus === $newStatus) {
                        continue;
                    }

                    $changed++;
                    $this->line("{$order->code}: {$oldStatus} -> {$newStatus}");

                    if (! $dryRun) {
                        DB::transaction(function () use ($order, $newStatus) {
                            $order->status = $newStatus;
                            $order->save();
                        });
                    }
                }
            });

        $label = $dryRun ? 'akan diperbarui (dry-run)' : 'diperbarui';
        $this->info("Selesai: {$checked} pesanan diperiksa, {$changed} {$label}.");

        return self::SUCCESS;
    }
}
