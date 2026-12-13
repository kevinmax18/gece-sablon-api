<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryColor;
use App\Models\CategorySize;
use App\Models\Product;
use App\Models\ProductAudit;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StaffProductTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (
            DB::connection()->getDriverName() !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            $this->markTestSkipped('Tes hanya boleh dijalankan pada SQLite :memory:.');
        }

        $this->createTestSchema();
    }

    private function createTestSchema(): void
    {
        Schema::dropIfExists('product_audits');
        Schema::dropIfExists('product_materials');
        Schema::dropIfExists('product_sizes');
        Schema::dropIfExists('product_colors');
        Schema::dropIfExists('products');
        Schema::dropIfExists('category_sizes');
        Schema::dropIfExists('category_colors');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('customer');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->text('size_note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('category_colors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('nama', 40);
            $table->char('hex', 7);
            $table->timestamps();
        });

        Schema::create('category_sizes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('label', 10);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('material', 150)->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('base_price');
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_materials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('name');
            $table->unsignedInteger('extra_price')->default(0);
            $table->boolean('is_default')->default(false);
        });

        Schema::create('product_colors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('category_color_id');
            $table->string('name')->nullable();
            $table->string('hex', 7)->nullable();
        });

        Schema::create('product_sizes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('category_size_id')->nullable();
            $table->string('label', 10)->nullable();
            $table->unsignedInteger('extra_price')->default(0);
        });

        Schema::create('product_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->string('nama_produk');
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('role', 32);
            $table->string('aksi', 32);
            $table->json('perubahan')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    private function createUser(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role),
            'email' => $role.'_'.uniqid().'@example.test',
            'password' => bcrypt('Secret123!'),
        ]);
        $user->role = $role;
        $user->is_active = true;
        $user->save();

        return $user;
    }

    private function createCategoryWithVariants(string $name = 'Kaos'): array
    {
        $category = Category::create(['nama' => $name, 'is_active' => true]);
        $color = CategoryColor::create([
            'category_id' => $category->id,
            'nama' => 'Hitam',
            'hex' => '#111111',
        ]);
        $size = CategorySize::create([
            'category_id' => $category->id,
            'label' => 'L',
        ]);

        return [$category, $color, $size];
    }

    private function validPayload(Category $category, CategoryColor $color, CategorySize $size, array $overrides = []): array
    {
        return array_merge([
            'name' => 'Kaos Cotton Combed',
            'category_id' => $category->id,
            'description' => 'Bahan nyaman dipakai.',
            'base_price' => 65000,
            'is_active' => true,
            'materials' => [
                ['name' => 'Combed 30s', 'extra_price' => 0, 'is_default' => true],
            ],
            'color_ids' => [$color->id],
            'sizes' => [
                ['size_id' => $size->id, 'extra_price' => 5000],
            ],
        ], $overrides);
    }

    public function test_unauthenticated_cannot_access_staff_products(): void
    {
        $this->getJson('/api/staff/products')->assertStatus(401);
        $this->postJson('/api/staff/products', [])->assertStatus(401);
    }

    public function test_customer_cannot_access_staff_or_owner_products(): void
    {
        $customer = $this->createUser('customer');
        [$category, $color, $size] = $this->createCategoryWithVariants();
        $payload = $this->validPayload($category, $color, $size);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/staff/products')
            ->assertStatus(403);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/staff/products', $payload)
            ->assertStatus(403);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/owner/products')
            ->assertStatus(403);
    }

    public function test_admin_can_list_create_update_and_manage_product_image_with_audit(): void
    {
        Storage::fake('public');

        $admin = $this->createUser('admin');
        [$category, $color, $size] = $this->createCategoryWithVariants();

        // Create inactive product to verify staff list includes inactive products
        $inactive = Product::create([
            'name' => 'Produk Nonaktif',
            'category' => 'kaos',
            'category_id' => $category->id,
            'description' => 'Nonaktif',
            'base_price' => 50000,
            'is_active' => false,
        ]);

        // Admin GET /api/staff/products
        $listRes = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/staff/products')
            ->assertStatus(200);
        $this->assertCount(1, $listRes->json('data'));
        $this->assertSame($inactive->id, $listRes->json('data.0.id'));

        // Admin POST /api/staff/products
        $createRes = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/staff/products', $this->validPayload($category, $color, $size))
            ->assertStatus(201);
        $productId = $createRes->json('data.id');

        $createAudit = ProductAudit::where('product_id', $productId)->where('aksi', 'CREATE')->first();
        $this->assertNotNull($createAudit);
        $this->assertSame($admin->id, $createAudit->user_id);
        $this->assertSame('admin', $createAudit->role);
        $this->assertSame(65000, $createAudit->perubahan['harga_dasar']['baru']);

        // Admin PUT /api/staff/products/{id}
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/staff/products/{$productId}", $this->validPayload($category, $color, $size, [
                'name' => 'Kaos Combed 24s',
                'base_price' => 75000,
                'is_active' => false,
            ]))
            ->assertStatus(200);

        $updateAudit = ProductAudit::where('product_id', $productId)->where('aksi', 'UPDATE')->first();
        $this->assertNotNull($updateAudit);
        $this->assertSame($admin->id, $updateAudit->user_id);
        $this->assertSame('admin', $updateAudit->role);
        $this->assertSame(65000, $updateAudit->perubahan['harga_dasar']['lama']);
        $this->assertSame(75000, $updateAudit->perubahan['harga_dasar']['baru']);
        $this->assertTrue($updateAudit->perubahan['aktif']['lama']);
        $this->assertFalse($updateAudit->perubahan['aktif']['baru']);

        // Admin POST /api/staff/products/{id}/image
        $jpegBytes = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9";
        $file = UploadedFile::fake()->createWithContent('produk.jpg', $jpegBytes);
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/staff/products/{$productId}/image", ['image' => $file])
            ->assertStatus(200);
        $this->assertDatabaseHas('product_audits', [
            'product_id' => $productId,
            'user_id' => $admin->id,
            'role' => 'admin',
            'aksi' => 'IMAGE_SET',
        ]);

        // Admin DELETE /api/staff/products/{id}/image
        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/staff/products/{$productId}/image")
            ->assertStatus(200);
        $this->assertDatabaseHas('product_audits', [
            'product_id' => $productId,
            'user_id' => $admin->id,
            'role' => 'admin',
            'aksi' => 'IMAGE_DELETE',
        ]);
    }

    public function test_admin_is_forbidden_from_owner_only_routes(): void
    {
        $admin = $this->createUser('admin');
        [$category, $color, $size] = $this->createCategoryWithVariants();
        $product = Product::create([
            'name' => 'Produk Uji',
            'category' => 'kaos',
            'category_id' => $category->id,
            'description' => 'Desc',
            'base_price' => 50000,
            'is_active' => true,
        ]);

        // Delete product
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/owner/products/{$product->id}")->assertStatus(403);
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/products/{$product->id}")->assertStatus(403);

        // Legacy owner product alias
        $this->actingAs($admin, 'sanctum')->getJson('/api/owner/products')->assertStatus(403);

        // Categories, colors, sizes
        $this->actingAs($admin, 'sanctum')->postJson('/api/owner/categories', ['nama' => 'Jaket'])->assertStatus(403);
        $this->actingAs($admin, 'sanctum')->postJson("/api/owner/categories/{$category->id}/colors", ['nama' => 'Merah', 'kode_hex' => '#FF0000'])->assertStatus(403);
        $this->actingAs($admin, 'sanctum')->postJson("/api/owner/categories/{$category->id}/sizes", ['nama' => 'XL', 'tambahan_harga' => 5000])->assertStatus(403);

        // Finance & admin accounts
        $this->actingAs($admin, 'sanctum')->getJson('/api/finance/summary')->assertStatus(403);
        $this->actingAs($admin, 'sanctum')->getJson('/api/owner/admins')->assertStatus(403);
    }

    public function test_owner_can_use_staff_and_owner_routes_and_delete_product_keeps_audit(): void
    {
        $owner = $this->createUser('owner');
        [$category, $color, $size] = $this->createCategoryWithVariants();

        // Owner via legacy /api/owner/products
        $res = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/owner/products', $this->validPayload($category, $color, $size))
            ->assertStatus(201);
        $productId = $res->json('data.id');

        // Owner via /api/staff/products
        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/staff/products')
            ->assertStatus(200);

        // Owner DELETE /api/owner/products/{id}
        $this->actingAs($owner, 'sanctum')
            ->deleteJson("/api/owner/products/{$productId}")
            ->assertStatus(200);

        // Audit record remains after product deletion
        $this->assertDatabaseHas('product_audits', [
            'product_id' => $productId,
            'user_id' => $owner->id,
            'role' => 'owner',
            'aksi' => 'DELETE',
        ]);
    }

    public function test_rejects_color_and_size_not_belonging_to_product_category(): void
    {
        $admin = $this->createUser('admin');
        [$catA, $colorA, $sizeA] = $this->createCategoryWithVariants('Kaos');
        [$catB, $colorB, $sizeB] = $this->createCategoryWithVariants('Hoodie');

        // Color from catB on catA product
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/staff/products', $this->validPayload($catA, $colorB, $sizeA))
            ->assertStatus(422);

        // Size from catB on catA product
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/staff/products', $this->validPayload($catA, $colorA, $sizeB))
            ->assertStatus(422);
    }
}
