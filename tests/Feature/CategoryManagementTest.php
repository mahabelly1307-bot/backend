<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Category;
use Database\Seeders\RoleSeeder;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            CategorySeeder::class,
        ]);
    }

    public function test_admin_can_list_categories(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonCount(7, 'data');
    }

    public function test_admin_can_create_category(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $this->postJson('/api/categories', [
            'name' => 'Téléphonie',
            'color' => '#2563EB',
            'icon' => 'phone',
        ])->assertCreated();

        $this->assertDatabaseHas('categories', [
            'name' => 'Téléphonie',
        ]);
    }

    public function test_manager_can_create_category(): void
    {
        Sanctum::actingAs(
            User::factory()->manager()->create()
        );

        $this->postJson('/api/categories', [
            'name' => 'Maintenance',
            'color' => '#16A34A',
        ])->assertCreated();
    }

    public function test_client_cannot_create_category(): void
    {
        Sanctum::actingAs(
            User::factory()->client()->create()
        );

        $this->postJson('/api/categories', [
            'name' => 'Test',
            'color' => '#2563EB',
        ])->assertForbidden();
    }

    public function test_admin_can_update_category(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $category = Category::firstOrFail();

        $this->putJson("/api/categories/{$category->id}", [
            'name' => 'Nouvelle catégorie',
        ])->assertOk();

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Nouvelle catégorie',
        ]);
    }

    public function test_admin_can_deactivate_category(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $category = Category::firstOrFail();

        $this->patchJson(
            "/api/categories/{$category->id}/status",
            ['is_active' => false]
        )->assertOk();

        $this->assertFalse(
            $category->fresh()->is_active
        );
    }

    public function test_client_cannot_see_inactive_categories(): void
    {
        $category = Category::firstOrFail();

        $category->update([
            'is_active' => false,
        ]);

        Sanctum::actingAs(
            User::factory()->client()->create()
        );

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonMissing([
                'id' => $category->id,
            ]);

        $this->getJson("/api/categories/{$category->id}")
            ->assertForbidden();
    }

    public function test_duplicate_category_is_rejected(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $category = Category::firstOrFail();

        $this->postJson('/api/categories', [
            'name' => $category->name,
            'color' => '#2563EB',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_invalid_color_is_rejected(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $this->postJson('/api/categories', [
            'name' => 'Test couleur',
            'color' => 'blue',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('color');
    }
}