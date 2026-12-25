<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryColor;
use App\Models\CategorySize;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductMaterial;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationTest extends TestCase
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
        foreach ([
            'notifications', 'activity_logs', 'production_stages', 'order_items', 'print_sizes',
            'orders', 'stock_items', 'product_sizes', 'product_colors', 'product_materials', 'products',
            'category_sizes', 'category_colors', 'categories', 'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('role')->default('customer');
            $table->boolean('is_active')->default(true);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('avatar_path')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('category_colors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('nama');
            $table->string('hex')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('category_sizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('label');
            $table->integer('extra_price')->default(0);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories');
            $table->string('name');
            $table->integer('base_price');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('name');
            $table->integer('extra_price')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_colors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('category_color_id')->constrained('category_colors')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('product_sizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('category_size_id')->constrained('category_sizes')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_via')->default('customer');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('customer_name');
            $table->string('customer_phone')->nullable();
            $table->string('status')->default('DITERIMA');
            $table->integer('total_price')->default(0);
            $table->text('notes')->nullable();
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
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('product_name');
            $table->string('material_name');
            $table->string('color_name');
            $table->string('size_label');
            $table->integer('quantity');
            $table->integer('unit_price');
        });

        $printSizesMigration = require database_path('migrations/2026_12_26_000001_create_print_sizes_table.php');
        $printSizesMigration->up();

        Schema::create('production_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('stage');
            $table->integer('seq');
            $table->boolean('is_done')->default(false);
            $table->timestamp('done_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('actor_name');
            $table->string('action');
            $table->timestamps();
        });

        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('unit');
            $table->decimal('quantity', 10, 2)->default(0);
            $table->decimal('min_quantity', 10, 2)->default(0);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 50);
            $table->json('data');
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at']);
        });
    }

    private int $userSeq = 0;

    private function makeUser(string $role = 'customer', bool $isActive = true): User
    {
        $n = ++$this->userSeq;

        return User::forceCreate([
            'name'              => "User {$n}",
            'email'             => "user{$n}@example.com",
            'password'          => bcrypt('StrongPass1!'),
            'role'              => $role,
            'is_active'         => $isActive,
            'email_verified_at' => now(),
        ]);
    }

    private function createOrderFixture(): array
    {
        $category = Category::forceCreate(['name' => 'Kaos', 'slug' => 'kaos', 'is_active' => true]);
        $color = CategoryColor::forceCreate(['category_id' => $category->id, 'nama' => 'Hitam', 'hex' => '#000000', 'is_active' => true]);
        $size = CategorySize::forceCreate(['category_id' => $category->id, 'label' => 'L', 'extra_price' => 0, 'sort_order' => 1, 'is_active' => true]);
        $product = Product::forceCreate([
            'category_id' => $category->id,
            'name'        => 'Kaos Polos',
            'base_price'  => 50000,
            'is_active'   => true,
        ]);
        $material = ProductMaterial::forceCreate([
            'product_id'  => $product->id,
            'name'        => 'Cotton 24s',
            'extra_price' => 5000,
            'is_active'   => true,
        ]);
        DB::table('product_colors')->insert([
            'product_id'        => $product->id,
            'category_color_id' => $color->id,
        ]);
        DB::table('product_sizes')->insert([
            'product_id'       => $product->id,
            'category_size_id' => $size->id,
        ]);

        return [$product, $material, $color, $size];
    }

    public function test_unauthenticated_requests_return_401(): void
    {
        $this->getJson('/api/notifications')->assertStatus(401);
        $this->postJson('/api/notifications/1/read')->assertStatus(401);
        $this->postJson('/api/notifications/read-all')->assertStatus(401);
    }

    public function test_order_new_notifies_only_active_admins_and_owners(): void
    {
        $customer = $this->makeUser('customer', true);
        $admin = $this->makeUser('admin', true);
        $owner = $this->makeUser('owner', true);
        $inactiveAdmin = $this->makeUser('admin', false);

        [$product, $material, $color, $size] = $this->createOrderFixture();

        Sanctum::actingAs($customer);

        $res = $this->postJson('/api/orders', [
            'product_id'    => $product->id,
            'material_id'   => $material->id,
            'color_id'      => $color->id,
            'size_id'       => $size->id,
            'print_size_id' => 1,
            'quantity'      => 2,
            'notes'         => 'Sablon depan',
        ])->assertStatus(201);

        $orderId = $res->json('data.id');
        $orderCode = $res->json('data.code');

        $this->assertDatabaseHas('notifications', [
            'user_id'  => $admin->id,
            'type'     => 'ORDER_NEW',
            'order_id' => $orderId,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id'  => $owner->id,
            'type'     => 'ORDER_NEW',
            'order_id' => $orderId,
        ]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $inactiveAdmin->id]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $customer->id]);

        $notif = Notification::where('user_id', $admin->id)->first();
        $this->assertSame(['order_code' => $orderCode], $notif->data);
    }

    public function test_order_status_and_cancelled_notifications_and_no_duplicate_when_unchanged(): void
    {
        $customer = $this->makeUser('customer', true);
        $admin = $this->makeUser('admin', true);

        $order = Order::create([
            'code'          => 'ORD-TEST-001',
            'user_id'       => $customer->id,
            'customer_name' => $customer->name,
            'status'        => 'DITERIMA',
            'total_price'   => 110000,
        ]);

        Sanctum::actingAs($admin);

        // Status berubah -> notifikasi ORDER_STATUS
        $this->putJson("/api/orders/{$order->id}/status", ['status' => 'SEDANG_DIPROSES'])
            ->assertStatus(200);

        $this->assertSame(1, Notification::where('user_id', $customer->id)->where('type', 'ORDER_STATUS')->count());

        // Status sama -> tidak ada notifikasi baru
        $this->putJson("/api/orders/{$order->id}/status", ['status' => 'SEDANG_DIPROSES'])
            ->assertStatus(200);

        $this->assertSame(1, Notification::where('user_id', $customer->id)->where('type', 'ORDER_STATUS')->count());

        // Dibatalkan oleh pelanggan -> ORDER_CANCELLED
        $order2 = Order::create([
            'code'          => 'ORD-TEST-002',
            'user_id'       => $customer->id,
            'customer_name' => $customer->name,
            'status'        => 'DITERIMA',
            'total_price'   => 55000,
        ]);

        Sanctum::actingAs($customer);
        $this->postJson("/api/orders/{$order2->id}/cancel")->assertStatus(200);

        $this->assertDatabaseHas('notifications', [
            'user_id'  => $customer->id,
            'type'     => 'ORDER_CANCELLED',
            'order_id' => $order2->id,
        ]);
    }

    public function test_manual_order_without_customer_account_does_not_create_customer_notification(): void
    {
        $admin = $this->makeUser('admin', true);

        $manualOrder = Order::create([
            'code'          => 'ORD-MANUAL-001',
            'user_id'       => null,
            'customer_name' => 'Walk-in',
            'status'        => 'DITERIMA',
            'total_price'   => 50000,
        ]);

        Sanctum::actingAs($admin);
        $this->putJson("/api/orders/{$manualOrder->id}/status", ['status' => 'SEDANG_DIPROSES'])
            ->assertStatus(200);

        $this->assertSame(0, Notification::where('order_id', $manualOrder->id)->where('type', 'ORDER_STATUS')->count());
    }

    public function test_stock_low_notifies_only_when_newly_crossing_threshold(): void
    {
        $admin = $this->makeUser('admin', true);
        $owner = $this->makeUser('owner', true);

        Sanctum::actingAs($admin);

        // Stok aman (10 > 5) -> tidak ada notifikasi
        $createRes = $this->postJson('/api/stock', [
            'name'         => 'Tinta Putih',
            'unit'         => 'liter',
            'quantity'     => 10,
            'min_quantity' => 5,
        ])->assertStatus(201);

        $stockId = $createRes->json('data.id');
        $this->assertSame(0, Notification::where('type', 'STOCK_LOW')->count());

        // Turun melewati batas (4 <= 5) -> notifikasi ke admin & owner
        $this->putJson("/api/stock/{$stockId}", ['quantity' => 4])->assertStatus(200);
        $this->assertSame(2, Notification::where('type', 'STOCK_LOW')->count());

        // Update lagi saat masih menipis (3 <= 5) -> tidak dobel
        $this->putJson("/api/stock/{$stockId}", ['quantity' => 3])->assertStatus(200);
        $this->assertSame(2, Notification::where('type', 'STOCK_LOW')->count());
    }

    public function test_index_limit_50_newest_first_and_mark_read_isolation(): void
    {
        $user = $this->makeUser('customer', true);
        $other = $this->makeUser('customer', true);

        for ($i = 1; $i <= 55; $i++) {
            Notification::create([
                'user_id' => $user->id,
                'type'    => 'ORDER_STATUS',
                'data'    => ['order_code' => "ORD-{$i}", 'status' => 'SEDANG_DIPROSES'],
            ]);
        }
        $otherNotif = Notification::create([
            'user_id' => $other->id,
            'type'    => 'ORDER_STATUS',
            'data'    => ['order_code' => 'ORD-OTHER', 'status' => 'SEDANG_DIPROSES'],
        ]);

        Sanctum::actingAs($user);

        $res = $this->getJson('/api/notifications')->assertStatus(200);
        $res->assertJsonPath('success', true);
        $res->assertJsonPath('unread_count', 55);
        $this->assertCount(50, $res->json('data'));
        $this->assertSame('ORD-55', $res->json('data.0.data.order_code'));

        // Milik orang lain -> 404
        $this->postJson("/api/notifications/{$otherNotif->id}/read")->assertStatus(404);

        // Tandai 1 dibaca
        $firstId = $res->json('data.0.id');
        $this->postJson("/api/notifications/{$firstId}/read")->assertStatus(200);
        $this->getJson('/api/notifications')->assertJsonPath('unread_count', 54);

        // Tandai semua dibaca
        $this->postJson('/api/notifications/read-all')->assertStatus(200);
        $this->getJson('/api/notifications')->assertJsonPath('unread_count', 0);
        $this->assertNull($otherNotif->fresh()->read_at);
    }
}
