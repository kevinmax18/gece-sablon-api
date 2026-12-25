<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryColor;
use App\Models\CategorySize;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CategoryColorSizeTest extends TestCase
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
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('production_stages');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('print_sizes');
        Schema::dropIfExists('orders');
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
            $table->string('phone')->unique();
            $table->string('password');
            $table->string('role')->default('customer');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 40)->unique();
            $table->string('catatan_ukuran', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('category_colors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('nama', 40)->collation('NOCASE');
            $table->char('hex', 7);
            $table->timestamps();
            $table->unique(['category_id', 'nama']);
        });

        Schema::create('category_sizes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('label', 10)->collation('NOCASE');
            $table->unsignedSmallInteger('lebar_badan')->nullable();
            $table->unsignedSmallInteger('panjang_badan')->nullable();
            $table->unsignedSmallInteger('lengan_pendek')->nullable();
            $table->unsignedSmallInteger('lengan_panjang')->nullable();
            $table->unsignedSmallInteger('lebar_bawah')->nullable();
            $table->timestamps();
            $table->unique(['category_id', 'label']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->unsignedBigInteger('category_id');
            $table->string('material', 150)->nullable();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedBigInteger('base_price');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_colors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('category_color_id')->nullable();
            $table->string('name', 50);
            $table->char('hex', 7);
        });

        Schema::create('product_sizes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('category_size_id')->nullable();
            $table->string('label', 10);
            $table->unsignedBigInteger('extra_price')->default(0);
        });

        Schema::create('product_materials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('name', 80);
            $table->unsignedBigInteger('extra_price')->default(0);
            $table->boolean('is_default')->default(false);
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

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('created_via')->default('customer');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('customer_name');
            $table->string('customer_phone');
            $table->string('status')->default('DITERIMA');
            $table->unsignedBigInteger('total_price')->default(0);
            $table->string('notes')->nullable();
            $table->string('design_path')->nullable();
            $table->boolean('shirt_arrived')->default(false);
            $table->boolean('dtf_arrived')->default(false);
            $table->boolean('ready_to_press')->default(false);
            $table->timestamp('production_updated_at')->nullable();
            $table->unsignedBigInteger('production_updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('product_name');
            $table->string('material_name')->nullable();
            $table->string('color_name');
            $table->string('size_label');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
        });

        $printSizesMigration = require database_path('migrations/2026_12_26_000001_create_print_sizes_table.php');
        $printSizesMigration->up();

        Schema::create('production_stages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('stage');
            $table->unsignedTinyInteger('seq');
            $table->boolean('is_done')->default(false);
            $table->timestamp('done_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('actor_name');
            $table->string('action');
            $table->timestamp('created_at')->nullable();
        });
    }

    private function createUser(string $role): User
    {
        $user = new User([
            'name'     => ucfirst($role),
            'email'    => $role.'@gece.test',
            'phone'    => '08120000'.random_int(1000, 9999),
            'password' => 'password123',
        ]);
        $user->role = $role;
        $user->is_active = true;
        $user->save();

        return $user;
    }

    public function test_public_categories_index_and_show_with_counts_and_sorted_sizes(): void
    {
        $cat = Category::create(['nama' => 'Kaos Custom', 'catatan_ukuran' => 'Toleransi ±1 cm']);
        CategoryColor::create(['category_id' => $cat->id, 'nama' => 'Hitam', 'hex' => '#111827']);
        CategorySize::create(['category_id' => $cat->id, 'label' => 'XL', 'lebar_badan' => 54, 'panjang_badan' => 74]);
        CategorySize::create(['category_id' => $cat->id, 'label' => 'S', 'lebar_badan' => 46, 'panjang_badan' => 66]);
        CategorySize::create(['category_id' => $cat->id, 'label' => 'M', 'lebar_badan' => 49, 'panjang_badan' => 70]);

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonPath('data.0.product_count', 0)
            ->assertJsonMissingPath('data.0.products_count')
            ->assertJsonPath('data.0.color_count', 1)
            ->assertJsonPath('data.0.size_count', 3)
            ->assertJsonPath('data.0.catatan_ukuran', 'Toleransi ±1 cm');

        $show = $this->getJson("/api/categories/{$cat->id}")->assertOk();
        $show->assertJsonPath('data.product_count', 0);
        $show->assertJsonMissingPath('data.products_count');
        $show->assertJsonPath('data.catatan_ukuran', 'Toleransi ±1 cm');
        $show->assertJsonPath('data.colors.0.nama', 'Hitam');
        $this->assertSame(['S', 'M', 'XL'], collect($show->json('data.sizes'))->pluck('label')->all());

        $this->getJson('/api/categories/9999')->assertNotFound();
    }

    public function test_owner_category_catatan_ukuran_and_role_guards(): void
    {
        $owner    = $this->createUser('owner');
        $admin    = $this->createUser('admin');
        $customer = $this->createUser('customer');

        $this->postJson('/api/owner/categories', ['nama' => 'Hoodie'])->assertUnauthorized();
        $this->actingAs($admin)->postJson('/api/owner/categories', ['nama' => 'Hoodie'])->assertForbidden();
        $this->actingAs($customer)->postJson('/api/owner/categories', ['nama' => 'Hoodie'])->assertForbidden();

        // Validasi max 120 karakter
        $this->actingAs($owner)
            ->postJson('/api/owner/categories', [
                'nama'           => 'Hoodie',
                'catatan_ukuran' => str_repeat('a', 121),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['catatan_ukuran']);

        $created = $this->actingAs($owner)
            ->postJson('/api/owner/categories', [
                'nama'           => 'Hoodie',
                'catatan_ukuran' => 'Toleransi ±1 cm',
            ])
            ->assertCreated();

        $catId = $created->json('data.id');
        $this->assertSame('Toleransi ±1 cm', $created->json('data.catatan_ukuran'));

        // PUT dengan "" atau null menghapus catatan_ukuran (disimpan NULL)
        $this->actingAs($owner)
            ->putJson("/api/owner/categories/{$catId}", [
                'nama'           => 'Hoodie',
                'catatan_ukuran' => '',
            ])
            ->assertOk()
            ->assertJsonPath('data.catatan_ukuran', null);

        $this->assertNull(Category::find($catId)->catatan_ukuran);
    }

    public function test_category_colors_crud_validation_auth_and_delete_409(): void
    {
        $owner = $this->createUser('owner');
        $admin = $this->createUser('admin');
        $cat   = Category::create(['nama' => 'Kaos Custom']);

        $this->postJson("/api/owner/categories/{$cat->id}/colors", ['nama' => 'Hitam', 'hex' => '#111111'])
            ->assertUnauthorized();
        $this->actingAs($admin)
            ->postJson("/api/owner/categories/{$cat->id}/colors", ['nama' => 'Hitam', 'hex' => '#111111'])
            ->assertForbidden();

        // 422 per kolom
        $this->actingAs($owner)
            ->postJson("/api/owner/categories/{$cat->id}/colors", ['nama' => 'A', 'hex' => 'invalid'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama', 'hex']);

        // Sukses + normalisasi hex
        $res = $this->actingAs($owner)
            ->postJson("/api/owner/categories/{$cat->id}/colors", ['nama' => 'Merah Marun', 'hex' => '800000'])
            ->assertCreated();
        $colorId = $res->json('data.id');
        $this->assertSame('#800000', $res->json('data.hex'));

        // Duplikat case-insensitive -> 422
        $this->actingAs($owner)
            ->postJson("/api/owner/categories/{$cat->id}/colors", ['nama' => 'merah marun', 'hex' => '#800000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama']);

        // Update
        $this->actingAs($owner)
            ->putJson("/api/owner/categories/{$cat->id}/colors/{$colorId}", ['nama' => 'Maroon', 'hex' => '#7f1d1d'])
            ->assertOk()
            ->assertJsonPath('data.hex', '#7F1D1D');

        // Dipakai produk -> 409 CATEGORY_COLOR_IN_USE
        $product = Product::create(['name' => 'Kaos', 'category_id' => $cat->id, 'base_price' => 50000]);
        $product->colors()->create(['category_color_id' => $colorId, 'name' => 'Maroon', 'hex' => '#7F1D1D']);

        $this->actingAs($owner)
            ->deleteJson("/api/owner/categories/{$cat->id}/colors/{$colorId}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'CATEGORY_COLOR_IN_USE')
            ->assertJsonPath('product_count', 1);

        // Lepas dari produk -> bisa dihapus
        $product->colors()->delete();
        $this->actingAs($owner)
            ->deleteJson("/api/owner/categories/{$cat->id}/colors/{$colorId}")
            ->assertOk();
    }

    public function test_category_sizes_crud_validation_auth_and_delete_409(): void
    {
        $owner = $this->createUser('owner');
        $admin = $this->createUser('admin');
        $cat   = Category::create(['nama' => 'Kaos Custom']);

        $this->postJson("/api/owner/categories/{$cat->id}/sizes", [])->assertUnauthorized();
        $this->actingAs($admin)->postJson("/api/owner/categories/{$cat->id}/sizes", [])->assertForbidden();

        // 422 per kolom
        $this->actingAs($owner)
            ->postJson("/api/owner/categories/{$cat->id}/sizes", [
                'label'         => 'XS',
                'lebar_badan'   => 5,
                'panjang_badan' => 250,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['label', 'lebar_badan', 'panjang_badan']);

        // Sukses
        $res = $this->actingAs($owner)
            ->postJson("/api/owner/categories/{$cat->id}/sizes", [
                'label'         => 'm',
                'lebar_badan'   => 49,
                'panjang_badan' => 70,
                'lengan_pendek' => 21,
            ])
            ->assertCreated()
            ->assertJsonPath('data.label', 'M');

        $sizeId = $res->json('data.id');

        // Duplikat label -> 422
        $this->actingAs($owner)
            ->postJson("/api/owner/categories/{$cat->id}/sizes", [
                'label'         => 'M',
                'lebar_badan'   => 50,
                'panjang_badan' => 71,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['label']);

        // Dipakai produk -> 409 CATEGORY_SIZE_IN_USE
        $product = Product::create(['name' => 'Kaos', 'category_id' => $cat->id, 'base_price' => 50000]);
        $product->sizes()->create(['category_size_id' => $sizeId, 'label' => 'M', 'extra_price' => 0]);

        $this->actingAs($owner)
            ->deleteJson("/api/owner/categories/{$cat->id}/sizes/{$sizeId}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'CATEGORY_SIZE_IN_USE')
            ->assertJsonPath('product_count', 1);

        // Hapus kategori tanpa produk ikut menghapus warna dan ukurannya
        $product->sizes()->delete();
        $product->delete();
        $this->actingAs($owner)->deleteJson("/api/owner/categories/{$cat->id}")->assertOk();
        $this->assertDatabaseMissing('category_sizes', ['id' => $sizeId]);
    }

    public function test_product_crud_enforces_category_ownership_and_category_change(): void
    {
        $owner = $this->createUser('owner');
        $cat1  = Category::create(['nama' => 'Kaos Custom', 'catatan_ukuran' => 'Toleransi ±1 cm']);
        $cat2  = Category::create(['nama' => 'Polo Custom', 'catatan_ukuran' => 'Toleransi ±2 cm']);

        $c1 = CategoryColor::create(['category_id' => $cat1->id, 'nama' => 'Hitam', 'hex' => '#111111']);
        $s1 = CategorySize::create(['category_id' => $cat1->id, 'label' => 'M', 'lebar_badan' => 49, 'panjang_badan' => 70]);

        $c2 = CategoryColor::create(['category_id' => $cat2->id, 'nama' => 'Putih', 'hex' => '#FFFFFF']);
        $s2 = CategorySize::create(['category_id' => $cat2->id, 'label' => 'L', 'lebar_badan' => 52, 'panjang_badan' => 72]);

        // Ditolak jika warna/ukuran milik kategori lain
        $this->actingAs($owner)
            ->postJson('/api/products', [
                'name'        => 'Kaos A',
                'category_id' => $cat1->id,
                'base_price'  => 65000,
                'color_ids'   => [$c2->id],
                'sizes'       => [['size_id' => $s2->id, 'extra_price' => 0]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['color_ids', 'sizes']);

        // Sukses buat produk
        $created = $this->actingAs($owner)
            ->postJson('/api/products', [
                'name'        => 'Kaos A',
                'category_id' => $cat1->id,
                'base_price'  => 65000,
                'color_ids'   => [$c1->id],
                'sizes'       => [['size_id' => $s1->id, 'extra_price' => 5000]],
            ])
            ->assertCreated();

        $created->assertJsonPath('data.catatan_ukuran', 'Toleransi ±1 cm')
            ->assertJsonPath('data.colors.0.id', $c1->id)
            ->assertJsonPath('data.colors.0.nama', 'Hitam')
            ->assertJsonPath('data.sizes.0.id', $s1->id)
            ->assertJsonPath('data.sizes.0.extra_price', 5000)
            ->assertJsonPath('data.sizes.0.lebar_badan', 49);

        $productId = $created->json('data.id');

        // Ganti kategori tanpa kirim ulang color_ids & sizes -> 422
        $this->actingAs($owner)
            ->putJson("/api/products/{$productId}", [
                'category_id' => $cat2->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['color_ids', 'sizes']);

        // Ganti kategori dengan warna & ukuran kategori baru -> 200
        $this->actingAs($owner)
            ->putJson("/api/products/{$productId}", [
                'category_id' => $cat2->id,
                'color_ids'   => [$c2->id],
                'sizes'       => [['size_id' => $s2->id, 'extra_price' => 10000]],
            ])
            ->assertOk()
            ->assertJsonPath('data.catatan_ukuran', 'Toleransi ±2 cm')
            ->assertJsonPath('data.colors.0.id', $c2->id)
            ->assertJsonPath('data.sizes.0.id', $s2->id);
    }

    public function test_order_validates_product_color_size_calculates_price_and_preserves_copy(): void
    {
        $customer = $this->createUser('customer');
        $admin    = $this->createUser('admin');
        $cat      = Category::create(['nama' => 'Kaos Custom']);

        $c1 = CategoryColor::create(['category_id' => $cat->id, 'nama' => 'Hitam', 'hex' => '#111111']);
        $cOther = CategoryColor::create(['category_id' => $cat->id, 'nama' => 'Biru', 'hex' => '#0000FF']);
        $s1 = CategorySize::create(['category_id' => $cat->id, 'label' => 'XXL', 'lebar_badan' => 56, 'panjang_badan' => 76]);

        $product = Product::create(['name' => 'Kaos Custom', 'category_id' => $cat->id, 'base_price' => 65000, 'is_active' => true]);
        $product->colors()->create(['category_color_id' => $c1->id, 'name' => 'Hitam', 'hex' => '#111111']);
        $product->sizes()->create(['category_size_id' => $s1->id, 'label' => 'XXL', 'extra_price' => 5000]);
        $mat = $product->materials()->create(['name' => 'Heavyweight 20s', 'extra_price' => 10000, 'is_default' => true]);

        $printSizeId = DB::table('print_sizes')->where('nama', 'Sedang')->value('id');

        // Warna kategori yang bukan milik produk -> 422
        $this->actingAs($customer)
            ->postJson('/api/orders', [
                'product_id'    => $product->id,
                'color_id'      => $cOther->id,
                'size_id'       => $s1->id,
                'print_size_id' => $printSizeId,
                'material_id'   => $mat->id,
                'quantity'      => 2,
                'notes'         => 'Cetak dada kiri',
            ])
            ->assertUnprocessable();

        // Pesanan valid: 65000 + 10000 + 5000 = 80000 * 2 = 160000
        $orderRes = $this->actingAs($customer)
            ->postJson('/api/orders', [
                'product_id'    => $product->id,
                'color_id'      => $c1->id,
                'size_id'       => $s1->id,
                'print_size_id' => $printSizeId,
                'material_id'   => $mat->id,
                'quantity'      => 2,
                'notes'         => 'Cetak dada kiri',
            ])
            ->assertCreated();

        $orderRes->assertJsonPath('data.total_price', 160000)
            ->assertJsonPath('data.items.0.unit_price', 80000)
            ->assertJsonPath('data.items.0.color_name', 'Hitam')
            ->assertJsonPath('data.items.0.size_label', 'XXL')
            ->assertJsonPath('data.items.0.ukuran_sablon', 'Sedang');

        // Staff manual order (/api/staff/orders)
        $this->actingAs($admin)
            ->postJson('/api/staff/orders', [
                'product_id'     => $product->id,
                'color_id'       => $c1->id,
                'size_id'        => $s1->id,
                'print_size_id'  => $printSizeId,
                'material_id'    => $mat->id,
                'quantity'       => 1,
                'notes'          => 'Manual',
                'customer_name'  => 'Budi',
                'customer_phone' => '081234567890',
            ])
            ->assertCreated()
            ->assertJsonPath('data.total_price', 80000);

        // Ubah nama warna di kategori -> pesanan lama tetap menyimpan salinan lama
        $c1->update(['nama' => 'Hitam Pekat']);
        $this->assertDatabaseHas('order_items', [
            'order_id'   => $orderRes->json('data.id'),
            'color_name' => 'Hitam',
        ]);
    }

    public function test_data_migration_merges_colors_and_sizes_per_category(): void
    {
        $cat = Category::create(['nama' => 'Polo Custom']);
        $p1  = Product::create(['name' => 'Polo 1', 'category_id' => $cat->id, 'base_price' => 90000]);
        $p2  = Product::create(['name' => 'Polo 2', 'category_id' => $cat->id, 'base_price' => 95000]);

        $pc1 = DB::table('product_colors')->insertGetId(['product_id' => $p1->id, 'name' => 'Hitam Pekat', 'hex' => '#111111']);
        $pc2 = DB::table('product_colors')->insertGetId(['product_id' => $p2->id, 'name' => 'hitam pekat', 'hex' => '#222222']); // konflik hex, pakai pertama

        $ps1 = DB::table('product_sizes')->insertGetId(['product_id' => $p1->id, 'label' => 'm', 'extra_price' => 0]);
        $ps2 = DB::table('product_sizes')->insertGetId(['product_id' => $p2->id, 'label' => 'M', 'extra_price' => 2500]);
        $ps3 = DB::table('product_sizes')->insertGetId(['product_id' => $p2->id, 'label' => 'XS', 'extra_price' => 0]); // di luar daftar

        $migration = require database_path('migrations/2026_12_04_000002_migrate_product_colors_and_sizes_to_categories.php');
        $migration->up();

        $this->assertSame(1, CategoryColor::where('category_id', $cat->id)->count());
        $color = CategoryColor::where('category_id', $cat->id)->first();
        $this->assertSame('#111111', $color->hex);

        $this->assertSame($color->id, DB::table('product_colors')->where('id', $pc1)->value('category_color_id'));
        $this->assertSame($color->id, DB::table('product_colors')->where('id', $pc2)->value('category_color_id'));

        $this->assertSame(2, CategorySize::where('category_id', $cat->id)->count());
        $sizeM = CategorySize::where('category_id', $cat->id)->where('label', 'M')->first();
        $this->assertNull($sizeM->lebar_badan);
        $this->assertSame($sizeM->id, DB::table('product_sizes')->where('id', $ps1)->value('category_size_id'));
        $this->assertSame($sizeM->id, DB::table('product_sizes')->where('id', $ps2)->value('category_size_id'));
        $this->assertSame(2500, (int) DB::table('product_sizes')->where('id', $ps2)->value('extra_price'));
        $this->assertNotNull(DB::table('product_sizes')->where('id', $ps3)->value('category_size_id'));
    }

    public function test_owner_update_product_with_own_category_colors_and_sizes_succeeds_and_other_category_fails(): void
    {
        $owner = $this->createUser('owner');
        $cat1  = Category::create(['nama' => 'Kaos']);
        $cat2  = Category::create(['nama' => 'Hoodie']);

        $c1 = CategoryColor::create(['category_id' => $cat1->id, 'nama' => 'Hitam', 'hex' => '#111111']);
        $c1b = CategoryColor::create(['category_id' => $cat1->id, 'nama' => 'Putih', 'hex' => '#FFFFFF']);
        $s1 = CategorySize::create(['category_id' => $cat1->id, 'label' => 'S']);
        $s1b = CategorySize::create(['category_id' => $cat1->id, 'label' => 'M']);

        $c2 = CategoryColor::create(['category_id' => $cat2->id, 'nama' => 'Abu', 'hex' => '#888888']);
        $s2 = CategorySize::create(['category_id' => $cat2->id, 'label' => 'L']);

        $product = Product::create([
            'name'       => 'Kaos Polos',
            'category_id' => $cat1->id,
            'base_price' => 50000,
        ]);

        // PUT produk kategori 1 dengan multiple color_ids dan sizes (termasuk string ID) dari kategori 1 -> 200
        $this->actingAs($owner)
            ->putJson("/api/owner/products/{$product->id}", [
                'name'        => 'Kaos Polos Updated',
                'category_id' => $cat1->id,
                'base_price'  => 55000,
                'color_ids'   => [(string) $c1->id, (string) $c1b->id],
                'sizes'       => [
                    ['size_id' => (string) $s1->id, 'extra_price' => 0],
                    ['size_id' => (string) $s1b->id, 'extra_price' => 0],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Kaos Polos Updated');

        // PUT produk kategori 1 dengan color_ids/sizes dari kategori 2 -> 422
        $this->actingAs($owner)
            ->putJson("/api/owner/products/{$product->id}", [
                'color_ids' => [$c2->id],
                'sizes'     => [['size_id' => $s2->id, 'extra_price' => 0]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['color_ids', 'sizes']);
    }
}
