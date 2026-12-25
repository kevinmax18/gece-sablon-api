<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('orders') || ! Schema::hasColumn('orders', 'user_id')) {
            return;
        }

        $foreignKeys = Schema::getForeignKeys('orders');

        Schema::table('orders', function (Blueprint $table) use ($foreignKeys) {
            foreach ($foreignKeys as $fk) {
                $columns = $fk['columns'] ?? [];
                if ($columns === ['user_id'] && ! empty($fk['name'])) {
                    $table->dropForeign($fk['name']);
                }
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('orders') || ! Schema::hasColumn('orders', 'user_id')) {
            return;
        }

        $foreignKeys = Schema::getForeignKeys('orders');

        Schema::table('orders', function (Blueprint $table) use ($foreignKeys) {
            foreach ($foreignKeys as $fk) {
                $columns = $fk['columns'] ?? [];
                if ($columns === ['user_id'] && ! empty($fk['name'])) {
                    $table->dropForeign($fk['name']);
                }
            }
        });
    }
};
