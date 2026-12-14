<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_denied_and_active_employee_can_use_products_api(): void
    {
        $this->getJson('/api/v1/products')->assertUnauthorized();
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $this->actingAs($employee)->getJson('/api/v1/products')->assertOk();
        $this->actingAs($employee)->getJson('/api/v1/products/options')->assertOk();
    }

    public function test_employee_can_create_read_update_filter_and_delete_product(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $payload = [
            'sku' => ' sku-100 ',
            'name' => 'Clavier professionnel',
            'description' => 'Clavier mécanique',
            'category' => 'Informatique',
            'purchase_price' => 25000,
            'sale_price' => 35000,
            'quantity' => 3,
            'alert_threshold' => 5,
            'is_active' => true,
        ];

        $response = $this->actingAs($employee)->postJson('/api/v1/products', $payload)
            ->assertCreated()
            ->assertJsonPath('data.sku', 'SKU-100')
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.quantity', 3)
            ->assertJsonPath('data.is_active', true);

        $id = $response->json('data.id');
        $this->assertDatabaseHas('products', ['id' => $id, 'sku' => 'SKU-100']);
        $this->actingAs($employee)->getJson('/api/v1/products/'.$id)
            ->assertOk()->assertJsonPath('data.category', 'Informatique');
        $this->actingAs($employee)->getJson('/api/v1/products?search=SKU-100&category=Informatique&status=active')
            ->assertOk()->assertJsonPath('meta.total', 1);
        $this->actingAs($employee)->getJson('/api/v1/products/options')
            ->assertOk()->assertJsonPath('data.low_stock_count', 1)
            ->assertJsonPath('data.categories.0', 'Informatique');

        $this->actingAs($employee)->putJson('/api/v1/products/'.$id, [
            'name' => 'Clavier pro v2',
            'purchase_price' => 26000,
            'sale_price' => 37000,
            'quantity' => 20,
            'alert_threshold' => 5,
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.name', 'Clavier pro v2')
            ->assertJsonPath('data.quantity', 20)->assertJsonPath('data.is_active', false);

        $this->actingAs($employee)->deleteJson('/api/v1/products/'.$id)->assertNoContent();
        $this->assertDatabaseMissing('products', ['id' => $id]);
    }

    public function test_product_validation_rejects_invalid_values_and_duplicate_sku(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->postJson('/api/v1/products', [
            'sku' => '', 'name' => '', 'purchase_price' => -1, 'sale_price' => -3,
            'quantity' => -1, 'alert_threshold' => -1, 'is_active' => 'maybe',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'sku', 'name', 'purchase_price', 'sale_price', 'quantity', 'alert_threshold', 'is_active',
        ]);

        $existing = Product::query()->create([
            'sku' => 'SKU-DUPLICATE', 'name' => 'Existing', 'purchase_price' => 0,
            'sale_price' => 0, 'quantity' => 0, 'alert_threshold' => 0, 'is_active' => true,
        ]);
        $this->actingAs($admin)->postJson('/api/v1/products', [
            'sku' => 'sku-duplicate', 'name' => 'Duplicate', 'purchase_price' => 0, 'sale_price' => 0,
            'quantity' => 0, 'alert_threshold' => 0, 'is_active' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['sku']);

        $another = Product::query()->create([
            'sku' => 'SKU-ANOTHER', 'name' => 'Another', 'purchase_price' => 0,
            'sale_price' => 0, 'quantity' => 0, 'alert_threshold' => 0, 'is_active' => true,
        ]);
        $this->actingAs($admin)->patchJson('/api/v1/products/'.$another->id, ['sku' => strtolower($existing->sku)])
            ->assertUnprocessable()->assertJsonValidationErrors(['sku']);
    }

    public function test_inactive_employee_is_forbidden(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => false]);
        $this->actingAs($employee)->getJson('/api/v1/products')->assertForbidden();
    }
}
