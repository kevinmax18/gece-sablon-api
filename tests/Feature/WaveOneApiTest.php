<?php

namespace Tests\Feature;

use App\Models\DeviceToken;
use App\Models\EmailOtp;
use App\Models\Notification;
use App\Models\Order;
use App\Models\User;
use App\Models\WorkshopSetting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WaveOneApiTest extends TestCase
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
    }

    private function createTestSchema(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('device_tokens');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('email_otps');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('workshop_settings');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('users');
        Schema::enableForeignKeyConstraints();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 20)->unique();
            $table->string('avatar_path')->nullable();
            $table->string('password');
            $table->string('role')->default('customer');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $tokensMigration = require database_path('migrations/2026_11_18_063724_create_personal_access_tokens_table.php');
        $tokensMigration->up();

        $otpMigration = require database_path('migrations/2026_12_06_000001_add_email_verification_and_email_otps_table.php');
        $otpMigration->up();

        $settingsMigration = require database_path('migrations/2026_11_30_000001_create_workshop_settings_table.php');
        $settingsMigration->up();

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('user_id')->constrained('users');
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

        $ordersMigration = require database_path('migrations/2026_12_25_000001_make_orders_user_id_nullable_null_on_delete.php');
        $ordersMigration->up();

        $notifMigration = require database_path('migrations/2026_12_14_000001_create_notifications_table.php');
        $notifMigration->up();

        $deviceTokensMigration = require database_path('migrations/2026_12_24_000001_create_device_tokens_table.php');
        $deviceTokensMigration->up();
    }

    private function makeUser(string $role, string $email, string $phone, string $password = 'Password1!', ?string $avatarPath = null): User
    {
        $user = new User([
            'name'     => ucfirst($role).' Uji',
            'email'    => $email,
            'phone'    => $phone,
            'password' => $password,
        ]);
        $user->role = $role;
        $user->is_active = true;
        $user->email_verified_at = now();
        $user->avatar_path = $avatarPath;
        $user->save();

        return $user;
    }

    private function makeOrder(User $user, string $code, string $status): Order
    {
        return Order::create([
            'code'           => $code,
            'user_id'        => $user->id,
            'created_via'    => 'customer',
            'created_by'     => $user->id,
            'customer_name'  => $user->name,
            'customer_phone' => $user->phone,
            'status'         => $status,
            'total_price'    => 100000,
            'notes'          => 'Catatan uji',
        ]);
    }

    private function loginToken(string $email, string $password = 'Password1!', ?string $deviceName = null): array
    {
        $payload = ['login' => $email, 'password' => $password];
        if ($deviceName !== null) {
            $payload['device_name'] = $deviceName;
        }

        $res = $this->postJson('/api/login', $payload)->assertStatus(200);

        return [
            'token' => $res->json('data.token'),
            'id'    => (int) explode('|', $res->json('data.token'), 2)[0],
        ];
    }

    public function test_sessions_endpoints_require_authentication(): void
    {
        $this->getJson('/api/sessions')->assertStatus(401);
        $this->deleteJson('/api/sessions/1')->assertStatus(401);
        $this->deleteJson('/api/sessions')->assertStatus(401);
    }

    public function test_login_validates_device_name_and_defaults_to_android(): void
    {
        $user = $this->makeUser('customer', 'cust@example.com', '081211111111');

        $this->postJson('/api/login', [
            'login'       => $user->email,
            'password'    => 'Password1!',
            'device_name' => str_repeat('a', 61),
        ])->assertStatus(422)->assertJsonValidationErrors(['device_name']);

        $this->postJson('/api/login', [
            'login'       => $user->email,
            'password'    => 'Password1!',
            'device_name' => '<script>bad</script>',
        ])->assertStatus(422)->assertJsonValidationErrors(['device_name']);

        $defaultLogin = $this->loginToken($user->email);
        $customLogin = $this->loginToken($user->email, 'Password1!', 'Pixel 8 Pro');

        $this->assertDatabaseHas('personal_access_tokens', [
            'id'   => $defaultLogin['id'],
            'name' => 'Android',
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'id'   => $customLogin['id'],
            'name' => 'Pixel 8 Pro',
        ]);
    }

    public function test_sessions_list_and_revoke_respect_ownership_and_current_session(): void
    {
        $alice = $this->makeUser('customer', 'alice@example.com', '081222222201');
        $bob = $this->makeUser('admin', 'bob@example.com', '081222222202');

        $aliceDev1 = $this->loginToken($alice->email, 'Password1!', 'HP Alice 1');
        $aliceDev2 = $this->loginToken($alice->email, 'Password1!', 'HP Alice 2');
        $aliceDev3 = $this->loginToken($alice->email, 'Password1!', 'Tablet Alice');
        $bobDev = $this->loginToken($bob->email, 'Password1!', 'Laptop Bob');

        // List sesi Alice dari device 1
        $list = $this->withHeader('Authorization', 'Bearer '.$aliceDev1['token'])
            ->getJson('/api/sessions')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $items = $list->json('data');
        $this->assertCount(3, $items);

        $byId = collect($items)->keyBy('id');
        $this->assertTrue($byId[$aliceDev1['id']]['is_current']);
        $this->assertFalse($byId[$aliceDev2['id']]['is_current']);
        $this->assertSame('HP Alice 2', $byId[$aliceDev2['id']]['device_name']);
        $this->assertArrayHasKey('last_used_at', $byId[$aliceDev1['id']]);
        $this->assertArrayNotHasKey('token', $byId[$aliceDev1['id']]);

        // Tidak bisa cabut sesi saat ini
        $this->withHeader('Authorization', 'Bearer '.$aliceDev1['token'])
            ->deleteJson('/api/sessions/'.$aliceDev1['id'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'CANNOT_REVOKE_CURRENT_SESSION');

        // Tidak bisa cabut sesi milik orang lain (404)
        $this->withHeader('Authorization', 'Bearer '.$aliceDev1['token'])
            ->deleteJson('/api/sessions/'.$bobDev['id'])
            ->assertStatus(404);

        // Cabut satu sesi lain milik sendiri
        $this->withHeader('Authorization', 'Bearer '.$aliceDev1['token'])
            ->deleteJson('/api/sessions/'.$aliceDev2['id'])
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$aliceDev2['token'])
            ->getJson('/api/me')
            ->assertStatus(401);

        // Cabut semua sesi lain milik sendiri -> sisa aliceDev3 (1)
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$aliceDev1['token'])
            ->deleteJson('/api/sessions')
            ->assertStatus(200)
            ->assertJsonPath('data.revoked_count', 1);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$aliceDev3['token'])
            ->getJson('/api/me')
            ->assertStatus(401);

        // Sesi saat ini Alice dan sesi Bob tetap valid
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$aliceDev1['token'])
            ->getJson('/api/me')
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$bobDev['token'])
            ->getJson('/api/me')
            ->assertStatus(200);
    }

    public function test_delete_me_enforces_auth_role_password_and_active_orders(): void
    {
        $this->deleteJson('/api/me', ['password' => 'Password1!'])->assertStatus(401);

        $admin = $this->makeUser('admin', 'adm@example.com', '081233333301');
        $owner = $this->makeUser('owner', 'own@example.com', '081233333302');
        $customer = $this->makeUser('customer', 'custdel@example.com', '081233333303');

        $adminToken = $this->loginToken($admin->email)['token'];
        $ownerToken = $this->loginToken($owner->email)['token'];
        $custToken = $this->loginToken($customer->email)['token'];

        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->deleteJson('/api/me', ['password' => 'Password1!'])
            ->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->deleteJson('/api/me', ['password' => 'Password1!'])
            ->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$custToken)
            ->deleteJson('/api/me', ['password' => 'WrongPass1!'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        // 2 pesanan aktif + 1 selesai + 1 dibatalkan -> ditolak 409 dengan active_orders_count = 2
        $this->makeOrder($customer, 'GEC-20261225-001', 'DITERIMA');
        $this->makeOrder($customer, 'GEC-20261225-002', 'PRESSING');
        $this->makeOrder($customer, 'GEC-20261225-003', 'SELESAI');
        $this->makeOrder($customer, 'GEC-20261225-004', 'DIBATALKAN');

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$custToken)
            ->deleteJson('/api/me', ['password' => 'Password1!'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'ACCOUNT_HAS_ACTIVE_ORDERS')
            ->assertJsonPath('active_orders_count', 2);

        $this->assertDatabaseHas('users', ['id' => $customer->id]);
    }

    public function test_delete_me_succeeds_with_only_finished_or_cancelled_orders(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/cust-del.png', 'png-bytes');

        $customer = $this->makeUser('customer', 'custok@example.com', '081244444401', 'Password1!', 'avatars/cust-del.png');
        $custToken = $this->loginToken($customer->email)['token'];

        $doneOrder = $this->makeOrder($customer, 'GEC-20261225-010', 'SELESAI');
        $cancelledOrder = $this->makeOrder($customer, 'GEC-20261225-011', 'DIBATALKAN');

        DeviceToken::create([
            'user_id'      => $customer->id,
            'token'        => 'fcm-token-delete-me-test',
            'platform'     => 'android',
            'last_used_at' => now(),
        ]);

        Notification::create([
            'user_id'  => $customer->id,
            'type'     => 'ORDER_STATUS',
            'data'     => ['order_code' => $doneOrder->code, 'status' => 'SELESAI'],
            'order_id' => $doneOrder->id,
        ]);

        EmailOtp::create([
            'user_id'      => $customer->id,
            'purpose'      => EmailOtp::PURPOSE_PASSWORD_RESET,
            'code_hash'    => Hash::make('123456'),
            'attempts'     => 0,
            'expires_at'   => now()->addMinutes(10),
            'last_sent_at' => now(),
            'created_at'   => now(),
        ]);

        $this->withHeader('Authorization', 'Bearer '.$custToken)
            ->deleteJson('/api/me', ['password' => 'Password1!'])
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('users', ['id' => $customer->id]);
        $this->assertDatabaseMissing('device_tokens', ['user_id' => $customer->id]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $customer->id]);
        $this->assertDatabaseMissing('email_otps', ['user_id' => $customer->id]);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $customer->id)->count());
        Storage::disk('public')->assertMissing('avatars/cust-del.png');

        // Pesanan lama tetap ada dengan salinan nama dan no HP serta user_id = null
        $this->assertDatabaseHas('orders', [
            'id'             => $doneOrder->id,
            'user_id'        => null,
            'customer_name'  => 'Customer Uji',
            'customer_phone' => '081244444401',
        ]);
        $this->assertDatabaseHas('orders', [
            'id'             => $cancelledOrder->id,
            'user_id'        => null,
            'customer_name'  => 'Customer Uji',
            'customer_phone' => '081244444401',
        ]);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$custToken)
            ->getJson('/api/me')
            ->assertStatus(401);
    }

    public function test_workshop_phone_reservation_rules(): void
    {
        WorkshopSetting::updateOrCreate(['key' => 'no_whatsapp'], ['value' => '081299990000']);

        // Register pelanggan dengan nomor sama persis atau +62 -> 422 PHONE_RESERVED
        $this->postJson('/api/register', [
            'name'     => 'Calon Pelanggan',
            'email'    => 'reserved1@example.com',
            'phone'    => '081299990000',
            'password' => 'StrongPass1!',
        ])->assertStatus(422)->assertJsonPath('code', 'PHONE_RESERVED');

        $this->postJson('/api/register', [
            'name'     => 'Calon Pelanggan 2',
            'email'    => 'reserved2@example.com',
            'phone'    => '+62 812-9999-0000',
            'password' => 'StrongPass1!',
        ])->assertStatus(422)->assertJsonPath('code', 'PHONE_RESERVED');

        // PUT /api/profile pelanggan -> 422 PHONE_RESERVED (sama persis & +62)
        $customer = $this->makeUser('customer', 'cphone@example.com', '081255550001');
        $admin = $this->makeUser('admin', 'aphone@example.com', '081255550002');
        $owner = $this->makeUser('owner', 'ophone@example.com', '081255550003');

        $custToken = $this->loginToken($customer->email)['token'];
        $adminToken = $this->loginToken($admin->email)['token'];
        $ownerToken = $this->loginToken($owner->email)['token'];

        $this->withHeader('Authorization', 'Bearer '.$custToken)
            ->putJson('/api/profile', ['name' => 'Pelanggan', 'phone' => '081299990000'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'PHONE_RESERVED');

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$custToken)
            ->putJson('/api/profile', ['name' => 'Pelanggan', 'phone' => '+6281299990000'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'PHONE_RESERVED');

        // Admin dan Owner BOLEH memakai nomor WA workshop
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->putJson('/api/profile', ['name' => 'Admin WS', 'phone' => '+6281299990000'])
            ->assertStatus(200)
            ->assertJsonPath('data.phone', '081299990000');

        // Kembalikan admin ke nomor lain agar owner bisa pakai nomor WA workshop
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->putJson('/api/profile', ['name' => 'Admin WS', 'phone' => '081255550002'])
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->putJson('/api/profile', ['name' => 'Owner WS', 'phone' => '081299990000'])
            ->assertStatus(200)
            ->assertJsonPath('data.phone', '081299990000');

        $baseContact = [
            'nama_workshop'   => 'GeCe Screen Printing',
            'alamat'          => 'Jl. Uji No. 1',
            'jam_operasional' => 'Senin - Sabtu, 09.00 - 17.00',
        ];

        // Staf mengubah WA workshop menjadi nomor yang dipakai pelanggan -> 422 PHONE_IN_USE_BY_ACCOUNT
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->putJson('/api/staff/workshop-contact', $baseContact + ['no_whatsapp' => '081255550001'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'PHONE_IN_USE_BY_ACCOUNT');

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->putJson('/api/staff/workshop-contact', $baseContact + ['no_whatsapp' => '+62 812-5555-0001'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'PHONE_IN_USE_BY_ACCOUNT');

        // Staf mengubah WA workshop menjadi nomor yang dipakai ADMIN/OWNER -> 200 boleh
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->putJson('/api/staff/workshop-contact', $baseContact + ['no_whatsapp' => '081255550002'])
            ->assertStatus(200)
            ->assertJsonPath('data.no_whatsapp', '081255550002');
    }
}
