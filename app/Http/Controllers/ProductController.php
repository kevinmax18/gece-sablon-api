<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\CategoryColor;
use App\Models\CategorySize;
use App\Models\Product;
use App\Models\ProductAudit;
use App\Rules\NoHtml;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ProductController extends Controller
{
    private const RELATIONS = [
        'kategori',
        'materials',
        'colors.categoryColor',
        'sizes.categorySize',
    ];

    /** Publik: katalog untuk tamu dan pelanggan (hanya produk aktif). */
    public function index(Request $request)
    {
        $q = Product::with(self::RELATIONS)->where('is_active', true);

        if ($request->filled('category_id')) {
            $q->where('category_id', (int) $request->query('category_id'));
        } elseif ($request->filled('category')) {
            $categoryId = $this->resolveCategoryIdBySlug((string) $request->query('category'));
            if ($categoryId) {
                $q->where('category_id', $categoryId);
            } else {
                $q->where('id', '<', 0);
            }
        }
        if ($request->filled('search')) {
            $search = mb_substr((string) $request->query('search'), 0, 100);
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $q->where('name', 'like', '%'.$escaped.'%');
        }

        return response()->json(['success' => true, 'data' => $q->orderBy('name')->get()]);
    }

    public function show(Product $product)
    {
        return response()->json(['success' => true, 'data' => $product->load(self::RELATIONS)]);
    }

    /** Owner: semua produk termasuk yang nonaktif. */
    public function ownerIndex()
    {
        return response()->json([
            'success' => true,
            'data'    => Product::with(self::RELATIONS)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->mapLegacyCategory($request);
        $data = $this->validateProduct($request);

        $product = DB::transaction(function () use ($data) {
            $product = Product::create($this->productFields($data));
            $this->syncChildren($product, $data, (int) $data['category_id']);

            return $product;
        });

        $this->recordAudit($request, $product, 'CREATE', [
            'nama'        => ['lama' => null, 'baru' => $product->name],
            'harga_dasar' => ['lama' => null, 'baru' => (int) $product->base_price],
            'aktif'       => ['lama' => null, 'baru' => (bool) $product->is_active],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Produk dibuat.',
            'data'    => $product->load(self::RELATIONS),
        ], 201);
    }

    public function update(Request $request, Product $product)
    {
        $this->mapLegacyCategory($request);
        $data = $this->validateProduct($request, $product);

        $targetCategoryId = (int) ($data['category_id'] ?? $product->category_id);
        $old = [
            'nama'        => $product->name,
            'harga_dasar' => (int) $product->base_price,
            'aktif'       => (bool) $product->is_active,
        ];

        DB::transaction(function () use ($product, $data, $targetCategoryId) {
            $product->update($this->productFields($data));
            $this->syncChildren($product, $data, $targetCategoryId);
        });

        $fresh = $product->fresh();
        $this->recordAudit($request, $fresh, 'UPDATE', [
            'nama'        => ['lama' => $old['nama'], 'baru' => $fresh->name],
            'harga_dasar' => ['lama' => $old['harga_dasar'], 'baru' => (int) $fresh->base_price],
            'aktif'       => ['lama' => $old['aktif'], 'baru' => (bool) $fresh->is_active],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Produk diperbarui.',
            'data'    => $fresh->load(self::RELATIONS),
        ]);
    }

    public function destroy(Request $request, Product $product)
    {
        $this->recordAudit($request, $product, 'DELETE', [
            'nama'        => ['lama' => $product->name, 'baru' => null],
            'harga_dasar' => ['lama' => (int) $product->base_price, 'baru' => null],
            'aktif'       => ['lama' => (bool) $product->is_active, 'baru' => null],
        ]);

        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }

        $product->delete();

        return response()->json(['success' => true, 'message' => 'Produk dihapus.']);
    }

    public function uploadImage(Request $request, Product $product)
    {
        $request->validate([
            'image' => 'bail|required|file|mimes:jpg,jpeg,png,webp|mimetypes:image/jpeg,image/png,image/webp|max:10240',
        ]);

        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }

        $path = $request->file('image')->store('products', 'public');
        $product->update(['image_path' => $path]);
        $this->recordAudit($request, $product, 'IMAGE_SET');

        return response()->json([
            'success' => true,
            'data'    => [
                'id'         => $product->id,
                'image_path' => $product->image_path,
            ],
        ]);
    }

    public function destroyImage(Request $request, Product $product)
    {
        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
            $product->update(['image_path' => null]);
        }

        $this->recordAudit($request, $product, 'IMAGE_DELETE');

        return response()->json([
            'success' => true,
            'message' => 'Gambar produk berhasil dihapus',
        ]);
    }

    private function recordAudit(Request $request, Product $product, string $aksi, ?array $perubahan = null): void
    {
        $user = $request->user();

        ProductAudit::create([
            'product_id'  => $product->id,
            'nama_produk' => $product->name,
            'user_id'     => $user?->id,
            'role'        => $user?->role ?? 'unknown',
            'aksi'        => $aksi,
            'perubahan'   => $perubahan,
            'created_at'  => now(),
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

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        $partial = $product !== null;
        $reqRules = $partial ? ['sometimes', 'required'] : ['required'];
        $req      = $partial ? 'sometimes|required' : 'required';

        $validator = Validator::make($request->all(), [
            'name'                    => [...$reqRules, 'string', 'max:120', NoHtml::strict()],
            'category_id'             => $req.'|integer|exists:categories,id',
            'material'                => ['nullable', 'string', 'max:150', NoHtml::strict()],
            'description'             => ['nullable', 'string', NoHtml::longText()],
            'base_price'              => $req.'|integer|min:0',
            'is_active'               => 'sometimes|boolean',
            'materials'               => 'sometimes|array',
            'materials.*.name'        => ['required', 'string', 'max:80', NoHtml::strict()],
            'materials.*.extra_price' => 'nullable|integer|min:0',
            'materials.*.is_default'  => 'nullable|boolean',
            'color_ids'               => $req.'|array|min:1',
            'color_ids.*'             => 'required|integer|distinct',
            'sizes'                   => $req.'|array|min:1',
            'sizes.*.size_id'         => 'required|integer|distinct',
            'sizes.*.extra_price'     => 'nullable|integer|min:0|max:10000000',
        ]);

        $validator->after(function ($v) use ($request, $product) {
            $targetCategoryId = (int) ($request->input('category_id') ?? $product?->category_id ?? 0);
            $categoryChanged  = $product !== null
                && $request->filled('category_id')
                && (int) $request->input('category_id') !== (int) $product->category_id;

            if ($categoryChanged) {
                if (! $request->has('color_ids')) {
                    $v->errors()->add('color_ids', 'Warna wajib dipilih ulang saat mengganti kategori produk.');
                }
                if (! $request->has('sizes')) {
                    $v->errors()->add('sizes', 'Ukuran wajib dipilih ulang saat mengganti kategori produk.');
                }
            }

            if ($targetCategoryId <= 0 || ! Category::where('id', $targetCategoryId)->exists()) {
                return;
            }

            $colorIds = $request->input('color_ids');
            if (is_array($colorIds) && count($colorIds) > 0 && ! $v->errors()->has('color_ids.*')) {
                $uniqueColorIds = array_values(array_unique(array_map('intval', $colorIds)));
                $matchedColors  = CategoryColor::where('category_id', $targetCategoryId)
                    ->whereIn('id', $uniqueColorIds)
                    ->count();

                if ($matchedColors !== count($uniqueColorIds)) {
                    $v->errors()->add('color_ids', 'Semua warna harus milik kategori produk yang dipilih.');
                }
            }

            $sizes = $request->input('sizes');
            if (is_array($sizes) && count($sizes) > 0 && ! $v->errors()->has('sizes.*.size_id')) {
                $sizeIds = collect($sizes)->pluck('size_id')->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique()->values()->all();
                if (count($sizeIds) > 0) {
                    $matchedSizes = CategorySize::where('category_id', $targetCategoryId)
                        ->whereIn('id', $sizeIds)
                        ->count();

                    if ($matchedSizes !== count($sizeIds)) {
                        $v->errors()->add('sizes', 'Semua ukuran harus milik kategori produk yang dipilih.');
                    }
                }
            }
        });

        return $validator->validate();
    }

    private function productFields(array $data): array
    {
        return collect($data)->only([
            'name', 'category_id', 'material', 'description', 'base_price', 'is_active',
        ])->all();
    }

    /** Anak (bahan, warna, ukuran) hanya diganti bila dikirim. */
    private function syncChildren(Product $product, array $data, int $targetCategoryId): void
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

        if (isset($data['color_ids'])) {
            $categoryColors = CategoryColor::where('category_id', $targetCategoryId)
                ->whereIn('id', $data['color_ids'])
                ->get()
                ->keyBy('id');

            $product->colors()->delete();
            foreach ($data['color_ids'] as $colorId) {
                $cc = $categoryColors->get((int) $colorId);
                if ($cc) {
                    $product->colors()->create([
                        'category_color_id' => $cc->id,
                        'name'              => $cc->nama,
                        'hex'               => $cc->hex,
                    ]);
                }
            }
        }

        if (isset($data['sizes'])) {
            $sizeIds = collect($data['sizes'])->pluck('size_id')->all();
            $categorySizes = CategorySize::where('category_id', $targetCategoryId)
                ->whereIn('id', $sizeIds)
                ->get()
                ->keyBy('id');

            $product->sizes()->delete();
            foreach ($data['sizes'] as $s) {
                $cs = $categorySizes->get((int) $s['size_id']);
                if ($cs) {
                    $product->sizes()->create([
                        'category_size_id' => $cs->id,
                        'label'            => $cs->label,
                        'extra_price'      => (int) ($s['extra_price'] ?? 0),
                    ]);
                }
            }
        }
    }
}
