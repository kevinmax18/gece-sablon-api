<?php

namespace App\Http\Controllers;

use App\Http\Requests\CategoryRequest;
use App\Models\Category;
use App\Models\CategorySize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CategoryController extends Controller
{
    private const COUNT_RELATIONS = [
        'products as product_count',
        'colors as color_count',
        'sizes as size_count',
    ];

    /** Publik: daftar kategori (opsional active_only=true). */
    public function index(Request $request)
    {
        $q = Category::withCount(self::COUNT_RELATIONS);

        if ($request->boolean('active_only')) {
            $q->whereHas('products', fn ($query) => $query->where('is_active', true));
        }

        return response()->json([
            'success' => true,
            'data'    => $q->orderBy('id')->get(),
        ]);
    }

    /** Publik: detail kategori beserta warna dan ukuran. */
    public function show(Category $category)
    {
        $category->loadCount(self::COUNT_RELATIONS)->load('colors');
        $category->setRelation('sizes', CategorySize::sortCollection($category->sizes()->get()));

        return response()->json([
            'success' => true,
            'data'    => $category,
        ]);
    }

    /** Owner: tambah kategori baru. */
    public function store(CategoryRequest $request)
    {
        $data = $request->validated();

        $category = Category::create([
            'nama'           => $data['nama'],
            'catatan_ukuran' => $data['catatan_ukuran'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Kategori berhasil ditambahkan.',
            'data'    => $category->loadCount(self::COUNT_RELATIONS),
        ], 201);
    }

    /** Owner: ubah nama / catatan_ukuran kategori. */
    public function update(CategoryRequest $request, Category $category)
    {
        $data = $request->validated();

        $payload = ['nama' => $data['nama']];
        if ($request->exists('catatan_ukuran')) {
            $payload['catatan_ukuran'] = $data['catatan_ukuran'] ?? null;
        }

        $category->update($payload);

        return response()->json([
            'success' => true,
            'message' => 'Kategori berhasil diperbarui.',
            'data'    => $category->fresh()->loadCount(self::COUNT_RELATIONS),
        ]);
    }

    /** Owner: hapus kategori (ditolak 409 jika masih dipakai produk). */
    public function destroy(Category $category)
    {
        $count = $category->products()->count();

        if ($count > 0) {
            return response()->json([
                'success'       => false,
                'message'       => "Kategori tidak dapat dihapus karena masih digunakan oleh {$count} produk.",
                'code'          => 'CATEGORY_IN_USE',
                'product_count' => $count,
            ], 409);
        }

        DB::transaction(function () use ($category) {
            $category->colors()->delete();
            $category->sizes()->delete();
            $category->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Kategori berhasil dihapus',
        ]);
    }
}
