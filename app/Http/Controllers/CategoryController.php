<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    /** Publik: daftar kategori (opsional active_only=true). */
    public function index(Request $request)
    {
        $q = Category::withCount('products');

        if ($request->boolean('active_only')) {
            $q->whereHas('products', fn ($query) => $query->where('is_active', true));
        }

        return response()->json([
            'success' => true,
            'data'    => $q->orderBy('id')->get(),
        ]);
    }

    /** Owner: tambah kategori baru. */
    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        $category = Category::create(['nama' => trim($data['nama'])]);

        return response()->json([
            'success' => true,
            'message' => 'Kategori berhasil ditambahkan.',
            'data'    => $category->loadCount('products'),
        ], 201);
    }

    /** Owner: ubah nama kategori. */
    public function update(Request $request, Category $category)
    {
        $data = $request->validate($this->rules($category->id));

        $category->update(['nama' => trim($data['nama'])]);

        return response()->json([
            'success' => true,
            'message' => 'Kategori berhasil diperbarui.',
            'data'    => $category->fresh()->loadCount('products'),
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

        $category->delete();

        return response()->json([
            'success' => true,
            'message' => 'Kategori berhasil dihapus',
        ]);
    }

    private function rules(?int $ignoreId = null): array
    {
        return [
            'nama' => [
                'required',
                'string',
                'min:2',
                'max:40',
                function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId) {
                    $q = Category::whereRaw('LOWER(nama) = ?', [mb_strtolower(trim((string) $value))]);
                    if ($ignoreId !== null) {
                        $q->where('id', '!=', $ignoreId);
                    }
                    if ($q->exists()) {
                        $fail('Nama kategori sudah digunakan.');
                    }
                },
            ],
        ];
    }
}
