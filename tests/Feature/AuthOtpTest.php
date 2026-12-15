<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\EmailOtp;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthOtpTest extends TestCase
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

        // Simulasikan akun lama yang sudah ada sebelum migrasi Tahap 10.
        DB::table('users')->insert([
            'name' => 'Akun Lama',
            'email' => 'lama@example.com',
            'phone' => '081234567890',
            'password' => Hash::make('Password1'),
            'role' => 'customer',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Jalankan migrasi personal_access_tokens dan migrasi Tahap 10.
        $tokensMigration = require database_path('migrations/2026_11_18_063724_create_personal_access_tokens_table.php');
        $tokensMigration->up();

        $otpMigration = require database_path('migrations/2026_12_06_000001_add_email_verification_and_email_otps_table.php');
        $otpMigration->up();
    }

    public function test_existing_users_are_verified_by_migration_and_can_login(): void
    {
        $oldUser = User::where('email', 'lama@example.com')->firstOrFail();
        $this->assertNotNull($oldUser->email_verified_at);

        $response = $this->postJson('/api/login', [
            'login' => 'lama@example.com',
            'password' => 'Password1',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_register_creates_unverified_user_without_token_and_sends_otp(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Budi Santoso',
            'email' => '  Budi@Example.COM ',
            'phone' => '081111111111',
            'password' => 'Password1!',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email_masked', 'b***@example.com')
            ->assertJsonPath('data.resend_after', 60)
            ->assertJsonMissingPath('data.token');

        $user = User::where('email', 'budi@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertSame('customer', $user->role);

        $otp = EmailOtp::where('user_id', $user->id)
            ->where('purpose', EmailOtp::PURPOSE_EMAIL_VERIFICATION)
            ->first();
        $this->assertNotNull($otp);

        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use ($otp) {
            return $mail->hasTo('budi@example.com')
                && preg_match('/^\d{6}$/', $mail->code) === 1
                && Hash::check($mail->code, $otp->code_hash);
        });
    }

    public function test_login_with_unverified_email_returns_403_and_does_not_accept_phone(): void
    {
        $user = User::create([
            'name' => 'Ani',
            'email' => 'ani@example.com',
            'phone' => '082222222222',
            'password' => 'Password1',
            'role' => 'customer',
            'is_active' => true,
        ]);

        // Login memakai no HP harus ditolak validasi 422.
        $this->postJson('/api/login', [
            'login' => '082222222222',
            'password' => 'Password1',
        ])->assertStatus(422);

        // Login memakai email yang belum diverifikasi -> 403 EMAIL_NOT_VERIFIED + kirim OTP.
        $response = $this->postJson('/api/login', [
            'login' => 'ani@example.com',
            'password' => 'Password1',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED')
            ->assertJsonPath('data.email_masked', 'a***@example.com')
            ->assertJsonPath('data.resend_after', 60)
            ->assertJsonMissingPath('data.token');

        Mail::assertSent(OtpMail::class, 1);

        // Pesan kredensial salah identik untuk email tidak terdaftar dan kata sandi salah.
        $r1 = $this->postJson('/api/login', [
            'login' => 'tidakada@example.com',
            'password' => 'Password1',
        ]);
        $r2 = $this->postJson('/api/login', [
            'login' => 'ani@example.com',
            'password' => 'Salah123',
        ]);

        $r1->assertStatus(401)->assertJsonPath('message', 'Email atau kata sandi salah.');
        $r2->assertStatus(401)->assertJsonPath('message', 'Email atau kata sandi salah.');
    }

    public function test_verify_email_succeeds_is_single_use_and_allows_login(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Citra',
            'email' => 'citra@example.com',
            'phone' => '083333333333',
            'password' => 'Password1!',
        ])->assertStatus(201);

        $sentCode = null;
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$sentCode) {
            $sentCode = $mail->code;
            return true;
        });

        $verify = $this->postJson('/api/email/verify', [
            'email' => 'citra@example.com',
            'code' => $sentCode,
        ]);

        $verify->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonMissingPath('data.token');

        $user = User::where('email', 'citra@example.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseCount('email_otps', 0);

        // Sekali pakai: kode yang sama tidak bisa dipakai lagi.
        $this->postJson('/api/email/verify', [
            'email' => 'citra@example.com',
            'code' => $sentCode,
        ])->assertStatus(422)->assertJsonPath('code', 'OTP_EXPIRED');

        // Login sekarang berhasil.
        $this->postJson('/api/login', [
            'login' => 'citra@example.com',
            'password' => 'Password1!',
        ])->assertStatus(200)->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_verify_handles_wrong_expired_and_five_wrong_attempts(): void
    {
        $user = User::create([
            'name' => 'Dedi',
            'email' => 'dedi@example.com',
            'phone' => '084444444444',
            'password' => 'Password1',
            'role' => 'customer',
            'is_active' => true,
        ]);

        EmailOtp::create([
            'user_id' => $user->id,
            'purpose' => EmailOtp::PURPOSE_EMAIL_VERIFICATION,
            'code_hash' => Hash::make('654321'),
            'attempts' => 0,
            'expires_at' => now()->subMinute(),
            'last_sent_at' => now()->subMinutes(11),
            'created_at' => now()->subMinutes(11),
        ]);

        // Kedaluwarsa
        $this->postJson('/api/email/verify', [
            'email' => 'dedi@example.com',
            'code' => '654321',
        ])->assertStatus(422)->assertJsonPath('code', 'OTP_EXPIRED');

        // Buat kode aktif baru
        EmailOtp::create([
            'user_id' => $user->id,
            'purpose' => EmailOtp::PURPOSE_EMAIL_VERIFICATION,
            'code_hash' => Hash::make('654321'),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'last_sent_at' => now(),
            'created_at' => now(),
        ]);

        // 4 kali salah -> OTP_INVALID
        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/email/verify', [
                'email' => 'dedi@example.com',
                'code' => '000000',
            ])->assertStatus(422)->assertJsonPath('code', 'OTP_INVALID');
        }

        // Bersihkan cache rate limiter agar percobaan ke-5 menguji batas attempts OTP, bukan IP throttle.
        Cache::flush();

        // Percobaan salah ke-5 -> 429 OTP_TOO_MANY_ATTEMPTS dan OTP dibatalkan
        $this->postJson('/api/email/verify', [
            'email' => 'dedi@example.com',
            'code' => '000000',
        ])->assertStatus(429)->assertJsonPath('code', 'OTP_TOO_MANY_ATTEMPTS');

        $this->assertDatabaseCount('email_otps', 0);
    }

    public function test_resend_enforces_cooldown_and_masks_unregistered_email_uniformly(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Eka',
            'email' => 'eka@example.com',
            'phone' => '085555555555',
            'password' => 'Password1!',
        ])->assertStatus(201);

        // Kirim ulang terlalu cepat -> 429 OTP_RESEND_TOO_SOON dengan retry_after
        $tooSoon = $this->postJson('/api/email/resend', [
            'email' => 'eka@example.com',
        ]);
        $tooSoon->assertStatus(429)
            ->assertJsonPath('code', 'OTP_RESEND_TOO_SOON');
        $this->assertIsInt($tooSoon->json('retry_after'));

        // Email tidak terdaftar -> 200 dengan bentuk respons sama dan tanpa mengirim email
        $unregistered = $this->postJson('/api/email/resend', [
            'email' => 'hantu@example.com',
        ]);
        $unregistered->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email_masked', 'h***@example.com')
            ->assertJsonPath('data.resend_after', 60);

        Mail::assertSent(OtpMail::class, 1); // hanya dari register
    }

    public function test_forgot_is_generic_and_reset_revokes_all_tokens_and_verifies_email(): void
    {
        $user = new User([
            'name' => 'Fajar',
            'email' => 'fajar@example.com',
            'phone' => '086666666666',
            'password' => 'Password1!',
        ]);
        $user->role = 'customer';
        $user->is_active = true;
        $user->save();

        // Buat token aktif untuk memastikan reset mencabut semua token.
        $token = $user->createToken('android')->plainTextToken;
        $this->assertDatabaseCount('personal_access_tokens', 1);

        // Email tidak terdaftar -> 200 generik
        $this->postJson('/api/password/forgot', ['email' => 'tidakada@example.com'])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.resend_after', 60);

        // Email terdaftar (belum terverifikasi juga boleh menerima kode reset) -> 200 generik
        $this->postJson('/api/password/forgot', ['email' => 'fajar@example.com'])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.resend_after', 60);

        $resetCode = null;
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$resetCode) {
            if ($mail->purpose === EmailOtp::PURPOSE_PASSWORD_RESET) {
                $resetCode = $mail->code;
                return true;
            }
            return false;
        });
        $this->assertNotNull($resetCode);

        // Password sama dengan yang lama -> 422
        $this->postJson('/api/password/reset', [
            'email' => 'fajar@example.com',
            'code' => $resetCode,
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
        ])->assertStatus(422);

        // Password baru valid -> 200, semua token dicabut, email ditandai terverifikasi
        $this->postJson('/api/password/reset', [
            'email' => 'fajar@example.com',
            'code' => $resetCode,
            'password' => 'PasswordBaru2!',
            'password_confirmation' => 'PasswordBaru2!',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('PasswordBaru2!', $user->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('email_otps', 0);

        // Token lama tidak bisa dipakai lagi
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/me')
            ->assertStatus(401);
    }

    public function test_admin_created_by_owner_is_unverified_and_receives_otp_on_first_login(): void
    {
        $owner = User::where('email', 'lama@example.com')->firstOrFail();
        $owner->role = 'owner';
        $owner->save();
        $ownerToken = $owner->createToken('android')->plainTextToken;

        $create = $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->postJson('/api/owner/admins', [
                'name' => 'Admin Baru',
                'email' => 'adminbaru@example.com',
                'phone' => '087777777777',
                'password' => 'AdminPass1!',
            ]);

        $create->assertStatus(201);
        $admin = User::where('email', 'adminbaru@example.com')->firstOrFail();
        $this->assertNull($admin->email_verified_at);
        Mail::assertNothingSent();

        // Login pertama admin -> 403 EMAIL_NOT_VERIFIED + kirim OTP
        $this->postJson('/api/login', [
            'login' => 'adminbaru@example.com',
            'password' => 'AdminPass1!',
        ])->assertStatus(403)->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');

        Mail::assertSent(OtpMail::class, 1);
    }

    public function test_rate_limiters_return_429_with_retry_after(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'login' => 'ratelimit@example.com',
                'password' => 'Salah123',
            ])->assertStatus(401);
        }

        $throttled = $this->postJson('/api/login', [
            'login' => 'ratelimit@example.com',
            'password' => 'Salah123',
        ]);
        $throttled->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'RATE_LIMITED');
        $this->assertIsInt($throttled->json('retry_after'));

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/email/verify', [
                'email' => 'ratelimit-verify@example.com',
                'code' => '000000',
            ])->assertStatus(422);
        }

        $verifyThrottled = $this->postJson('/api/email/verify', [
            'email' => 'ratelimit-verify@example.com',
            'code' => '000000',
        ]);
        $verifyThrottled->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'RATE_LIMITED');
        $this->assertIsInt($verifyThrottled->json('retry_after'));

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/password/forgot', [
                'email' => 'ratelimit-forgot@example.com',
            ])->assertStatus(200);
        }

        $forgotThrottled = $this->postJson('/api/password/forgot', [
            'email' => 'ratelimit-forgot@example.com',
        ]);
        $forgotThrottled->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'RATE_LIMITED');
        $this->assertIsInt($forgotThrottled->json('retry_after'));
    }

    public function test_login_rate_limiter_returns_429_with_file_cache_and_debug_false(): void
    {
        config([
            'cache.default' => 'file',
            'app.debug' => false,
        ]);
        Cache::store('file')->flush();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'login' => 'ratelimit-file@example.com',
                'password' => 'Salah123',
            ])->assertStatus(401);
        }

        $throttled = $this->postJson('/api/login', [
            'login' => 'ratelimit-file@example.com',
            'password' => 'Salah123',
        ]);

        $throttled->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'RATE_LIMITED');
        $this->assertIsString($throttled->json('message'));
        $this->assertIsInt($throttled->json('retry_after'));
        $this->assertGreaterThanOrEqual(1, $throttled->json('retry_after'));
    }

    public function test_mail_failure_rolls_back_otp_and_returns_503(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $response = $this->postJson('/api/register', [
            'name' => 'Gagal Mail',
            'email' => 'gagal@example.com',
            'phone' => '088888888888',
            'password' => 'Password1!',
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'EMAIL_SEND_FAILED');

        $this->assertDatabaseMissing('users', ['email' => 'gagal@example.com']);
        $this->assertDatabaseCount('email_otps', 0);
    }
}
