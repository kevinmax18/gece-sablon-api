<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\Category;
use App\Models\CategoryColor;
use App\Models\CategorySize;
use App\Models\EmailOtp;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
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
        Mail::fake();
        Cache::flush();
    }

    private function createTestSchema(): void
    {
        foreach ([
            'device_tokens',
            'email_otps',
            'personal_access_tokens',
            'activity_logs',
            'production_stages',
            'order_items',
            'print_sizes',
            'orders',
            'transactions',
            'stock_items',
            'product_materials',
            'product_colors',
            'product_sizes',
            'products',
            'category_colors',
            'category_sizes',
            'categories',
            'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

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

        $tokensMigration = require database_path('migrations/2026_11_18_063724_create_personal_access_tokens_table.php');
        $tokensMigration->up();

        $otpMigration = require database_path('migrations/2026_12_06_000001_add_email_verification_and_email_otps_table.php');
        $otpMigration->up();

        $deviceTokensMigration = require database_path('migrations/2026_12_24_000001_create_device_tokens_table.php');
        $deviceTokensMigration->up();

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('catatan_ukuran', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('category_colors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('nama', 40);
            $table->string('hex', 7);
            $table->timestamps();
        });

        Schema::create('category_sizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('label', 10);
            $table->unsignedInteger('lebar_badan');
            $table->unsignedInteger('panjang_badan');
            $table->unsignedInteger('lengan_pendek')->nullable();
            $table->unsignedInteger('lengan_panjang')->nullable();
            $table->unsignedInteger('lebar_bawah')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('category_id')->constrained('categories');
            $table->string('material')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('base_price')->default(0);
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_colors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('category_color_id')->nullable();
            $table->string('name');
            $table->string('hex');
        });

        Schema::create('product_sizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('category_size_id')->nullable();
            $table->string('label');
            $table->unsignedInteger('extra_price')->default(0);
        });

        Schema::create('product_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('extra_price')->default(0);
            $table->boolean('is_default')->default(false);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('user_id')->nullable();
            $table->string('created_via')->default('customer');
            $table->foreignId('created_by')->nullable();
            $table->string('customer_name');
            $table->string('customer_phone');
            $table->string('status')->default('DITERIMA');
            $table->unsignedInteger('total_price')->default(0);
            $table->text('notes')->nullable();
            $table->string('design_path')->nullable();
            $table->boolean('shirt_arrived')->default(false);
            $table->boolean('dtf_arrived')->default(false);
            $table->boolean('ready_to_press')->default(false);
            $table->timestamp('production_updated_at')->nullable();
            $table->foreignId('production_updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable();
            $table->string('product_name');
            $table->string('material_name')->nullable();
            $table->string('color_name');
            $table->string('size_label');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price');
        });

        $printSizesMigration = require database_path('migrations/2026_12_26_000001_create_print_sizes_table.php');
        $printSizesMigration->up();

        Schema::create('production_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('stage');
            $table->unsignedInteger('seq');
            $table->boolean('is_done')->default(false);
            $table->timestamp('done_at')->nullable();
            $table->foreignId('updated_by')->nullable();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable();
            $table->string('actor_name');
            $table->string('action');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('unit');
            $table->decimal('quantity', 10, 2)->default(0);
            $table->decimal('min_quantity', 10, 2)->default(0);
            $table->foreignId('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable();
            $table->string('source')->default('manual');
            $table->string('type');
            $table->string('category');
            $table->unsignedInteger('amount');
            $table->string('description')->nullable();
            $table->date('trx_date');
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });
    }

    private function makeUser(string $name, string $email, string $phone, string $role): User
    {
        $user = new User([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'password' => 'StrongPass1!',
        ]);
        $user->role = $role;
        $user->is_active = true;
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    public function test_html_input_is_rejected_on_strict_and_long_text_fields(): void
    {
        $owner = $this->makeUser('Owner', 'owner-xss@example.com', '081100000010', 'owner');
        $ownerToken = $owner->createToken('android')->plainTextToken;

        // Register: nama tidak boleh mengandung < atau >
        $this->postJson('/api/register', [
            'name' => '<script>alert(1)</script>',
            'email' => 'xss@example.com',
            'phone' => '081200000011',
            'password' => 'StrongPass1!',
        ])->assertStatus(422)->assertJsonValidationErrors(['name']);

        // Kategori: nama strict (< atau > ditolak), catatan_ukuran longText (tag HTML ditolak, tanda < angka diperbolehkan)
        $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->postJson('/api/owner/categories', [
                'nama' => 'Kaos <b',
                'catatan_ukuran' => '<img src=x onerror=alert(1)>',
            ])->assertStatus(422)->assertJsonValidationErrors(['nama', 'catatan_ukuran']);

        $cat = Category::create(['nama' => 'Kaos Custom']);
        $color = CategoryColor::create(['category_id' => $cat->id, 'nama' => 'Hitam', 'hex' => '#111111']);
        $size = CategorySize::create(['category_id' => $cat->id, 'label' => 'M', 'lebar_badan' => 50, 'panjang_badan' => 70]);

        $product = Product::create(['name' => 'Kaos Polos', 'category_id' => $cat->id, 'base_price' => 50000, 'is_active' => true]);
        $product->colors()->create(['category_color_id' => $color->id, 'name' => $color->nama, 'hex' => $color->hex]);
        $product->sizes()->create(['category_size_id' => $size->id, 'label' => $size->label, 'extra_price' => 0]);

        // Order notes: tag HTML ditolak
        $customer = $this->makeUser('Cust', 'cust-xss@example.com', '081200000012', 'customer');
        $custToken = $customer->createToken('android')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$custToken)
            ->postJson('/api/orders', [
                'product_id' => $product->id,
                'color_id' => $color->id,
                'size_id' => $size->id,
                'print_size_id' => 1,
                'quantity' => 1,
                'notes' => 'Tolong sablon <b>tebal</b>',
            ])->assertStatus(422)->assertJsonValidationErrors(['notes']);

        // Transaksi: kategori strict, description longText
        $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->postJson('/api/finance/transactions', [
                'type' => 'expense',
                'category' => 'Operasional>',
                'amount' => 10000,
                'description' => '</script>uji',
                'trx_date' => now()->toDateString(),
            ])->assertStatus(422)->assertJsonValidationErrors(['category', 'description']);
    }

    public function test_customer_cannot_read_or_cancel_other_customers_order_and_wrong_role_gets_403(): void
    {
        $custA = $this->makeUser('Cust A', 'custa@example.com', '081200000021', 'customer');
        $custB = $this->makeUser('Cust B', 'custb@example.com', '081200000022', 'customer');
        $admin = $this->makeUser('Admin', 'admin-authz@example.com', '081200000023', 'admin');

        $orderA = Order::create([
            'code' => 'GEC-20261206-001',
            'user_id' => $custA->id,
            'created_via' => 'customer',
            'created_by' => $custA->id,
            'customer_name' => $custA->name,
            'customer_phone' => $custA->phone,
            'status' => 'DITERIMA',
            'total_price' => 50000,
        ]);

        $tokenB = $custB->createToken('android')->plainTextToken;
        $adminToken = $admin->createToken('android')->plainTextToken;

        // Customer B tidak bisa membaca atau membatalkan pesanan Customer A
        $this->withHeader('Authorization', 'Bearer '.$tokenB)
            ->getJson('/api/orders/'.$orderA->id)
            ->assertStatus(404);

        $this->withHeader('Authorization', 'Bearer '.$tokenB)
            ->postJson('/api/orders/'.$orderA->id.'/cancel')
            ->assertStatus(404);

        $this->assertSame('DITERIMA', $orderA->fresh()->status);

        // Customer ditolak 403 di rute staff dan owner
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$tokenB)
            ->getJson('/api/stock')
            ->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$tokenB)
            ->getJson('/api/finance/summary')
            ->assertStatus(403);

        // Admin ditolak 403 di rute owner
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->getJson('/api/owner/admins')
            ->assertStatus(403);
    }

    public function test_security_headers_and_non_leaky_404_and_500_responses(): void
    {
        $user = $this->makeUser('Header User', 'header@example.com', '081200000031', 'customer');
        $token = $user->createToken('android')->plainTextToken;

        // Respons terautentikasi memiliki semua header keamanan + Cache-Control: no-store
        $res = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/me');
        $res->assertStatus(200)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));

        // Respons auth juga memiliki Cache-Control: no-store
        $authRes = $this->postJson('/api/login', [
            'login' => 'header@example.com',
            'password' => 'Salah123!',
        ]);
        $authRes->assertStatus(401)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $authRes->headers->get('Cache-Control'));

        // 404 tidak membocorkan nama class model internal
        $notFound = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/orders/999999');
        $notFound->assertStatus(404)
            ->assertJson(['success' => false, 'message' => 'Data tidak ditemukan.']);
        $this->assertStringNotContainsString('App\\Models', $notFound->getContent());

        // 500 di mode produksi (app.debug = false) tidak membocorkan detail atau stack trace
        Route::get('/api/_test-error-500', function () {
            throw new \RuntimeException('Sensitive DB credential leak');
        });
        config(['app.debug' => false]);

        $errRes = $this->getJson('/api/_test-error-500');
        $errRes->assertStatus(500)
            ->assertJson([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server. Silakan coba lagi nanti.',
            ]);
        $this->assertStringNotContainsString('Sensitive DB credential leak', $errRes->getContent());
        $this->assertArrayNotHasKey('trace', $errRes->json());
        $this->assertArrayNotHasKey('exception', $errRes->json());
    }

    public function test_logout_and_deactivating_admin_revoke_tokens(): void
    {
        $owner = $this->makeUser('Owner', 'owner-tok@example.com', '081200000041', 'owner');
        $ownerToken = $owner->createToken('android')->plainTextToken;

        $admin = $this->makeUser('Admin', 'admin-tok@example.com', '081200000042', 'admin');
        $adminToken1 = $admin->createToken('android-1')->plainTextToken;
        $adminToken2 = $admin->createToken('android-2')->plainTextToken;

        // Logout mencabut token yang dipakai saja
        $this->withHeader('Authorization', 'Bearer '.$adminToken1)
            ->postJson('/api/logout')
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$adminToken1)
            ->getJson('/api/me')
            ->assertStatus(401);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$adminToken2)
            ->getJson('/api/me')
            ->assertStatus(200);

        // Menonaktifkan akun admin mencabut semua token akun itu
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->putJson('/api/owner/admins/'.$admin->id, ['is_active' => false])
            ->assertStatus(200);

        $this->assertSame(0, $admin->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$adminToken2)
            ->getJson('/api/me')
            ->assertStatus(401);
    }

    public function test_security_notification_mail_failure_does_not_abort_password_reset(): void
    {
        $user = $this->makeUser('MailFail', 'mailfail@example.com', '081200000051', 'customer');

        EmailOtp::create([
            'user_id' => $user->id,
            'purpose' => EmailOtp::PURPOSE_PASSWORD_RESET,
            'code_hash' => Hash::make('654321'),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'last_sent_at' => now(),
            'created_at' => now(),
        ]);

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->postJson('/api/password/reset', [
            'email' => 'mailfail@example.com',
            'code' => '654321',
            'password' => 'ResetBaru1!',
            'password_confirmation' => 'ResetBaru1!',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $this->assertTrue(Hash::check('ResetBaru1!', $user->fresh()->password));
    }

    public function test_unverified_login_does_not_reissue_active_otp_and_decrements_resend_after(): void
    {
        // 1. Register -> mengirim 1 OTP verifikasi
        $this->postJson('/api/register', [
            'name' => 'Rina',
            'email' => 'rina@example.com',
            'phone' => '081200000061',
            'password' => 'StrongPass1!',
        ])->assertStatus(201);

        $initialCode = null;
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$initialCode) {
            $initialCode = $mail->code;
            return $mail->hasTo('rina@example.com');
        });
        $this->assertNotNull($initialCode);

        // 2. Login segera -> 403 tanpa email baru, resend_after = 60, kode lama masih valid
        $rImmediate = $this->postJson('/api/login', [
            'login' => 'rina@example.com',
            'password' => 'StrongPass1!',
        ]);
        $rImmediate->assertStatus(403)
            ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED')
            ->assertJsonPath('data.resend_after', 60);
        Mail::assertSent(OtpMail::class, 1);

        // 3. Setelah 30 detik -> resend_after menurun (~30), tanpa email baru
        $this->travel(30)->seconds();
        $rMid = $this->postJson('/api/login', [
            'login' => 'rina@example.com',
            'password' => 'StrongPass1!',
        ]);
        $rMid->assertStatus(403)
            ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED')
            ->assertJsonPath('data.resend_after', 30);
        Mail::assertSent(OtpMail::class, 1);

        // 4. Setelah 60+ detik dengan kode masih aktif (TTL 10 menit) -> resend_after = 0, tetap tanpa email baru
        $this->travel(35)->seconds();
        $rAfterCooldown = $this->postJson('/api/login', [
            'login' => 'rina@example.com',
            'password' => 'StrongPass1!',
        ]);
        $rAfterCooldown->assertStatus(403)
            ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED')
            ->assertJsonPath('data.resend_after', 0);
        Mail::assertSent(OtpMail::class, 1);

        // Kode lama masih valid untuk verifikasi!
        $user = User::where('email', 'rina@example.com')->firstOrFail();
        $otp = EmailOtp::where('user_id', $user->id)->firstOrFail();
        $this->assertTrue(Hash::check($initialCode, $otp->code_hash));

        // 5. Setelah kode kedaluwarsa (>10 menit) dan jeda lewat -> email baru dikirim, resend_after = 60
        $this->travel(10)->minutes();
        $rExpired = $this->postJson('/api/login', [
            'login' => 'rina@example.com',
            'password' => 'StrongPass1!',
        ]);
        $rExpired->assertStatus(403)
            ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED')
            ->assertJsonPath('data.resend_after', 60);
        Mail::assertSent(OtpMail::class, 2);
    }

    public function test_svg_upload_returns_single_indonesian_error_message(): void
    {
        app()->setLocale('id');

        $owner = $this->makeUser('Owner', 'owner-svg@example.com', '081200000071', 'owner');
        $ownerToken = $owner->createToken('android')->plainTextToken;

        $cat = Category::create(['nama' => 'Kaos SVG']);
        $color = CategoryColor::create(['category_id' => $cat->id, 'nama' => 'Hitam', 'hex' => '#111111']);
        $size = CategorySize::create(['category_id' => $cat->id, 'label' => 'M', 'lebar_badan' => 50, 'panjang_badan' => 70]);
        $product = Product::create(['name' => 'Kaos Polos', 'category_id' => $cat->id, 'base_price' => 50000, 'is_active' => true]);
        $product->colors()->create(['category_color_id' => $color->id, 'name' => $color->nama, 'hex' => $color->hex]);
        $product->sizes()->create(['category_size_id' => $size->id, 'label' => $size->label, 'extra_price' => 0]);

        $svg = UploadedFile::fake()->createWithContent(
            'malicious.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );

        $expectedMessage = 'Gambar gagal diunggah. Pastikan formatnya JPG, PNG, atau WebP dan ukurannya maksimal 10 MB.';

        // 1. Upload gambar produk
        $resProduct = $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->post('/api/owner/products/'.$product->id.'/image', [
                'image' => $svg,
            ], ['Accept' => 'application/json']);

        $resProduct->assertStatus(422)
            ->assertJsonCount(1, 'errors.image')
            ->assertJsonPath('errors.image.0', $expectedMessage);

        // 2. Upload desain pesanan
        $customer = $this->makeUser('Cust', 'cust-svg@example.com', '081200000072', 'customer');
        $custToken = $customer->createToken('android')->plainTextToken;

        $resOrder = $this->withHeader('Authorization', 'Bearer '.$custToken)
            ->post('/api/orders', [
                'product_id' => $product->id,
                'color_id' => $color->id,
                'size_id' => $size->id,
                'print_size_id' => 1,
                'quantity' => 1,
                'design' => $svg,
            ], ['Accept' => 'application/json']);

        $resOrder->assertStatus(422)
            ->assertJsonCount(1, 'errors.design')
            ->assertJsonPath('errors.design.0', $expectedMessage);

        // 3. Upload slide welcome
        $resSlide = $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->post('/api/staff/welcome-slides', [
                'image' => $svg,
            ], ['Accept' => 'application/json']);

        $resSlide->assertStatus(422)
            ->assertJsonCount(1, 'errors.image')
            ->assertJsonPath('errors.image.0', $expectedMessage);
    }

    public function test_finance_routes_always_return_403_for_admin_and_customer_even_with_invalid_input(): void
    {
        $admin = $this->makeUser('Admin', 'admin-fin@example.com', '081200000081', 'admin');
        $customer = $this->makeUser('Cust', 'cust-fin@example.com', '081200000082', 'customer');

        $tokens = [
            'admin' => $admin->createToken('android')->plainTextToken,
            'customer' => $customer->createToken('android')->plainTextToken,
        ];

        foreach ($tokens as $token) {
            $this->app['auth']->forgetGuards();
            $this->withHeader('Authorization', 'Bearer '.$token)
                ->getJson('/api/finance/summary?from=invalid-date')
                ->assertStatus(403);

            $this->app['auth']->forgetGuards();
            $this->withHeader('Authorization', 'Bearer '.$token)
                ->getJson('/api/finance/transactions?type=invalid&from=2026-01-01')
                ->assertStatus(403);

            $this->app['auth']->forgetGuards();
            $this->withHeader('Authorization', 'Bearer '.$token)
                ->postJson('/api/finance/transactions', [])
                ->assertStatus(403);

            $this->app['auth']->forgetGuards();
            $this->withHeader('Authorization', 'Bearer '.$token)
                ->postJson('/api/finance/transactions', [
                    'type' => 'expense',
                    'category' => 'Operasional',
                    'amount' => 10000,
                    'trx_date' => '2026-12-07',
                ])
                ->assertStatus(403);

            $this->app['auth']->forgetGuards();
            $this->withHeader('Authorization', 'Bearer '.$token)
                ->putJson('/api/finance/transactions/1', ['amount' => -5])
                ->assertStatus(403);

            $this->app['auth']->forgetGuards();
            $this->withHeader('Authorization', 'Bearer '.$token)
                ->deleteJson('/api/finance/transactions/1')
                ->assertStatus(403);
        }
    }
}
