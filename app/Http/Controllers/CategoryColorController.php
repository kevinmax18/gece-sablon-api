<?php

namespace App\Http\Controllers;

use App\Http\Requests\CategoryColorRequest;
use App\Models\Category;
use App\Models\CategoryColor;

class CategoryColorController extends Controller
{
    /** Owner: tambah warna pada kategori. */
    public function store(CategoryColorRequest $request, Category $category)
    {
        $data = $request->validated();

        $color = $category->colors()->create([
            'nama' => $data['nama'],
            'hex'  => $data['hex'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Warna kategori berhasil ditambahkan.',
            'data'    => $color,
        ], 201);
    }

    /** Owner: ubah warna pada kategori. */
    public function update(CategoryColorRequest $request, Category $category, CategoryColor $color)
    {
        if ($color->category_id !== $category->id) {
            return response()->json([
                'success' => false,
                'message' => 'Warna kategori tidak ditemukan.',
            ], 404);
        }

        $data = $request->validated();
        $color->update([
            'nama' => $data['nama'],
            'hex'  => $data['hex'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Warna kategori berhasil diperbarui.',
            'data'    => $color->fresh(),
        ]);
    }

    /** Owner: hapus warna pada kategori (ditolak 409 jika dipakai produk). */
    public function destroy(Category $category, CategoryColor $color)
    {
        if ($color->category_id !== $category->id) {
            return response()->json([
                'success' => false,
                'message' => 'Warna kategori tidak ditemukan.',
            ], 404);
        }

        $count = $color->productColors()->distinct('product_id')->count('product_id');

        if ($count > 0) {
            return response()->json([
                'success'       => false,
                'message'       => "Warna tidak dapat dihapus karena masih digunakan oleh {$count} produk.",
                'code'          => 'CATEGORY_COLOR_IN_USE',
                'product_count' => $count,
            ], 409);
        }

        $color->delete();

        return response()->json([
            'success' => true,
            'message' => 'Warna kategori berhasil dihapus',
        ]);
    }
}
