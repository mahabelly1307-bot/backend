<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Priority;
use App\Models\Status;
use Database\Seeders\RoleSeeder;
use Database\Seeders\PrioritySeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PriorityManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            PrioritySeeder::class,
            StatusSeeder::class,
        ]);
    }

    public function test_client_can_list_priorities(): void
    {
        Sanctum::actingAs(
            User::factory()->client()->create()
        );

        $this->getJson('/api/priorities')
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }

    public function test_admin_can_update_priority(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $priority = Priority::firstOrFail();

        $this->putJson("/api/priorities/{$priority->id}", [
            'color' => '#123456',
        ])->assertOk();

        $this->assertDatabaseHas('priorities', [
            'id' => $priority->id,
            'color' => '#123456',
        ]);
    }

    public function test_manager_cannot_update_priority(): void
    {
        Sanctum::actingAs(
            User::factory()->manager()->create()
        );

        $priority = Priority::firstOrFail();

        $this->putJson("/api/priorities/{$priority->id}", [
            'name' => 'Test',
        ])->assertForbidden();
    }

    public function test_priority_slug_cannot_be_changed(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $priority = Priority::firstOrFail();

        $this->putJson("/api/priorities/{$priority->id}", [
            'slug' => 'other',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
    }

    public function test_client_can_list_statuses(): void
    {
        Sanctum::actingAs(
            User::factory()->client()->create()
        );

        $this->getJson('/api/statuses')
            ->assertOk()
            ->assertJsonCount(8, 'data');
    }

    public function test_admin_can_update_status(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $status = Status::firstOrFail();

        $this->putJson("/api/statuses/{$status->id}", [
            'name' => 'Statut modifié',
        ])->assertOk();

        $this->assertDatabaseHas('statuses', [
            'id' => $status->id,
            'name' => 'Statut modifié',
        ]);
    }

    public function test_status_final_flag_cannot_be_changed(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $status = Status::where('slug', 'closed')
            ->firstOrFail();

        $this->putJson("/api/statuses/{$status->id}", [
            'is_final' => false,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_final');
    }
}