<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('print_sizes')) {
            Schema::create('print_sizes', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 30)->unique();
                $table->string('keterangan', 80)->nullable();
                $table->unsignedInteger('urutan')->default(0);
                $table->boolean('aktif')->default(true);
                $table->timestamps();

                $table->index(['aktif', 'urutan']);
            });
        }

        if (DB::table('print_sizes')->count() === 0) {
            $now = now();
            DB::table('print_sizes')->insert([
                [
                    'nama'       => 'Kecil',
                    'keterangan' => null,
                    'urutan'     => 1,
                    'aktif'      => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'nama'       => 'Sedang',
                    'keterangan' => null,
                    'urutan'     => 2,
                    'aktif'      => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'nama'       => 'Besar',
                    'keterangan' => null,
                    'urutan'     => 3,
                    'aktif'      => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        if (Schema::hasTable('order_items')) {
            Schema::table('order_items', function (Blueprint $table) {
                if (! Schema::hasColumn('order_items', 'print_size_id')) {
                    $table->unsignedBigInteger('print_size_id')->nullable()->after('size_label');
                    $table->foreign('print_size_id')
                        ->references('id')
                        ->on('print_sizes')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('order_items', 'ukuran_sablon')) {
                    $table->string('ukuran_sablon', 30)->nullable()->after('print_size_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_items')) {
            $foreignKeys = Schema::getForeignKeys('order_items');

            Schema::table('order_items', function (Blueprint $table) use ($foreignKeys) {
                foreach ($foreignKeys as $fk) {
                    $columns = $fk['columns'] ?? [];
                    if ($columns === ['print_size_id'] && ! empty($fk['name'])) {
                        $table->dropForeign($fk['name']);
                    }
                }
            });

            Schema::table('order_items', function (Blueprint $table) {
                $drop = [];
                if (Schema::hasColumn('order_items', 'ukuran_sablon')) {
                    $drop[] = 'ukuran_sablon';
                }
                if (Schema::hasColumn('order_items', 'print_size_id')) {
                    $drop[] = 'print_size_id';
                }
                if ($drop !== []) {
                    $table->dropColumn($drop);
                }
            });
        }

        Schema::dropIfExists('print_sizes');
    }
};
