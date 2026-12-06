<?php

namespace Tests\Feature;

use App\Models\EmailOtp;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PasswordPolicyTest extends TestCase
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
        Schema::dropIfExists('email_otps');
        Schema::dropIfExists('personal_access_tokens');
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

        $tokensMigration = require database_path('migrations/2026_11_18_063724_create_personal_access_tokens_table.php');
        $tokensMigration->up();

        $otpMigration = require database_path('migrations/2026_12_06_000001_add_email_verification_and_email_otps_table.php');
        $otpMigration->up();
    }

    /** @return array<string, string> */
    private function invalidPasswords(): array
    {
        return [
            'hanya huruf' => 'abcdefghi',
            'hanya angka' => '123456789',
            '7 karakter' => 'Abc1234',
            'lebih dari 72 karakter' => str_repeat('a1', 37), // 74 chars
        ];
    }

    public function test_register_enforces_strong_password_rule(): void
    {
        foreach ($this->invalidPasswords() as $label => $badPassword) {
            $this->postJson('/api/register', [
                'name' => 'Test User',
                'email' => 'reg_'.md5($label).'@example.com',
                'phone' => '08120000'.random_int(1000, 9999),
                'password' => $badPassword,
            ])->assertStatus(422)->assertJsonValidationErrors(['password']);
        }

        $this->postJson('/api/register', [
            'name' => 'Test User Valid',
            'email' => 'regvalid@example.com',
            'phone' => '081200009999',
            'password' => 'Abcdef12',
        ])->assertStatus(201);
    }

    public function test_owner_create_admin_enforces_strong_password_rule(): void
    {
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner@example.com',
            'phone' => '081100000001',
            'password' => 'OwnerPass1',
            'role' => 'owner',
            'is_active' => true,
        ]);
        $owner->email_verified_at = now();
        $owner->save();
        $ownerToken = $owner->createToken('android')->plainTextToken;

        foreach ($this->invalidPasswords() as $label => $badPassword) {
            $this->withHeader('Authorization', 'Bearer '.$ownerToken)
                ->postJson('/api/owner/admins', [
                    'name' => 'Admin Bad',
                    'email' => 'adm_'.md5($label).'@example.com',
                    'phone' => '08130000'.random_int(1000, 9999),
                    'password' => $badPassword,
                ])->assertStatus(422)->assertJsonValidationErrors(['password']);
        }

        $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->postJson('/api/owner/admins', [
                'name' => 'Admin Valid',
                'email' => 'admvalid@example.com',
                'phone' => '081300009999',
                'password' => 'AdminPass1',
            ])->assertStatus(201);
    }

    public function test_owner_reset_admin_password_enforces_roles_rules_and_revokes_tokens(): void
    {
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner2@example.com',
            'phone' => '081100000002',
            'password' => 'OwnerPass1',
            'role' => 'owner',
            'is_active' => true,
        ]);
        $owner->email_verified_at = now();
        $owner->save();
        $ownerToken = $owner->createToken('android')->plainTextToken;

        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin2@example.com',
            'phone' => '081100000003',
            'password' => 'AdminPass1',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $admin->email_verified_at = now();
        $admin->save();
        $adminToken = $admin->createToken('android')->plainTextToken;

        $customer = User::create([
            'name' => 'Customer',
            'email' => 'cust2@example.com',
            'phone' => '081100000004',
            'password' => 'CustPass1',
            'role' => 'customer',
            'is_active' => true,
        ]);
        $customerToken = $customer->createToken('android')->plainTextToken;

        // Admin dan customer ditolak 403
        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->putJson('/api/owner/admins/'.$admin->id, ['password' => 'NewPass123'])
            ->assertStatus(403);
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$customerToken)
            ->putJson('/api/owner/admins/'.$admin->id, ['password' => 'NewPass123'])
            ->assertStatus(403);
        $this->app['auth']->forgetGuards();

        // Target owner atau customer ditolak (404)
        $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->putJson('/api/owner/admins/'.$owner->id, ['password' => 'NewPass123'])
            ->assertStatus(404);
        $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->putJson('/api/owner/admins/'.$customer->id, ['password' => 'NewPass123'])
            ->assertStatus(404);

        // Aturan kata sandi ditegakkan
        foreach ($this->invalidPasswords() as $badPassword) {
            $this->withHeader('Authorization', 'Bearer '.$ownerToken)
                ->putJson('/api/owner/admins/'.$admin->id, ['password' => $badPassword])
                ->assertStatus(422)->assertJsonValidationErrors(['password']);
        }

        // Sukses oleh Owner: mencabut semua token Sanctum admin, tidak mengubah email_verified_at
        $verifiedBefore = $admin->email_verified_at->toDateTimeString();
        $res = $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->putJson('/api/owner/admins/'.$admin->id, ['password' => 'NewAdminPass9']);

        $res->assertStatus(200)->assertJsonPath('success', true);
        $this->assertArrayNotHasKey('password', $res->json('data'));

        $admin->refresh();
        $this->assertTrue(Hash::check('NewAdminPass9', $admin->password));
        $this->assertSame($verifiedBefore, $admin->email_verified_at->toDateTimeString());

        // Token lama admin menjadi 401
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->getJson('/api/me')
            ->assertStatus(401);
    }

    public function test_reset_password_via_otp_enforces_strong_password_rule(): void
    {
        $user = User::create([
            'name' => 'Reset User',
            'email' => 'resetuser@example.com',
            'phone' => '081100000005',
            'password' => 'OldPass123',
            'role' => 'customer',
            'is_active' => true,
        ]);

        EmailOtp::create([
            'user_id' => $user->id,
            'purpose' => EmailOtp::PURPOSE_PASSWORD_RESET,
            'code_hash' => Hash::make('123456'),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'last_sent_at' => now(),
            'created_at' => now(),
        ]);

        foreach ($this->invalidPasswords() as $badPassword) {
            Cache::flush();
            $this->postJson('/api/password/reset', [
                'email' => 'resetuser@example.com',
                'code' => '123456',
                'password' => $badPassword,
                'password_confirmation' => $badPassword,
            ])->assertStatus(422)->assertJsonValidationErrors(['password']);
        }

        Cache::flush();
        $this->postJson('/api/password/reset', [
            'email' => 'resetuser@example.com',
            'code' => '123456',
            'password' => 'NewPass123',
            'password_confirmation' => 'NewPass123',
        ])->assertStatus(200)->assertJsonPath('success', true);
    }
}
