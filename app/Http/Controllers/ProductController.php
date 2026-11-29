<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    /** Publik: katalog untuk tamu dan pelanggan (hanya produk aktif). */
    public function index(Request $request)
    {
        $q = Product::with(['kategori', 'materials', 'colors', 'sizes'])->where('is_active', true);

        if ($request->filled('category_id')) {
            $q->where('category_id', $request->query('category_id'));
        } elseif ($request->filled('category')) {
            $categoryId = $this->resolveCategoryIdBySlug((string) $request->query('category'));
            if ($categoryId) {
                $q->where('category_id', $categoryId);
            } else {
                $q->whereRaw('1 = 0');
            }
        }
        if ($request->filled('search')) {
            $q->where('name', 'like', '%'.$request->query('search').'%');
        }

        return response()->json(['success' => true, 'data' => $q->orderBy('name')->get()]);
    }

    public function show(Product $product)
    {
        return response()->json(['success' => true, 'data' => $product->load(['kategori', 'materials', 'colors', 'sizes'])]);
    }

    /** Owner: semua produk termasuk yang nonaktif. */
    public function ownerIndex()
    {
        return response()->json([
            'success' => true,
            'data'    => Product::with(['kategori', 'materials', 'colors', 'sizes'])->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->mapLegacyCategory($request);
        $data = $request->validate($this->rules());

        $product = DB::transaction(function () use ($data) {
            $product = Product::create($this->productFields($data));
            $this->syncChildren($product, $data);

            return $product;
        });

        return response()->json([
            'success' => true,
            'message' => 'Produk dibuat.',
            'data'    => $product->load(['kategori', 'materials', 'colors', 'sizes']),
        ], 201);
    }

    public function update(Request $request, Product $product)
    {
        $this->mapLegacyCategory($request);
        $data = $request->validate($this->rules(true));

        DB::transaction(function () use ($product, $data) {
            $product->update($this->productFields($data));
            $this->syncChildren($product, $data);
        });

        return response()->json([
            'success' => true,
            'message' => 'Produk diperbarui.',
            'data'    => $product->fresh()->load(['kategori', 'materials', 'colors', 'sizes']),
        ]);
    }

    public function destroy(Product $product)
    {
        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }

        $product->delete();

        return response()->json(['success' => true, 'message' => 'Produk dihapus.']);
    }

    public function uploadImage(Request $request, Product $product)
    {
        $request->validate([
            'image' => 'required|file|mimes:jpg,jpeg,png,webp|max:10240',
        ]);

        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }

        $path = $request->file('image')->store('products', 'public');
        $product->update(['image_path' => $path]);

        return response()->json([
            'success' => true,
            'data'    => [
                'id'         => $product->id,
                'image_path' => $product->image_path,
            ],
        ]);
    }

    public function destroyImage(Product $product)
    {
        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
            $product->update(['image_path' => null]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Gambar produk berhasil dihapus',
        ]);
    }

    private function mapLegacyCategory(Request $request): void
    {
        if (! $request->filled('category_id') && $request->filled('category')) {
            $request->merge([
                'category_id' => $this->resolveCategoryIdBySlug((string) $request->input('category')),
            ]);
        }
    }

    private function resolveCategoryIdBySlug(string $slug): ?int
    {
        return Category::whereRaw("LOWER(REPLACE(nama, ' ', '_')) = ?", [strtolower(trim($slug))])
            ->value('id');
    }

    private function rules(bool $partial = false): array
    {
        $req = $partial ? 'sometimes|required' : 'required';

        return [
            'name'                  => $req.'|string|max:120',
            'category_id'           => $req.'|integer|exists:categories,id',
            'material'              => 'nullable|string|max:150',
            'description'           => 'nullable|string',
            'base_price'            => $req.'|integer|min:0',
            'is_active'             => 'sometimes|boolean',
            'materials'             => 'sometimes|array',
            'materials.*.name'      => 'required|string|max:80',
            'materials.*.extra_price' => 'nullable|integer|min:0',
            'materials.*.is_default'  => 'nullable|boolean',
            'colors'                => 'sometimes|array',
            'colors.*.name'         => 'required|string|max:50',
            'colors.*.hex'          => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sizes'                 => 'sometimes|array',
            'sizes.*.label'         => 'required|string|max:10',
            'sizes.*.extra_price'   => 'nullable|integer|min:0',
        ];
    }

    private function productFields(array $data): array
    {
        return collect($data)->only([
            'name', 'category_id', 'material', 'description', 'base_price', 'is_active',
        ])->all();
    }

    /** Anak (bahan, warna, ukuran) hanya diganti bila dikirim. */
    private function syncChildren(Product $product, array $data): void
    {
        if (isset($data['materials'])) {
            $product->materials()->delete();
            foreach ($data['materials'] as $m) {
                $product->materials()->create([
                    'name'        => $m['name'],
                    'extra_price' => $m['extra_price'] ?? 0,
                    'is_default'  => $m['is_default'] ?? false,
                ]);
            }
        }
        if (isset($data['colors'])) {
            $product->colors()->delete();
            foreach ($data['colors'] as $c) {
                $product->colors()->create(['name' => $c['name'], 'hex' => $c['hex']]);
            }
        }
        if (isset($data['sizes'])) {
            $product->sizes()->delete();
            foreach ($data['sizes'] as $s) {
                $product->sizes()->create(['label' => $s['label'], 'extra_price' => $s['extra_price'] ?? 0]);
            }
        }
    }
}
