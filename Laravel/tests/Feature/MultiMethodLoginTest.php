<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserContact;
use Tests\TestCase;

class MultiMethodLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite extension is required for authentication tests.');
        }

        $this->artisan('migrate:fresh', ['--force' => true]);
    }

    public function test_user_can_login_with_a_verified_secondary_email(): void
    {
        $user = User::factory()->create(['password' => 'secret123', 'is_active' => true]);
        UserContact::create([
            'user_id' => $user->id,
            'type' => 'email',
            'value' => 'secondary@example.com',
            'verified_at' => now(),
        ]);

        $this->postJson('/api/login', [
            'username' => ' SECONDARY@example.com ',
            'password' => 'secret123',
        ])->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_phone_login_accepts_an_international_variant(): void
    {
        $user = User::factory()->create([
            'phone' => '0912345678',
            'phone_verified_at' => now(),
            'password' => 'secret123',
            'is_active' => true,
        ]);

        $this->postJson('/api/login', [
            'username' => '+84912345678',
            'password' => 'secret123',
        ])->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_disabled_user_cannot_login(): void
    {
        $user = User::factory()->create([
            'password' => 'secret123',
            'is_active' => false,
        ]);

        $this->postJson('/api/login', [
            'username' => $user->email,
            'password' => 'secret123',
        ])->assertForbidden();
    }
}
