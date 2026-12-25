<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryColor;
use App\Models\CategorySize;
use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductMaterial;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeviceTokenAndFcmTest extends TestCase
{
    private ?string $tempCredentialsPath = null;
    private int $userSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        if (
            DB::connection()->getDriverName() !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            $this->markTestSkipped('Tes hanya boleh dijalankan pada SQLite :memory:.');
        }

        Cache::flush();
        $this->createTestSchema();
    }

    protected function tearDown(): void
    {
        if ($this->tempCredentialsPath !== null && is_file($this->tempCredentialsPath)) {
            @unlink($this->tempCredentialsPath);
        }

        parent::tearDown();
    }

    private function createTestSchema(): void
    {
        foreach ([
            'device_tokens', 'notifications', 'activity_logs', 'production_stages', 'order_items', 'print_sizes',
            'orders', 'stock_items', 'product_sizes', 'product_colors', 'product_materials', 'products',
            'category_sizes', 'category_colors', 'categories', 'personal_access_tokens', 'users',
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

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('token', 512)->unique();
            $table->string('platform', 16);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'last_used_at']);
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

    private function makeUser(string $role = 'customer', bool $isActive = true): User
    {
        $n = ++$this->userSeq;

        return User::forceCreate([
            'name'              => "User Rahasia {$n}",
            'email'             => "secret{$n}@example.com",
            'phone'             => '0812345678'.str_pad((string) $n, 2, '0', STR_PAD_LEFT),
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

    private function configureFakeFirebase(): void
    {
        $config = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];

        $keyResource = openssl_pkey_new($config);
        if ($keyResource === false) {
            $candidates = [
                dirname(PHP_BINARY).'/extras/openssl/openssl.cnf',
                dirname(PHP_BINARY).'/../apache/conf/openssl.cnf',
                dirname(PHP_BINARY).'/extras/ssl/openssl.cnf',
            ];
            foreach ($candidates as $candidate) {
                if (is_file($candidate)) {
                    $config['config'] = $candidate;
                    $keyResource = openssl_pkey_new($config);
                    if ($keyResource !== false) {
                        break;
                    }
                }
            }
        }

        $this->assertNotFalse($keyResource, 'Gagal membuat RSA key sementara untuk test FCM.');
        $exported = openssl_pkey_export($keyResource, $privateKeyPem, null, $config);
        $this->assertTrue($exported, 'Gagal mengekspor RSA private key sementara untuk test FCM.');

        $path = tempnam(sys_get_temp_dir(), 'fcm_test_');
        file_put_contents($path, json_encode([
            'client_email' => 'test-sender@example-project.iam.gserviceaccount.com',
            'private_key'  => $privateKeyPem,
        ]));

        $this->tempCredentialsPath = $path;

        config()->set('services.firebase.credentials', $path);
        config()->set('services.firebase.project_id', 'test-project-123');
    }

    public function test_device_token_endpoints_require_authentication(): void
    {
        $this->postJson('/api/device-tokens', ['token' => 'abc', 'platform' => 'android'])
            ->assertStatus(401);
        $this->deleteJson('/api/device-tokens', ['token' => 'abc'])
            ->assertStatus(401);
    }

    public function test_upsert_and_transfer_device_token_between_users(): void
    {
        $userA = $this->makeUser('customer');
        $userB = $this->makeUser('customer');

        Sanctum::actingAs($userA);
        $this->postJson('/api/device-tokens', [
            'token'    => 'shared-token-123',
            'platform' => 'android',
        ])->assertOk();

        $this->assertDatabaseHas('device_tokens', [
            'user_id'  => $userA->id,
            'token'    => 'shared-token-123',
            'platform' => 'android',
        ]);

        // Pindah pemilik ke userB
        Sanctum::actingAs($userB);
        $this->postJson('/api/device-tokens', [
            'token'    => 'shared-token-123',
            'platform' => 'android',
        ])->assertOk();

        $this->assertSame(1, DeviceToken::count());
        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $userB->id,
            'token'   => 'shared-token-123',
        ]);
    }

    public function test_max_ten_device_tokens_per_user_evicts_oldest(): void
    {
        $user = $this->makeUser('customer');
        Sanctum::actingAs($user);

        for ($i = 1; $i <= 11; $i++) {
            $this->travelTo(now()->addSeconds(1));
            $this->postJson('/api/device-tokens', [
                'token'    => "token-{$i}",
                'platform' => 'android',
            ])->assertOk();
        }

        $this->assertSame(10, DeviceToken::where('user_id', $user->id)->count());
        $this->assertDatabaseMissing('device_tokens', ['token' => 'token-1']);
        $this->assertDatabaseHas('device_tokens', ['token' => 'token-2']);
        $this->assertDatabaseHas('device_tokens', ['token' => 'token-11']);
    }

    public function test_delete_device_token_only_deletes_own_and_returns_200_if_missing(): void
    {
        $userA = $this->makeUser('customer');
        $userB = $this->makeUser('customer');

        DeviceToken::create([
            'user_id'      => $userA->id,
            'token'        => 'token-owner-a',
            'platform'     => 'android',
            'last_used_at' => now(),
        ]);

        // User B tidak bisa menghapus token milik User A, tetap 200
        Sanctum::actingAs($userB);
        $this->deleteJson('/api/device-tokens', ['token' => 'token-owner-a'])->assertOk();
        $this->assertDatabaseHas('device_tokens', ['token' => 'token-owner-a', 'user_id' => $userA->id]);

        // Token tidak ada tetap 200
        $this->deleteJson('/api/device-tokens', ['token' => 'tidak-ada'])->assertOk();

        // User A menghapus miliknya sendiri
        Sanctum::actingAs($userA);
        $this->deleteJson('/api/device-tokens', ['token' => 'token-owner-a'])->assertOk();
        $this->assertDatabaseMissing('device_tokens', ['token' => 'token-owner-a']);
    }

    public function test_logout_and_deactivation_delete_user_device_tokens(): void
    {
        $owner = $this->makeUser('owner');
        $admin = $this->makeUser('admin');
        $token = $admin->createToken('android')->plainTextToken;

        DeviceToken::create([
            'user_id'      => $admin->id,
            'token'        => 'admin-device-1',
            'platform'     => 'android',
            'last_used_at' => now(),
        ]);

        // Logout menghapus device token pengguna
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertDatabaseMissing('device_tokens', ['user_id' => $admin->id]);

        // Penonaktifan admin oleh owner menghapus device token admin
        DeviceToken::create([
            'user_id'      => $admin->id,
            'token'        => 'admin-device-2',
            'platform'     => 'android',
            'last_used_at' => now(),
        ]);

        Sanctum::actingAs($owner);
        $this->putJson("/api/owner/admins/{$admin->id}", ['is_active' => false])
            ->assertOk();

        $this->assertDatabaseMissing('device_tokens', ['user_id' => $admin->id]);
    }

    public function test_push_sent_for_all_notification_types_as_data_only_strings_without_pii(): void
    {
        $this->configureFakeFirebase();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-access-token'], 200),
            'https://fcm.googleapis.com/v1/projects/test-project-123/messages:send' => Http::response(['name' => 'projects/test-project-123/messages/1'], 200),
        ]);

        $customer = $this->makeUser('customer');
        $admin = $this->makeUser('admin');

        DeviceToken::create([
            'user_id'      => $admin->id,
            'token'        => 'fcm-admin-token',
            'platform'     => 'android',
            'last_used_at' => now(),
        ]);
        DeviceToken::create([
            'user_id'      => $customer->id,
            'token'        => 'fcm-customer-token',
            'platform'     => 'android',
            'last_used_at' => now(),
        ]);

        [$product, $material, $color, $size] = $this->createOrderFixture();

        // 1. ORDER_NEW ke admin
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

        // 2. ORDER_STATUS ke customer
        Sanctum::actingAs($admin);
        $this->putJson("/api/orders/{$orderId}/status", ['status' => 'SEDANG_DIPROSES'])
            ->assertOk();

        // 3. ORDER_CANCELLED ke customer
        $order2 = Order::create([
            'code'          => 'ORD-CANCEL-1',
            'user_id'       => $customer->id,
            'customer_name' => $customer->name,
            'status'        => 'DITERIMA',
            'total_price'   => 100000,
        ]);
        Sanctum::actingAs($customer);
        $this->postJson("/api/orders/{$order2->id}/cancel")->assertOk();

        // 4. STOCK_LOW ke admin
        Sanctum::actingAs($admin);
        $stockRes = $this->postJson('/api/stock', [
            'name'         => 'Tinta Hitam',
            'unit'         => 'liter',
            'quantity'     => 10,
            'min_quantity' => 5,
        ])->assertStatus(201);
        $this->putJson('/api/stock/'.$stockRes->json('data.id'), ['quantity' => 3])->assertOk();

        // Access token hanya diambil sekali (di-cache)
        $oauthRequests = Http::recorded(fn (HttpClientRequest $req) => str_contains($req->url(), 'oauth2.googleapis.com/token'));
        $this->assertCount(1, $oauthRequests);

        $fcmRequests = Http::recorded(fn (HttpClientRequest $req) => str_contains($req->url(), 'messages:send'));
        $this->assertNotEmpty($fcmRequests);

        $byType = [];
        foreach ($fcmRequests as [$req]) {
            $body = $req->data();
            $this->assertArrayHasKey('message', $body);
            $this->assertArrayNotHasKey('notification', $body['message']);
            $this->assertSame('HIGH', $body['message']['android']['priority']);
            $this->assertSame('86400s', $body['message']['android']['ttl']);

            $data = $body['message']['data'];
            foreach ($data as $k => $v) {
                $this->assertIsString($v, "Nilai data['{$k}'] harus string");
            }

            // Pastikan tidak ada data sensitif
            $encoded = json_encode($data);
            $this->assertStringNotContainsString($customer->name, $encoded);
            $this->assertStringNotContainsString($customer->email, $encoded);
            $this->assertStringNotContainsString($customer->phone, $encoded);
            $this->assertArrayNotHasKey('total_price', $data);
            $this->assertArrayNotHasKey('nominal', $data);
            $this->assertArrayHasKey('notification_id', $data);

            $byType[$data['type']] = $data;
        }

        $this->assertCount(4, $byType);
        $this->assertSame($orderCode, $byType['ORDER_NEW']['order_code']);
        $this->assertSame((string) $orderId, $byType['ORDER_NEW']['order_id']);

        $this->assertSame($orderCode, $byType['ORDER_STATUS']['order_code']);
        $this->assertSame('SEDANG_DIPROSES', $byType['ORDER_STATUS']['status']);

        $this->assertSame('ORD-CANCEL-1', $byType['ORDER_CANCELLED']['order_code']);
        $this->assertSame('DIBATALKAN', $byType['ORDER_CANCELLED']['status']);

        $this->assertSame('Tinta Hitam', $byType['STOCK_LOW']['item_name']);
        $this->assertSame('3', $byType['STOCK_LOW']['jumlah']);
    }

    public function test_invalid_fcm_tokens_unregistered_and_not_found_are_deleted(): void
    {
        $this->configureFakeFirebase();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-access-token'], 200),
            'https://fcm.googleapis.com/v1/projects/test-project-123/messages:send' => Http::sequence()
                ->push([
                    'error' => [
                        'code'    => 404,
                        'status'  => 'NOT_FOUND',
                        'details' => [['errorCode' => 'UNREGISTERED']],
                    ],
                ], 404)
                ->push([
                    'error' => [
                        'code'   => 400,
                        'status' => 'NOT_FOUND',
                    ],
                ], 400),
        ]);

        $customer = $this->makeUser('customer');
        $admin = $this->makeUser('admin');

        DeviceToken::create([
            'user_id'      => $customer->id,
            'token'        => 'stale-unregistered',
            'platform'     => 'android',
            'last_used_at' => now(),
        ]);
        DeviceToken::create([
            'user_id'      => $customer->id,
            'token'        => 'stale-not-found',
            'platform'     => 'android',
            'last_used_at' => now(),
        ]);

        $order = Order::create([
            'code'          => 'ORD-STALE-1',
            'user_id'       => $customer->id,
            'customer_name' => $customer->name,
            'status'        => 'DITERIMA',
            'total_price'   => 50000,
        ]);

        Sanctum::actingAs($admin);
        $this->putJson("/api/orders/{$order->id}/status", ['status' => 'SEDANG_DIPROSES'])
            ->assertOk();

        $this->assertSame(0, DeviceToken::where('user_id', $customer->id)->count());
    }

    public function test_missing_credentials_skips_fcm_silently(): void
    {
        config()->set('services.firebase.credentials', null);
        config()->set('services.firebase.project_id', null);

        Http::fake();

        $customer = $this->makeUser('customer');
        $admin = $this->makeUser('admin');

        DeviceToken::create([
            'user_id'      => $customer->id,
            'token'        => 'valid-token',
            'platform'     => 'android',
            'last_used_at' => now(),
        ]);

        $order = Order::create([
            'code'          => 'ORD-NOCRED-1',
            'user_id'       => $customer->id,
            'customer_name' => $customer->name,
            'status'        => 'DITERIMA',
            'total_price'   => 50000,
        ]);

        Sanctum::actingAs($admin);
        $this->putJson("/api/orders/{$order->id}/status", ['status' => 'SEDANG_DIPROSES'])
            ->assertOk();

        Http::assertNothingSent();
        $this->assertDatabaseHas('notifications', [
            'user_id'  => $customer->id,
            'type'     => 'ORDER_STATUS',
            'order_id' => $order->id,
        ]);
    }

    public function test_fcm_failure_does_not_break_order_creation_or_in_app_notification(): void
    {
        $this->configureFakeFirebase();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-access-token'], 200),
            'https://fcm.googleapis.com/v1/projects/test-project-123/messages:send' => Http::response(['error' => 'internal'], 500),
        ]);

        $customer = $this->makeUser('customer');
        $admin = $this->makeUser('admin');

        DeviceToken::create([
            'user_id'      => $admin->id,
            'token'        => 'admin-token-keep',
            'platform'     => 'android',
            'last_used_at' => now(),
        ]);

        [$product, $material, $color, $size] = $this->createOrderFixture();

        Sanctum::actingAs($customer);
        $res = $this->postJson('/api/orders', [
            'product_id'    => $product->id,
            'material_id'   => $material->id,
            'color_id'      => $color->id,
            'size_id'       => $size->id,
            'print_size_id' => 1,
            'quantity'      => 1,
            'notes'         => 'Cek gagal fcm',
        ])->assertStatus(201);

        $orderId = $res->json('data.id');

        $this->assertDatabaseHas('orders', ['id' => $orderId]);
        $this->assertDatabaseHas('notifications', [
            'user_id'  => $admin->id,
            'type'     => 'ORDER_NEW',
            'order_id' => $orderId,
        ]);
        // Token tetap ada karena 500 bukan UNREGISTERED/NOT_FOUND
        $this->assertDatabaseHas('device_tokens', ['token' => 'admin-token-keep']);
    }
}
