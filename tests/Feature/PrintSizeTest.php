<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\PrintSize;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PrintSizeTest extends TestCase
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
        Schema::disableForeignKeyConstraints();
        foreach ([
            'notifications', 'activity_logs', 'production_stages', 'order_items',
            'print_sizes', 'orders', 'product_materials', 'product_sizes',
            'product_colors', 'products', 'category_sizes', 'category_colors',
            'categories', 'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::enableForeignKeyConstraints();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 20)->unique();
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
            $table->string('nama', 40);
            $table->string('hex', 7);
            $table->timestamps();
        });

        Schema::create('category_sizes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('label', 10);
            $table->unsignedSmallInteger('lebar_badan');
            $table->unsignedSmallInteger('panjang_badan');
            $table->unsignedSmallInteger('lengan_pendek')->nullable();
            $table->unsignedSmallInteger('lengan_panjang')->nullable();
            $table->unsignedSmallInteger('lebar_bawah')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('base_price');
            $table->string('image_path')->nullable();
            $table->string('material')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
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
            $table->unsignedBigInteger('category_size_id');
            $table->string('label', 10)->nullable();
            $table->unsignedBigInteger('extra_price')->default(0);
        });

        Schema::create('product_materials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('name', 80);
            $table->unsignedBigInteger('extra_price')->default(0);
            $table->boolean('is_default')->default(false);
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

        $migration = require database_path('migrations/2026_12_26_000001_create_print_sizes_table.php');
        $migration->up();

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

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('type', 40);
            $table->json('data')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    private function makeUser(string $role, string $email, string $phone): User
    {
        $user = new User([
            'name'     => ucfirst($role).' Uji',
            'email'    => $email,
            'phone'    => $phone,
            'password' => 'Password1!',
        ]);
        $user->role = $role;
        $user->is_active = true;
        $user->save();

        return $user;
    }

    private function createProductFixture(): array
    {
        $cat = Category::create(['nama' => 'Kaos Custom']);
        $colorId = DB::table('category_colors')->insertGetId([
            'category_id' => $cat->id,
            'nama'        => 'Hitam',
            'hex'         => '#111111',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        $sizeId = DB::table('category_sizes')->insertGetId([
            'category_id'   => $cat->id,
            'label'         => 'L',
            'lebar_badan'   => 52,
            'panjang_badan' => 72,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        $product = Product::create([
            'category_id' => $cat->id,
            'name'        => 'Kaos Uji',
            'base_price'  => 60000,
            'is_active'   => true,
        ]);

        $product->colors()->create([
            'category_color_id' => $colorId,
            'name'              => 'Hitam',
            'hex'               => '#111111',
        ]);
        $product->sizes()->create([
            'category_size_id' => $sizeId,
            'label'            => 'L',
            'extra_price'      => 5000,
        ]);
        $mat = $product->materials()->create([
            'name'        => 'Cotton Combed 24s',
            'extra_price' => 10000,
            'is_default'  => true,
        ]);

        return [$product, $colorId, $sizeId, $mat];
    }

    public function test_migration_seeds_default_print_sizes_without_keterangan(): void
    {
        $sizes = PrintSize::orderBy('urutan')->get();

        $this->assertCount(3, $sizes);
        $this->assertSame(['Kecil', 'Sedang', 'Besar'], $sizes->pluck('nama')->all());
        $this->assertSame([null, null, null], $sizes->pluck('keterangan')->all());
        $this->assertSame([1, 2, 3], $sizes->pluck('urutan')->all());
        $this->assertSame([true, true, true], $sizes->pluck('aktif')->all());
    }

    public function test_access_control_by_role_and_unauthenticated(): void
    {
        $customer = $this->makeUser('customer', 'cust@test.local', '081200000001');
        $admin    = $this->makeUser('admin', 'admin@test.local', '081200000002');
        $owner    = $this->makeUser('owner', 'owner@test.local', '081200000003');
        $firstId  = PrintSize::orderBy('urutan')->value('id');

        // Tanpa token -> 401
        $this->getJson('/api/print-sizes')->assertStatus(401);
        $this->getJson('/api/owner/print-sizes')->assertStatus(401);
        $this->postJson('/api/owner/print-sizes', ['nama' => 'Jumbo'])->assertStatus(401);
        $this->putJson('/api/owner/print-sizes/reorder', ['ids' => [$firstId]])->assertStatus(401);
        $this->putJson("/api/owner/print-sizes/{$firstId}", ['nama' => 'Mini'])->assertStatus(401);
        $this->deleteJson("/api/owner/print-sizes/{$firstId}")->assertStatus(401);

        // Customer boleh GET /api/print-sizes, ditolak 403 di endpoint owner
        $this->actingAs($customer)->getJson('/api/print-sizes')->assertOk();
        $this->actingAs($customer)->getJson('/api/owner/print-sizes')->assertStatus(403);
        $this->actingAs($customer)->postJson('/api/owner/print-sizes', ['nama' => 'Jumbo'])->assertStatus(403);
        $this->actingAs($customer)->putJson('/api/owner/print-sizes/reorder', ['ids' => [$firstId]])->assertStatus(403);
        $this->actingAs($customer)->putJson("/api/owner/print-sizes/{$firstId}", ['nama' => 'Mini'])->assertStatus(403);
        $this->actingAs($customer)->deleteJson("/api/owner/print-sizes/{$firstId}")->assertStatus(403);

        // Admin boleh GET /api/print-sizes, ditolak 403 di endpoint owner
        $this->actingAs($admin)->getJson('/api/print-sizes')->assertOk();
        $this->actingAs($admin)->getJson('/api/owner/print-sizes')->assertStatus(403);
        $this->actingAs($admin)->postJson('/api/owner/print-sizes', ['nama' => 'Jumbo'])->assertStatus(403);
        $this->actingAs($admin)->putJson('/api/owner/print-sizes/reorder', ['ids' => [$firstId]])->assertStatus(403);
        $this->actingAs($admin)->putJson("/api/owner/print-sizes/{$firstId}", ['nama' => 'Mini'])->assertStatus(403);
        $this->actingAs($admin)->deleteJson("/api/owner/print-sizes/{$firstId}")->assertStatus(403);

        // Owner boleh semua
        $this->actingAs($owner)->getJson('/api/print-sizes')->assertOk();
        $this->actingAs($owner)->getJson('/api/owner/print-sizes')->assertOk();
    }

    public function test_validation_boundaries_duplicate_case_insensitive_and_html(): void
    {
        $owner = $this->makeUser('owner', 'owner@test.local', '081200000010');

        // Nama 1 karakter -> 422
        $this->actingAs($owner)
            ->postJson('/api/owner/print-sizes', ['nama' => 'A'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nama']);

        // Nama 31 karakter -> 422
        $this->actingAs($owner)
            ->postJson('/api/owner/print-sizes', ['nama' => str_repeat('X', 31)])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nama']);

        // Duplikat beda huruf besar-kecil -> 422
        $this->actingAs($owner)
            ->postJson('/api/owner/print-sizes', ['nama' => 'kEcIl'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nama']);

        // HTML di nama dan keterangan -> 422
        $this->actingAs($owner)
            ->postJson('/api/owner/print-sizes', [
                'nama'       => '<b>Jumbo</b>',
                'keterangan' => '<script>x</script>',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nama', 'keterangan']);

        // Keterangan 81 karakter -> 422
        $this->actingAs($owner)
            ->postJson('/api/owner/print-sizes', [
                'nama'       => 'Extra',
                'keterangan' => str_repeat('k', 81),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['keterangan']);

        // Batas bawah valid: nama 2 karakter, keterangan kosong -> null
        $this->actingAs($owner)
            ->postJson('/api/owner/print-sizes', [
                'nama'       => 'XS',
                'keterangan' => '   ',
            ])
            ->assertCreated()
            ->assertJsonPath('data.nama', 'XS')
            ->assertJsonPath('data.keterangan', null);

        // Batas atas valid: nama 30 karakter, keterangan 80 karakter
        $name30 = str_repeat('A', 30);
        $desc80 = str_repeat('B', 80);
        $this->actingAs($owner)
            ->postJson('/api/owner/print-sizes', [
                'nama'       => $name30,
                'keterangan' => $desc80,
            ])
            ->assertCreated()
            ->assertJsonPath('data.nama', $name30)
            ->assertJsonPath('data.keterangan', $desc80);
    }

    public function test_reorder_and_active_filtering(): void
    {
        $owner    = $this->makeUser('owner', 'owner@test.local', '081200000020');
        $customer = $this->makeUser('customer', 'cust@test.local', '081200000021');

        $kecil  = PrintSize::where('nama', 'Kecil')->firstOrFail();
        $sedang = PrintSize::where('nama', 'Sedang')->firstOrFail();
        $besar  = PrintSize::where('nama', 'Besar')->firstOrFail();

        // Nonaktifkan Sedang
        $this->actingAs($owner)
            ->putJson("/api/owner/print-sizes/{$sedang->id}", [
                'nama'  => 'Sedang',
                'aktif' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.aktif', false);

        // Reorder: Besar, Sedang, Kecil
        $this->actingAs($owner)
            ->putJson('/api/owner/print-sizes/reorder', [
                'ids' => [$besar->id, $sedang->id, $kecil->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.0.nama', 'Besar')
            ->assertJsonPath('data.1.nama', 'Sedang')
            ->assertJsonPath('data.2.nama', 'Kecil');

        // Reorder dengan duplikat -> 422
        $this->actingAs($owner)
            ->putJson('/api/owner/print-sizes/reorder', [
                'ids' => [$besar->id, $besar->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids.0', 'ids.1']);

        // Customer hanya melihat yang aktif dan berurutan
        $this->actingAs($customer)
            ->getJson('/api/print-sizes')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nama', 'Besar')
            ->assertJsonPath('data.1.nama', 'Kecil');

        // Owner melihat semua termasuk yang nonaktif
        $this->actingAs($owner)
            ->getJson('/api/owner/print-sizes')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_last_active_print_size_cannot_be_deactivated_or_deleted(): void
    {
        $owner = $this->makeUser('owner', 'owner@test.local', '081200000030');

        $kecil  = PrintSize::where('nama', 'Kecil')->firstOrFail();
        $sedang = PrintSize::where('nama', 'Sedang')->firstOrFail();
        $besar  = PrintSize::where('nama', 'Besar')->firstOrFail();

        $this->actingAs($owner)->deleteJson("/api/owner/print-sizes/{$kecil->id}")->assertOk();
        $this->actingAs($owner)->putJson("/api/owner/print-sizes/{$sedang->id}", ['nama' => 'Sedang', 'aktif' => false])->assertOk();

        // Tersisa Besar sebagai satu-satunya yang aktif -> tolak nonaktifkan
        $this->actingAs($owner)
            ->putJson("/api/owner/print-sizes/{$besar->id}", [
                'nama'  => 'Besar',
                'aktif' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'LAST_ACTIVE_PRINT_SIZE');

        // Tolak hapus
        $this->actingAs($owner)
            ->deleteJson("/api/owner/print-sizes/{$besar->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'LAST_ACTIVE_PRINT_SIZE');

        // Ukuran nonaktif (Sedang) tetap boleh dihapus
        $this->actingAs($owner)
            ->deleteJson("/api/owner/print-sizes/{$sedang->id}")
            ->assertOk();

        $this->assertDatabaseHas('print_sizes', ['id' => $besar->id, 'aktif' => 1]);
    }

    public function test_orders_require_valid_active_print_size_and_keep_snapshot_and_price(): void
    {
        $owner    = $this->makeUser('owner', 'owner@test.local', '081200000040');
        $admin    = $this->makeUser('admin', 'admin@test.local', '081200000041');
        $customer = $this->makeUser('customer', 'cust@test.local', '081200000042');

        [$product, $colorId, $sizeId, $mat] = $this->createProductFixture();

        $kecil  = PrintSize::where('nama', 'Kecil')->firstOrFail();
        $sedang = PrintSize::where('nama', 'Sedang')->firstOrFail();
        $besar  = PrintSize::where('nama', 'Besar')->firstOrFail();

        $inactive = PrintSize::create([
            'nama'   => 'Arsip',
            'urutan' => 4,
            'aktif'  => false,
        ]);

        // Tanpa print_size_id -> 422 error_codes.print_size_id = ['required']
        $this->actingAs($customer)
            ->postJson('/api/orders', [
                'product_id'  => $product->id,
                'color_id'    => $colorId,
                'size_id'     => $sizeId,
                'material_id' => $mat->id,
                'quantity'    => 2,
                'notes'       => 'Uji tanpa ukuran sablon',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_codes.print_size_id.0', 'required');

        // Nonaktif -> 422 error_codes.print_size_id = ['exists']
        $this->actingAs($customer)
            ->postJson('/api/orders', [
                'product_id'    => $product->id,
                'color_id'      => $colorId,
                'size_id'       => $sizeId,
                'print_size_id' => $inactive->id,
                'material_id'   => $mat->id,
                'quantity'      => 2,
                'notes'         => 'Uji ukuran nonaktif',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_codes.print_size_id.0', 'exists');

        // Tidak ada -> 422 error_codes.print_size_id = ['exists']
        $this->actingAs($admin)
            ->postJson('/api/staff/orders', [
                'product_id'     => $product->id,
                'color_id'       => $colorId,
                'size_id'        => $sizeId,
                'print_size_id'  => 99999,
                'material_id'    => $mat->id,
                'quantity'       => 1,
                'notes'          => 'Manual',
                'customer_name'  => 'Budi',
                'customer_phone' => '081299990001',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_codes.print_size_id.0', 'exists');

        // Harga sama untuk Kecil, Sedang, Besar: (60000 + 5000 + 10000) * 2 = 150000
        $resKecil = $this->actingAs($customer)
            ->postJson('/api/orders', [
                'product_id'    => $product->id,
                'color_id'      => $colorId,
                'size_id'       => $sizeId,
                'print_size_id' => $kecil->id,
                'material_id'   => $mat->id,
                'quantity'      => 2,
                'notes'         => 'Logo dada',
            ])
            ->assertCreated()
            ->assertJsonPath('data.total_price', 150000)
            ->assertJsonPath('data.items.0.unit_price', 75000)
            ->assertJsonPath('data.items.0.ukuran_sablon', 'Kecil');

        $resSedang = $this->actingAs($customer)
            ->postJson('/api/orders', [
                'product_id'    => $product->id,
                'color_id'      => $colorId,
                'size_id'       => $sizeId,
                'print_size_id' => $sedang->id,
                'material_id'   => $mat->id,
                'quantity'      => 2,
                'notes'         => 'A4 depan',
            ])
            ->assertCreated()
            ->assertJsonPath('data.total_price', 150000)
            ->assertJsonPath('data.items.0.ukuran_sablon', 'Sedang');

        $resBesar = $this->actingAs($admin)
            ->postJson('/api/staff/orders', [
                'product_id'     => $product->id,
                'color_id'       => $colorId,
                'size_id'        => $sizeId,
                'print_size_id'  => $besar->id,
                'material_id'    => $mat->id,
                'quantity'       => 2,
                'notes'          => 'Punggung penuh',
                'customer_name'  => 'Sari',
                'customer_phone' => '081299990002',
            ])
            ->assertCreated()
            ->assertJsonPath('data.total_price', 150000)
            ->assertJsonPath('data.items.0.ukuran_sablon', 'Besar');

        // Ubah nama Sedang -> salinan di pesanan lama tidak berubah
        $this->actingAs($owner)
            ->putJson("/api/owner/print-sizes/{$sedang->id}", ['nama' => 'Medium'])
            ->assertOk();

        // Hapus Kecil -> salinan di pesanan lama tetap "Kecil", print_size_id menjadi null
        $this->actingAs($owner)
            ->deleteJson("/api/owner/print-sizes/{$kecil->id}")
            ->assertOk();

        $this->assertDatabaseHas('order_items', [
            'order_id'      => $resSedang->json('data.id'),
            'ukuran_sablon' => 'Sedang',
            'print_size_id' => $sedang->id,
        ]);
        $this->assertDatabaseHas('order_items', [
            'order_id'      => $resKecil->json('data.id'),
            'ukuran_sablon' => 'Kecil',
            'print_size_id' => null,
        ]);

        // Detail pelanggan & staf tetap menampilkan ukuran_sablon
        $this->actingAs($customer)
            ->getJson('/api/orders/'.$resKecil->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.items.0.ukuran_sablon', 'Kecil');

        $this->actingAs($admin)
            ->getJson('/api/orders/'.$resBesar->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.items.0.ukuran_sablon', 'Besar');
    }

    public function test_legacy_orders_without_print_size_remain_readable(): void
    {
        $customer = $this->makeUser('customer', 'cust@test.local', '081200000050');

        $order = Order::create([
            'code'           => 'GEC-20261201-001',
            'user_id'        => $customer->id,
            'created_via'    => 'customer',
            'created_by'     => $customer->id,
            'customer_name'  => $customer->name,
            'customer_phone' => $customer->phone,
            'status'         => 'SELESAI',
            'total_price'    => 100000,
        ]);
        $order->items()->create([
            'product_name'  => 'Kaos Lama',
            'material_name' => 'Combed 24s',
            'color_name'    => 'Hitam',
            'size_label'    => 'L',
            'quantity'      => 1,
            'unit_price'    => 100000,
        ]);

        $this->actingAs($customer)
            ->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('data.data.0.items.0.ukuran_sablon', null)
            ->assertJsonPath('data.data.0.items.0.print_size_id', null);

        $this->actingAs($customer)
            ->getJson("/api/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.ukuran_sablon', null)
            ->assertJsonPath('data.items.0.print_size_id', null);
    }
}
