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
            $table->unsignedBigInteger('category_id')->nullable()->after('name');
        });

        $map = [
            'kaos_custom'   => 'Kaos Custom',
            'kaos_oversize' => 'Kaos Oversize',
            'baju_polo'     => 'Baju Polo',
        ];

        $categories = DB::table('categories')->pluck('id', 'nama');

        foreach ($map as $slug => $nama) {
            if (isset($categories[$nama])) {
                DB::table('products')
                    ->where('category', $slug)
                    ->update(['category_id' => $categories[$nama]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('category_id');
        });
    }
};
