<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('idx_products_cat_active');
            $table->unsignedBigInteger('category_id')->nullable(false)->change();
            $table->foreign('category_id')->references('id')->on('categories')->restrictOnDelete();
            $table->index(['category_id', 'is_active'], 'idx_products_category_active');
            $table->dropColumn('category');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->enum('category', ['kaos_custom', 'kaos_oversize', 'baju_polo'])
                ->default('kaos_custom')
                ->after('name');
        });

        $map = [
            'Kaos Custom'   => 'kaos_custom',
            'Kaos Oversize' => 'kaos_oversize',
            'Baju Polo'     => 'baju_polo',
        ];

        $categories = DB::table('categories')->pluck('id', 'nama');
        foreach ($map as $nama => $slug) {
            if (isset($categories[$nama])) {
                DB::table('products')
                    ->where('category_id', $categories[$nama])
                    ->update(['category' => $slug]);
            }
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropIndex('idx_products_category_active');
            $table->unsignedBigInteger('category_id')->nullable()->change();
            $table->index(['category', 'is_active'], 'idx_products_cat_active');
        });
    }
};
