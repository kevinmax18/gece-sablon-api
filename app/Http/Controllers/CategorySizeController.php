<?php

namespace App\Http\Controllers;

use App\Http\Requests\CategorySizeRequest;
use App\Models\Category;
use App\Models\CategorySize;

class CategorySizeController extends Controller
{
    /** Owner: tambah ukuran pada kategori. */
    public function store(CategorySizeRequest $request, Category $category)
    {
        $data = $request->validated();

        $size = $category->sizes()->create([
            'label'          => $data['label'],
            'lebar_badan'    => $data['lebar_badan'],
            'panjang_badan'  => $data['panjang_badan'],
            'lengan_pendek'  => $data['lengan_pendek'] ?? null,
            'lengan_panjang' => $data['lengan_panjang'] ?? null,
            'lebar_bawah'    => $data['lebar_bawah'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Ukuran kategori berhasil ditambahkan.',
            'data'    => $size,
        ], 201);
    }

    /** Owner: ubah ukuran pada kategori. */
    public function update(CategorySizeRequest $request, Category $category, CategorySize $size)
    {
        if ($size->category_id !== $category->id) {
            return response()->json([
                'success' => false,
                'message' => 'Ukuran kategori tidak ditemukan.',
            ], 404);
        }

        $data = $request->validated();
        $size->update([
            'label'          => $data['label'],
            'lebar_badan'    => $data['lebar_badan'],
            'panjang_badan'  => $data['panjang_badan'],
            'lengan_pendek'  => $data['lengan_pendek'] ?? null,
            'lengan_panjang' => $data['lengan_panjang'] ?? null,
            'lebar_bawah'    => $data['lebar_bawah'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Ukuran kategori berhasil diperbarui.',
            'data'    => $size->fresh(),
        ]);
    }

    /** Owner: hapus ukuran pada kategori (ditolak 409 jika dipakai produk). */
    public function destroy(Category $category, CategorySize $size)
    {
        if ($size->category_id !== $category->id) {
            return response()->json([
                'success' => false,
                'message' => 'Ukuran kategori tidak ditemukan.',
            ], 404);
        }

        $count = $size->productSizes()->distinct('product_id')->count('product_id');

        if ($count > 0) {
            return response()->json([
                'success'       => false,
                'message'       => "Ukuran tidak dapat dihapus karena masih digunakan oleh {$count} produk.",
                'code'          => 'CATEGORY_SIZE_IN_USE',
                'product_count' => $count,
            ], 409);
        }

        $size->delete();

        return response()->json([
            'success' => true,
            'message' => 'Ukuran kategori berhasil dihapus',
        ]);
    }
}
