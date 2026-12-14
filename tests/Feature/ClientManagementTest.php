<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_clients_and_active_employee_can(): void
    {
        $this->getJson('/api/v1/clients')->assertUnauthorized();

        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $this->actingAs($employee)->getJson('/api/v1/clients')->assertOk();
    }

    public function test_employee_can_create_read_update_search_and_delete_client(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $payload = [
            'name' => 'Aminata Diallo',
            'phone' => '+221 77 123 45 67',
            'email' => 'aminata@example.test',
            'address' => 'Dakar, Sénégal',
            'company' => 'AD Distribution',
            'notes' => 'Compte professionnel',
        ];

        $createdResponse = $this->actingAs($employee)->postJson('/api/v1/clients', $payload)
            ->assertCreated()
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.email', $payload['email'])
            ->assertJsonPath('data.company', $payload['company'])
            ->assertJsonPath('data.notes', $payload['notes']);

        $clientId = $createdResponse->json('data.id');
        $client = Client::query()->findOrFail($clientId);
        $this->assertNotEmpty($client->code);
        $this->assertDatabaseHas('clients', ['id' => $clientId, 'email' => $payload['email']]);

        $this->actingAs($employee)->getJson('/api/v1/clients/'.$clientId)
            ->assertOk()->assertJsonPath('data.code', $client->code);
        $this->actingAs($employee)->getJson('/api/v1/clients?search=aminata')
            ->assertOk()->assertJsonPath('meta.total', 1);

        $this->actingAs($employee)->putJson('/api/v1/clients/'.$clientId, [
            'name' => 'Aminata Diallo Entreprise',
            'phone' => '+221 77 555 44 33',
            'address' => 'Plateau, Dakar',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Aminata Diallo Entreprise')
            ->assertJsonPath('data.phone', '+221 77 555 44 33')
            ->assertJsonPath('data.email', $payload['email']);

        $this->actingAs($employee)->deleteJson('/api/v1/clients/'.$clientId)->assertNoContent();
        $this->assertDatabaseMissing('clients', ['id' => $clientId]);
    }

    public function test_client_creation_validates_fields_and_duplicate_email(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->postJson('/api/v1/clients', [
            'name' => '', 'phone' => '', 'email' => 'bad-email', 'address' => '',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'phone', 'email', 'address']);

        Client::query()->create([
            'code' => 'CLI-EXISTING',
            'name' => 'Existing',
            'phone' => '770000000',
            'email' => 'existing@example.test',
            'address' => 'Dakar',
        ]);

        $this->actingAs($admin)->postJson('/api/v1/clients', [
            'name' => 'Duplicate', 'phone' => '771111111',
            'email' => 'existing@example.test', 'address' => 'Dakar',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_duplicate_email_is_rejected_when_updating_another_client(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $first = Client::query()->create(['code' => 'CLI-FIRST', 'name' => 'First', 'phone' => '770000001', 'email' => 'first@example.test', 'address' => 'Dakar']);
        $second = Client::query()->create(['code' => 'CLI-SECOND', 'name' => 'Second', 'phone' => '770000002', 'address' => 'Thiès']);

        $this->actingAs($admin)->patchJson('/api/v1/clients/'.$second->id, ['email' => $first->email])
            ->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_inactive_employee_is_denied(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => false]);
        $this->actingAs($employee)->getJson('/api/v1/clients')->assertForbidden();
    }
}
