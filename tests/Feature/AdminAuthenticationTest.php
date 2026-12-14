<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Testing-Only-Admin-Password-79!';

    public function test_admin_can_sign_in_and_read_their_session(): void
    {
        $admin = $this->createAdmin();

        $this->fromSpa()->postJson('/api/v1/login', [
            'email' => $admin->email,
            'password' => self::PASSWORD,
        ])->assertOk()->assertJsonPath('data.id', $admin->id);

        $this->fromSpa()->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.email', $admin->email)
            ->assertJsonMissingPath('data.password');
    }

    public function test_wrong_password_is_rejected_without_authenticating(): void
    {
        $admin = $this->createAdmin();

        $this->fromSpa()->postJson('/api/v1/login', [
            'email' => $admin->email,
            'password' => 'Wrong-Password-For-Test',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Adresse e-mail ou mot de passe incorrect.');
    }

    public function test_admin_can_sign_out_and_the_session_is_invalidated(): void
    {
        $admin = $this->createAdmin();
        $this->fromSpa()->postJson('/api/v1/login', [
            'email' => $admin->email,
            'password' => self::PASSWORD,
        ])->assertOk();

        $this->fromSpa()->postJson('/api/v1/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Déconnexion réussie.');
        $this->fromSpa()->getJson('/api/v1/user')->assertUnauthorized();
    }

    public function test_private_user_endpoint_rejects_guests(): void
    {
        $this->fromSpa()->getJson('/api/v1/user')->assertUnauthorized();
    }

    public function test_non_admin_user_cannot_sign_in(): void
    {
        $employee = User::factory()->create([
            'password' => Hash::make(self::PASSWORD),
            'role' => 'employee',
            'is_active' => true,
        ]);

        $this->fromSpa()->postJson('/api/v1/login', [
            'email' => $employee->email,
            'password' => self::PASSWORD,
        ])->assertUnprocessable();
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'email' => 'admin-auth-test@example.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    private function fromSpa(): static
    {
        return $this->withHeader('Origin', 'http://localhost:4200')
            ->withHeader('Referer', 'http://localhost:4200/');
    }
}
