<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->text('value')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        $now = now();
        $defaults = [
            ['key' => 'nama_workshop',   'value' => 'GeCe Screen Printing',                           'updated_at' => $now],
            ['key' => 'no_whatsapp',     'value' => '081200000000',                                   'updated_at' => $now],
            ['key' => 'alamat',          'value' => 'Alamat workshop belum diisi',                    'updated_at' => $now],
            ['key' => 'jam_operasional', 'value' => 'Senin - Sabtu, 09.00 - 17.00 WITA',              'updated_at' => $now],
            ['key' => 'email',           'value' => 'gece.sablon@example.com',                        'updated_at' => $now],
            ['key' => 'tautan_peta',     'value' => 'https://maps.google.com/?q=GeCe+Screen+Printing', 'updated_at' => $now],
            ['key' => 'instagram',       'value' => '@gecesablon',                                    'updated_at' => $now],
        ];

        DB::table('workshop_settings')->insert($defaults);
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_settings');
    }
};
