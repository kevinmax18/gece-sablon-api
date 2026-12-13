<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileTest extends TestCase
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

        Schema::dropIfExists('users');
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 20)->unique();
            $table->string('avatar_path')->nullable();
            $table->string('role')->default('customer');
            $table->boolean('is_active')->default(true);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->timestamps();
        });
    }

    private function createUser(string $role = 'customer', string $phone = '081234567890', string $email = 'user@example.com'): User
    {
        $user = User::create([
            'name'     => 'User Awal',
            'email'    => $email,
            'phone'    => $phone,
            'password' => Hash::make('Password123!'),
        ]);
        $user->role = $role;
        $user->is_active = true;
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    public function test_unauthenticated_requests_return_401(): void
    {
        $this->putJson('/api/profile', ['name' => 'Baru', 'phone' => '081234567890'])
            ->assertStatus(401);

        $this->postJson('/api/profile/avatar', [])
            ->assertStatus(401);

        $this->deleteJson('/api/profile/avatar')
            ->assertStatus(401);
    }

    public function test_all_roles_can_view_and_update_profile_and_avatar(): void
    {
        Storage::fake('public');

        foreach (['customer', 'admin', 'owner'] as $index => $role) {
            $user = $this->createUser(
                $role,
                '08123456789' . $index,
                $role . '@example.com'
            );
            Sanctum::actingAs($user);

            $this->getJson('/api/me')
                ->assertStatus(200)
                ->assertJsonPath('data.avatar_path', null);

            $this->putJson('/api/profile', [
                'name'  => 'Nama ' . ucfirst($role),
                'phone' => '+628123456789' . $index,
            ])
                ->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.name', 'Nama ' . ucfirst($role))
                ->assertJsonPath('data.phone', '08123456789' . $index)
                ->assertJsonPath('data.avatar_path', null);

            $file = UploadedFile::fake()->createWithContent(
                'avatar.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
            );
            $uploadResponse = $this->post('/api/profile/avatar', ['image' => $file], ['Accept' => 'application/json'])
                ->assertStatus(200)
                ->assertJsonPath('success', true);

            $avatarPath = $uploadResponse->json('data.avatar_path');
            $this->assertNotNull($avatarPath);
            $this->assertStringStartsWith('avatars/', $avatarPath);
            Storage::disk('public')->assertExists($avatarPath);

            $this->deleteJson('/api/profile/avatar')
                ->assertStatus(200)
                ->assertJsonPath('success', true);

            Storage::disk('public')->assertMissing($avatarPath);
            $this->assertNull($user->fresh()->avatar_path);
        }
    }

    public function test_update_profile_rejects_other_users_phone(): void
    {
        $this->createUser('customer', '081111111111', 'other@example.com');
        $user = $this->createUser('customer', '082222222222', 'me@example.com');
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'name'  => 'Nama Baru',
            'phone' => '081111111111',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone']);
    }

    public function test_update_profile_rejects_html_in_name(): void
    {
        $user = $this->createUser();
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'name'  => '<script>alert(1)</script>',
            'phone' => '081234567890',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_update_profile_ignores_forbidden_fields(): void
    {
        $user = $this->createUser('customer', '081234567890', 'asli@example.com');
        $originalPassword = $user->password;
        $originalVerifiedAt = $user->email_verified_at?->toISOString();
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'name'              => 'Nama Valid',
            'phone'             => '081234567890',
            'email'             => 'hacker@example.com',
            'role'              => 'owner',
            'is_active'         => false,
            'password'          => 'hacked123',
            'email_verified_at' => null,
        ])->assertStatus(200);

        $fresh = $user->fresh();
        $this->assertSame('Nama Valid', $fresh->name);
        $this->assertSame('asli@example.com', $fresh->email);
        $this->assertSame('customer', $fresh->role);
        $this->assertTrue($fresh->is_active);
        $this->assertSame($originalPassword, $fresh->password);
        $this->assertSame($originalVerifiedAt, $fresh->email_verified_at?->toISOString());
    }

    public function test_upload_avatar_rejects_non_image_and_oversized_file(): void
    {
        Storage::fake('public');
        $user = $this->createUser();
        Sanctum::actingAs($user);

        $nonImage = UploadedFile::fake()->create('doc.txt', 10, 'text/plain');
        $this->post('/api/profile/avatar', ['image' => $nonImage], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image']);

        $tooLarge = UploadedFile::fake()->create('big.png', 5121, 'image/png');
        $this->post('/api/profile/avatar', ['image' => $tooLarge], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image']);
    }

    public function test_uploading_new_avatar_deletes_old_avatar(): void
    {
        Storage::fake('public');
        $user = $this->createUser();
        Sanctum::actingAs($user);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $first = UploadedFile::fake()->createWithContent('first.png', $pngBytes);
        $firstRes = $this->post('/api/profile/avatar', ['image' => $first], ['Accept' => 'application/json'])
            ->assertStatus(200);
        $firstPath = $firstRes->json('data.avatar_path');
        Storage::disk('public')->assertExists($firstPath);

        $second = UploadedFile::fake()->createWithContent('second.png', $pngBytes);
        $secondRes = $this->post('/api/profile/avatar', ['image' => $second], ['Accept' => 'application/json'])
            ->assertStatus(200);
        $secondPath = $secondRes->json('data.avatar_path');

        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);
    }
}
