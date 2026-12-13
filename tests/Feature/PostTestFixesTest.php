<?php

namespace Tests\Feature;

use App\Mail\PasswordChangedMail;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PostTestFixesTest extends TestCase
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

    private function makeUser(string $name, string $email, string $phone, string $password, string $role): User
    {
        $user = new User([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'password' => $password,
        ]);
        $user->role = $role;
        $user->is_active = true;
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    public function test_register_returns_error_codes_for_unique_email_unique_phone_invalid_phone_and_weak_password(): void
    {
        $this->makeUser('Existing User', 'existing@example.com', '081234567890', 'StrongPass1!', 'customer');

        // Email unik
        $this->postJson('/api/register', [
            'name' => 'Baru',
            'email' => 'EXISTING@example.com',
            'phone' => '081299990001',
            'password' => 'StrongPass1!',
        ])->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['email'], 'error_codes' => ['email']])
            ->assertJsonPath('error_codes.email', ['unique']);

        // No HP unik (termasuk setelah normalisasi +62)
        $this->postJson('/api/register', [
            'name' => 'Baru',
            'email' => 'baru1@example.com',
            'phone' => '+62 812-3456-7890',
            'password' => 'StrongPass1!',
        ])->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['phone'], 'error_codes' => ['phone']])
            ->assertJsonPath('error_codes.phone', ['unique']);

        // No HP tidak valid (termasuk 000000000000, 0123456789, 080..., atau terlalu pendek)
        foreach (['000000000000', '0123456789', '08012345678', '1234567890', '08123', '0812abc999'] as $badPhone) {
            $resp = $this->postJson('/api/register', [
                'name' => 'Baru',
                'email' => 'baru2@example.com',
                'phone' => $badPhone,
                'password' => 'StrongPass1!',
            ])->assertStatus(422)
                ->assertJsonStructure(['message', 'errors' => ['phone'], 'error_codes' => ['phone']])
                ->assertJsonPath('error_codes.phone', ['invalid_phone']);

            $this->assertStringNotContainsString($badPhone, json_encode($resp->json('error_codes')));
        }

        // Kata sandi lemah & HTML pada nama
        $this->postJson('/api/register', [
            'name' => '<b>Baru</b>',
            'email' => 'baru3@example.com',
            'phone' => '081299990002',
            'password' => 'lemah',
        ])->assertStatus(422)
            ->assertJsonPath('error_codes.name', ['no_html'])
            ->assertJsonPath('error_codes.password', ['strong_password']);
    }

    public function test_owner_create_admin_returns_error_codes_for_unique_and_invalid_fields(): void
    {
        $owner = $this->makeUser('Owner', 'owner@example.com', '081100000001', 'OwnerPass1!', 'owner');
        $token = $owner->createToken('android')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/owner/admins', [
                'name' => 'Admin Duplikat',
                'email' => 'owner@example.com',
                'phone' => 'invalid-hp',
                'password' => 'lemah',
            ])->assertStatus(422)
            ->assertJsonPath('error_codes.email', ['unique'])
            ->assertJsonPath('error_codes.phone', ['invalid_phone'])
            ->assertJsonPath('error_codes.password', ['strong_password']);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/owner/admins', [
                'name' => 'Admin Duplikat HP',
                'email' => 'adminbaru@example.com',
                'phone' => '+62 811-0000-0001',
                'password' => 'AdminPass1!',
            ])->assertStatus(422)
            ->assertJsonPath('error_codes.phone', ['unique']);
    }

    public function test_password_change_requires_authentication(): void
    {
        $this->postJson('/api/password/change', [
            'current_password' => 'OldPass1!',
            'password' => 'NewPass1!',
            'password_confirmation' => 'NewPass1!',
        ])->assertStatus(401);
    }

    public function test_password_change_succeeds_for_all_roles_revokes_other_tokens_keeps_current_and_sends_mail(): void
    {
        foreach (['customer', 'admin', 'owner'] as $index => $role) {
            $user = $this->makeUser(
                'User '.$role,
                $role.$index.'@example.com',
                '08120000100'.$index,
                'OldPass1!',
                $role
            );

            $currentToken = $user->createToken('current-device')->plainTextToken;
            $otherToken = $user->createToken('other-device')->plainTextToken;

            $this->app['auth']->forgetGuards();
            $resp = $this->withHeader('Authorization', 'Bearer '.$currentToken)
                ->postJson('/api/password/change', [
                    'current_password' => 'OldPass1!',
                    'password' => 'NewPass1!',
                    'password_confirmation' => 'NewPass1!',
                ]);

            $resp->assertStatus(200)
                ->assertJsonPath('success', true);

            $this->assertStringNotContainsString('OldPass1!', $resp->getContent());
            $this->assertStringNotContainsString('NewPass1!', $resp->getContent());

            $user->refresh();
            $this->assertTrue(Hash::check('NewPass1!', $user->password));

            // Token lain dicabut
            $this->app['auth']->forgetGuards();
            $this->withHeader('Authorization', 'Bearer '.$otherToken)
                ->getJson('/api/me')
                ->assertStatus(401);

            // Token yang sedang dipakai tetap berlaku
            $this->app['auth']->forgetGuards();
            $this->withHeader('Authorization', 'Bearer '.$currentToken)
                ->getJson('/api/me')
                ->assertStatus(200);

            Mail::assertSent(PasswordChangedMail::class, fn (PasswordChangedMail $mail) => $mail->hasTo($user->email));
        }
    }

    public function test_password_change_mail_failure_does_not_abort_change(): void
    {
        $user = $this->makeUser('Pelanggan', 'mailfail@example.com', '081200002001', 'OldPass1!', 'customer');
        $token = $user->createToken('android')->plainTextToken;

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/password/change', [
                'current_password' => 'OldPass1!',
                'password' => 'NewPass1!',
                'password_confirmation' => 'NewPass1!',
            ])->assertStatus(200)
            ->assertJsonPath('success', true);

        $user->refresh();
        $this->assertTrue(Hash::check('NewPass1!', $user->password));
    }

    public function test_password_change_validation_errors_and_error_codes(): void
    {
        app()->setLocale('id');

        $user = $this->makeUser('Pelanggan', 'val@example.com', '081200003001', 'OldPass1!', 'customer');
        $token = $user->createToken('android')->plainTextToken;

        // Sandi lama salah -> 422 (bukan 401), pesan Indonesia
        $wrongResp = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/password/change', [
                'current_password' => 'SalahPass1!',
                'password' => 'NewPass1!',
                'password_confirmation' => 'NewPass1!',
            ])->assertStatus(422)
            ->assertJsonPath('error_codes.current_password', ['current_password']);

        $this->assertSame('Kata sandi saat ini salah.', $wrongResp->json('errors.current_password.0'));

        // Sandi baru lemah
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/password/change', [
                'current_password' => 'OldPass1!',
                'password' => 'lemah',
                'password_confirmation' => 'lemah',
            ])->assertStatus(422)
            ->assertJsonPath('error_codes.password', ['strong_password']);

        // Sandi baru sama dengan email pengguna (diambil dari $request->user())
        $emailUser = $this->makeUser('EmailPass', 'Aa1!@example.com', '081200003002', 'OldPass1!', 'customer');
        $emailToken = $emailUser->createToken('android')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$emailToken)
            ->postJson('/api/password/change', [
                'current_password' => 'OldPass1!',
                'password' => 'Aa1!@example.com',
                'password_confirmation' => 'Aa1!@example.com',
            ])->assertStatus(422)
            ->assertJsonPath('error_codes.password', ['strong_password']);

        // Sandi baru sama dengan yang lama
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/password/change', [
                'current_password' => 'OldPass1!',
                'password' => 'OldPass1!',
                'password_confirmation' => 'OldPass1!',
            ])->assertStatus(422)
            ->assertJsonPath('error_codes.password', ['different']);

        // Konfirmasi berbeda
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/password/change', [
                'current_password' => 'OldPass1!',
                'password' => 'NewPass1!',
                'password_confirmation' => 'BedaPass1!',
            ])->assertStatus(422)
            ->assertJsonPath('error_codes.password', ['confirmed']);
    }

    public function test_me_returns_only_id_name_email_phone_role_and_avatar_path(): void
    {
        $user = $this->makeUser('Budi', 'budi.me@example.com', '081200004001', 'StrongPass1!', 'customer');
        $token = $user->createToken('android')->plainTextToken;

        $resp = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/me');

        $resp->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $user->id,
                    'name' => 'Budi',
                    'email' => 'budi.me@example.com',
                    'phone' => '081200004001',
                    'role' => 'customer',
                    'avatar_path' => null,
                ],
            ]);

        $keys = array_keys($resp->json('data'));
        sort($keys);
        $this->assertSame(['avatar_path', 'email', 'id', 'name', 'phone', 'role'], $keys);
    }
}
