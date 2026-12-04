<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $ciCollation = DB::getDriverName() === 'sqlite' ? 'NOCASE' : 'utf8mb4_unicode_ci';

        Schema::table('categories', function (Blueprint $table) {
            $table->string('catatan_ukuran', 120)->nullable()->after('nama');
        });

        Schema::create('category_colors', function (Blueprint $table) use ($ciCollation) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('nama', 40)->collation($ciCollation);
            $table->char('hex', 7);
            $table->timestamps();

            $table->unique(['category_id', 'nama'], 'idx_category_colors_category_nama');
            $table->foreign('category_id')
                ->references('id')
                ->on('categories')
                ->cascadeOnDelete();
        });

        Schema::create('category_sizes', function (Blueprint $table) use ($ciCollation) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('label', 10)->collation($ciCollation);
            $table->unsignedSmallInteger('lebar_badan')->nullable();
            $table->unsignedSmallInteger('panjang_badan')->nullable();
            $table->unsignedSmallInteger('lengan_pendek')->nullable();
            $table->unsignedSmallInteger('lengan_panjang')->nullable();
            $table->unsignedSmallInteger('lebar_bawah')->nullable();
            $table->timestamps();

            $table->unique(['category_id', 'label'], 'idx_category_sizes_category_label');
            $table->foreign('category_id')
                ->references('id')
                ->on('categories')
                ->cascadeOnDelete();
        });

        Schema::table('product_colors', function (Blueprint $table) {
            $table->unsignedBigInteger('category_color_id')->nullable()->after('product_id');
            $table->foreign('category_color_id')
                ->references('id')
                ->on('category_colors')
                ->restrictOnDelete();
        });

        Schema::table('product_sizes', function (Blueprint $table) {
            $table->unsignedBigInteger('category_size_id')->nullable()->after('product_id');
            $table->foreign('category_size_id')
                ->references('id')
                ->on('category_sizes')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_sizes', function (Blueprint $table) {
            $table->dropForeign(['category_size_id']);
            $table->dropColumn('category_size_id');
        });

        Schema::table('product_colors', function (Blueprint $table) {
            $table->dropForeign(['category_color_id']);
            $table->dropColumn('category_color_id');
        });

        Schema::dropIfExists('category_sizes');
        Schema::dropIfExists('category_colors');

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('catatan_ukuran');
        });
    }
};
