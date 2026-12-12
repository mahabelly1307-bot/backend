<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_can_list_users(): void
    {
        $admin = User::factory()->admin()->create();

        Sanctum::actingAs($admin);

        $this->getJson('/api/users')
            ->assertOk()
            ->assertJsonStructure([
                'data',
                'links',
                'meta',
            ]);
    }

    public function test_client_cannot_list_users(): void
    {
        $client = User::factory()->client()->create();

        Sanctum::actingAs($client);

        $this->getJson('/api/users')
            ->assertForbidden();
    }

    public function test_admin_can_create_technician(): void
    {
        $admin = User::factory()->admin()->create();

        Sanctum::actingAs($admin);

        $role = Role::where('slug', 'technician')
            ->firstOrFail();

        $this->postJson('/api/users', [
            'name' => 'Technicien Test',
            'email' => 'tech@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'role_id' => $role->id,
        ])
            ->assertCreated()
            ->assertJsonPath('user.role.slug', 'technician');

        $this->assertDatabaseHas('users', [
            'email' => 'tech@example.com',
            'role_id' => $role->id,
        ]);
    }

    public function test_admin_can_update_user(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();

        Sanctum::actingAs($admin);

        $this->putJson("/api/users/{$client->id}", [
            'name' => 'Nom modifié',
        ])->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $client->id,
            'name' => 'Nom modifié',
        ]);
    }

    public function test_admin_can_deactivate_user(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();

        $client->createToken('test');

        Sanctum::actingAs($admin);

        $this->patchJson("/api/users/{$client->id}/status", [
            'is_active' => false,
        ])->assertOk();

        $this->assertFalse($client->fresh()->is_active);

        $this->assertCount(0, $client->tokens()->get());
    }

    public function test_admin_cannot_deactivate_self(): void
    {
        $admin = User::factory()->admin()->create();

        Sanctum::actingAs($admin);

        $this->patchJson("/api/users/{$admin->id}/status", [
            'is_active' => false,
        ])->assertForbidden();
    }

    public function test_admin_can_change_user_role(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();

        Sanctum::actingAs($admin);

        $role = Role::where('slug', 'technician')
            ->firstOrFail();

        $this->patchJson("/api/users/{$client->id}/role", [
            'role_id' => $role->id,
        ])->assertOk();

        $this->assertTrue(
            $client->fresh()->isTechnician()
        );
    }

    public function test_admin_can_archive_user(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/users/{$client->id}")
            ->assertOk();

        $this->assertSoftDeleted('users', [
            'id' => $client->id,
        ]);
    }

    public function test_admin_can_restore_user(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();

        $client->delete();

        Sanctum::actingAs($admin);

        $this->patchJson("/api/users/{$client->id}/restore")
            ->assertOk();

        $this->assertNotSoftDeleted('users', [
            'id' => $client->id,
        ]);

        $this->assertFalse($client->fresh()->is_active);
    }

    public function test_admin_can_reset_password(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();

        Sanctum::actingAs($admin);

        $this->putJson(
            "/api/users/{$client->id}/reset-password",
            [
                'password' => 'NewPassword@123',
                'password_confirmation' => 'NewPassword@123',
            ]
        )->assertOk();

        $this->assertTrue(
            Hash::check(
                'NewPassword@123',
                $client->fresh()->password
            )
        );
    }

    public function test_manager_can_list_technicians(): void
    {
        $manager = User::factory()->manager()->create();

        User::factory()->technician()->create();

        Sanctum::actingAs($manager);

        $this->getJson('/api/technicians')
            ->assertOk();
    }

    public function test_client_cannot_list_technicians(): void
    {
        $client = User::factory()->client()->create();

        Sanctum::actingAs($client);

        $this->getJson('/api/technicians')
            ->assertForbidden();
    }
}