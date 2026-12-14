<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Category;
use App\Models\Ticket;
use Database\Seeders\RoleSeeder;
use Database\Seeders\CategorySeeder;
use Database\Seeders\PrioritySeeder;
use Database\Seeders\StatusSeeder;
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

    public function test_manager_can_view_categories_without_managing_them(): void
    {
        Sanctum::actingAs(
            User::factory()->manager()->create()
        );

        $category = Category::firstOrFail();
        $this->getJson('/api/categories')->assertOk();
        $this->postJson('/api/categories', [
            'name' => 'Maintenance',
            'color' => '#16A34A',
        ])->assertForbidden();
        $this->putJson("/api/categories/{$category->id}", ['name' => 'Autre nom'])->assertForbidden();
        $this->deleteJson("/api/categories/{$category->id}")->assertForbidden();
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

    public function test_deleting_a_category_hides_it_and_keeps_existing_tickets(): void
    {
        $this->seed([PrioritySeeder::class, StatusSeeder::class]);
        $owner = User::factory()->client()->create();
        $category = Category::firstOrFail();
        $ticket = Ticket::factory()->create(['user_id' => $owner->id, 'category_id' => $category->id]);

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->deleteJson("/api/categories/{$category->id}")->assertNoContent();
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'etatSup' => 1]);
        $this->getJson("/api/categories/{$category->id}")->assertNotFound();
        $this->getJson('/api/categories')->assertOk()->assertJsonCount(6, 'data');

        Sanctum::actingAs($owner);
        $this->getJson("/api/tickets/{$ticket->id}")->assertOk()->assertJsonPath('data.category.name', $category->name);
        $this->postJson('/api/tickets', [
            'title' => 'Nouvelle réclamation',
            'description' => 'Le poste est indisponible.',
            'contact_phone' => '+212 6 12 34 56 78',
            'category_id' => $category->id,
            'priority_id' => $ticket->priority_id,
        ])->assertUnprocessable()->assertJsonValidationErrors('category_id');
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
