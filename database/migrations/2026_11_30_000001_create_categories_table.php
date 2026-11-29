<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 40)->unique('idx_categories_nama');
            $table->timestamps();
        });

        $now = now();
        DB::table('categories')->insert([
            ['nama' => 'Kaos Custom', 'created_at' => $now, 'updated_at' => $now],
            ['nama' => 'Kaos Oversize', 'created_at' => $now, 'updated_at' => $now],
            ['nama' => 'Baju Polo', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
