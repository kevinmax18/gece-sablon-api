<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('welcome_slides', function (Blueprint $table) {
            $table->id();
            $table->string('image_path', 255);
            $table->string('judul', 60)->nullable();
            $table->unsignedInteger('urutan')->default(0);
            $table->boolean('aktif')->default(true);
            $table->timestamps();

            $table->index(['aktif', 'urutan'], 'idx_welcome_slides_aktif_urutan');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('welcome_slides');
    }
};
