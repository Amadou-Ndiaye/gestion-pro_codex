<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_list_and_view_users_without_password_fields(): void
    {
        $admin = $this->admin();
        $employee = User::factory()->create(['name' => 'Awa Diop', 'email' => 'awa@example.test']);

        $this->actingAs($admin)->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonFragment(['email' => $admin->email])
            ->assertJsonMissingPath('data.0.password');

        $this->actingAs($admin)->getJson('/api/v1/users/'.$employee->id)
            ->assertOk()
            ->assertJsonPath('data.email', $employee->email)
            ->assertJsonMissingPath('data.password');
    }

    public function test_guest_and_employee_are_denied(): void
    {
        $this->getJson('/api/v1/users')->assertUnauthorized();

        $employee = User::factory()->create(['role' => 'employee']);
        $this->actingAs($employee)->getJson('/api/v1/users')->assertForbidden();
        $this->actingAs($employee)->patchJson('/api/v1/users/'.$employee->id, ['role' => 'admin'])->assertForbidden();
    }

    public function test_admin_can_create_user_with_hashed_password(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/v1/users', [
            'name' => 'Fatou Sow',
            'email' => 'fatou@example.test',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
            'role' => 'employee',
            'status' => 'active',
        ])->assertCreated()
            ->assertJsonPath('data.role', 'employee')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonMissingPath('data.password');

        $created = User::query()->where('email', 'fatou@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('SecurePassword123!', $created->password));
    }

    public function test_creation_validates_required_fields_and_unique_email(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/v1/users', [
            'name' => '', 'email' => 'not-an-email', 'password' => 'short',
            'password_confirmation' => 'different', 'role' => 'owner', 'status' => 'unknown',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password', 'role', 'status']);

        $this->actingAs($admin)->postJson('/api/v1/users', [
            'name' => 'Duplicate', 'email' => $admin->email,
            'password' => 'SecurePassword123!', 'password_confirmation' => 'SecurePassword123!',
            'role' => 'employee', 'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_admin_can_update_and_delete_user(): void
    {
        $admin = $this->admin();
        $employee = User::factory()->create(['email' => 'before@example.test']);

        $this->actingAs($admin)->putJson('/api/v1/users/'.$employee->id, [
            'name' => 'Updated Employee', 'email' => 'after@example.test',
            'role' => 'employee', 'status' => 'inactive',
        ])->assertOk()->assertJsonPath('data.name', 'Updated Employee')
            ->assertJsonPath('data.email', 'after@example.test')
            ->assertJsonPath('data.status', 'inactive')->assertJsonMissingPath('data.password');

        $this->actingAs($admin)->deleteJson('/api/v1/users/'.$employee->id)->assertNoContent();
        $this->assertDatabaseMissing('users', ['id' => $employee->id]);
    }

    public function test_last_active_admin_cannot_be_deleted_deactivated_or_demoted(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->deleteJson('/api/v1/users/'.$admin->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['user']);
        $this->actingAs($admin)->patchJson('/api/v1/users/'.$admin->id, ['status' => 'inactive'])
            ->assertUnprocessable()->assertJsonValidationErrors(['user']);
        $this->actingAs($admin)->patchJson('/api/v1/users/'.$admin->id, ['role' => 'employee'])
            ->assertUnprocessable()->assertJsonValidationErrors(['user']);

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin', 'is_active' => true]);
    }

    public function test_admin_can_remove_one_when_another_active_admin_remains(): void
    {
        $admin = $this->admin();
        $other = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->deleteJson('/api/v1/users/'.$other->id)->assertNoContent();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }
}
