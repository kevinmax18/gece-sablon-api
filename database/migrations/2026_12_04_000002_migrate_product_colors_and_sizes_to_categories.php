<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private const STANDARD_SIZE_LABELS = [
        'S', 'M', 'L', 'XL', '2XL', '3XL', '4XL', '5XL', 'XXL', 'XXXL',
    ];

    public function up(): void
    {
        $now = now();

        // 1. Migrasi warna produk ke category_colors (gabung per kategori, nama case-insensitive).
        $colorMap = []; // [category_id][lower_nama] => ['id' => int, 'hex' => string]

        $productColors = DB::table('product_colors')
            ->join('products', 'products.id', '=', 'product_colors.product_id')
            ->select('product_colors.id', 'product_colors.product_id', 'product_colors.name', 'product_colors.hex', 'products.category_id')
            ->orderBy('product_colors.id')
            ->get();

        foreach ($productColors as $row) {
            $nama = trim((string) $row->name);
            $key  = mb_strtolower($nama);
            $hex  = strtoupper(trim((string) $row->hex));
            if ($hex !== '' && $hex[0] !== '#') {
                $hex = '#'.$hex;
            }

            if (! isset($colorMap[$row->category_id][$key])) {
                $existing = DB::table('category_colors')
                    ->where('category_id', $row->category_id)
                    ->whereRaw('LOWER(nama) = ?', [$key])
                    ->first();

                if ($existing) {
                    $colorId = $existing->id;
                    $firstHex = strtoupper((string) $existing->hex);
                } else {
                    $colorId = DB::table('category_colors')->insertGetId([
                        'category_id' => $row->category_id,
                        'nama'        => $nama,
                        'hex'         => $hex,
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ]);
                    $firstHex = $hex;
                }

                $colorMap[$row->category_id][$key] = [
                    'id'  => $colorId,
                    'hex' => $firstHex,
                ];
            } else {
                $firstHex = $colorMap[$row->category_id][$key]['hex'];
                if ($hex !== $firstHex) {
                    Log::warning("Migrasi warna kategori: konflik hex pada kategori {$row->category_id} warna '{$nama}' (pakai {$firstHex}, abaikan {$hex}).");
                }
            }

            DB::table('product_colors')
                ->where('id', $row->id)
                ->update(['category_color_id' => $colorMap[$row->category_id][$key]['id']]);
        }

        // 2. Migrasi ukuran produk ke category_sizes (gabung per kategori, label huruf besar).
        $sizeMap = []; // [category_id][upper_label] => int

        $productSizes = DB::table('product_sizes')
            ->join('products', 'products.id', '=', 'product_sizes.product_id')
            ->select('product_sizes.id', 'product_sizes.product_id', 'product_sizes.label', 'products.category_id')
            ->orderBy('product_sizes.id')
            ->get();

        foreach ($productSizes as $row) {
            $label = strtoupper(trim((string) $row->label));

            if (! in_array($label, self::STANDARD_SIZE_LABELS, true)) {
                Log::warning("Migrasi ukuran kategori: label '{$label}' pada produk {$row->product_id} (kategori {$row->category_id}) berada di luar daftar standar.");
            }

            if (! isset($sizeMap[$row->category_id][$label])) {
                $existing = DB::table('category_sizes')
                    ->where('category_id', $row->category_id)
                    ->whereRaw('UPPER(label) = ?', [$label])
                    ->first();

                if ($existing) {
                    $sizeId = $existing->id;
                } else {
                    $sizeId = DB::table('category_sizes')->insertGetId([
                        'category_id'    => $row->category_id,
                        'label'          => $label,
                        'lebar_badan'    => null,
                        'panjang_badan'  => null,
                        'lengan_pendek'  => null,
                        'lengan_panjang' => null,
                        'lebar_bawah'    => null,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ]);
                }

                $sizeMap[$row->category_id][$label] = $sizeId;
            }

            DB::table('product_sizes')
                ->where('id', $row->id)
                ->update(['category_size_id' => $sizeMap[$row->category_id][$label]]);
        }
    }

    public function down(): void
    {
        DB::table('product_colors')->update(['category_color_id' => null]);
        DB::table('product_sizes')->update(['category_size_id' => null]);
        DB::table('category_colors')->delete();
        DB::table('category_sizes')->delete();
    }
};
