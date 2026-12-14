<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Department;
use App\Models\Company;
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

    public function test_admin_can_create_a_technician_with_multiple_active_specialties(): void
    {
        $network = Category::create(['name' => 'Réseau', 'is_active' => true]);
        $hardware = Category::create(['name' => 'Matériel', 'is_active' => true]);
        $inactive = Category::create(['name' => 'Ancienne spécialité', 'is_active' => false]);
        $payload = [
            'name' => 'Technicien polyvalent',
            'email' => 'polyvalent@example.test',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'role_id' => Role::where('slug', 'technician')->value('id'),
        ];

        Sanctum::actingAs(User::factory()->manager()->create());
        $this->postJson('/api/users', $payload + ['category_ids' => [$network->id, $hardware->id]])->assertForbidden();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->postJson('/api/users', $payload + ['category_ids' => [$network->id, $inactive->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('category_ids.1');
        $this->postJson('/api/users', array_replace($payload, ['role_id' => Role::where('slug', 'client')->value('id')])
            + ['category_ids' => [$network->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('category_ids');
        $this->assertDatabaseMissing('users', ['email' => $payload['email']]);

        $response = $this->postJson('/api/users', $payload + ['category_ids' => [$network->id, $hardware->id]])
            ->assertCreated()->assertJsonPath('user.role.slug', 'technician')->assertJsonCount(2, 'user.specialties');
        $id = $response->json('user.id');
        foreach ([$network, $hardware] as $category) {
            $this->getJson("/api/technicians?category_id={$category->id}")->assertOk()->assertJsonPath('data.0.id', $id);
        }
    }

    public function test_admin_can_edit_and_archive_a_technician_from_the_team_directory(): void
    {
        $network = Category::create(['name' => 'Réseau', 'is_active' => true]);
        $software = Category::create(['name' => 'Logiciel', 'is_active' => true]);
        $legacy = Category::create(['name' => 'Ancienne spécialité', 'is_active' => false]);
        $unassigned = Category::create(['name' => 'Inactif', 'is_active' => false]);
        $technician = User::factory()->technician()->inactive()->create(['name' => 'Ancien nom']);
        $technician->specialties()->attach([$network->id, $legacy->id]);
        $path = "/api/users/{$technician->id}";
        $changes = ['name' => 'Nouveau nom', 'phone' => '0600000000', 'category_ids' => [$software->id, $legacy->id]];

        Sanctum::actingAs(User::factory()->manager()->create());
        $this->patchJson($path, $changes)->assertForbidden();
        $this->deleteJson($path)->assertForbidden();
        $this->getJson('/api/technicians?include_inactive=1')->assertForbidden();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson('/api/technicians')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/technicians?include_inactive=1')->assertOk()->assertJsonPath('data.0.id', $technician->id);
        $this->patchJson($path, array_replace($changes, ['category_ids' => [$unassigned->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors('category_ids');
        $this->assertSame('Ancien nom', $technician->fresh()->name);

        $this->patchJson($path, $changes)->assertOk()->assertJsonPath('user.name', 'Nouveau nom')
            ->assertJsonCount(2, 'user.specialties')
            ->assertJsonFragment(['id' => $software->id, 'name' => $software->name])
            ->assertJsonFragment(['id' => $legacy->id, 'name' => $legacy->name]);
        $this->deleteJson($path)->assertOk();
        $this->assertSoftDeleted($technician);
        $this->assertSame(2, $technician->specialties()->count());
        $this->getJson('/api/technicians?include_inactive=1')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_only_admin_can_create_a_client_with_the_selected_department(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->manager()->create();
        $role = Role::where('slug', 'company_client')->firstOrFail();
        $company = Company::create(['name' => 'Entreprise Atlas']);
        $department = $company->departments()->create(['name' => 'Administration']);
        $inactive = Department::create(['name' => 'Service fermé', 'is_active' => false]);
        $data = [
            'name' => 'Client avec département',
            'email' => 'nouveau-client@example.test',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'role_id' => $role->id,
        ];

        Sanctum::actingAs($manager);
        $this->postJson('/api/users', $data + ['department_id' => $department->id])->assertForbidden();

        Sanctum::actingAs($admin);
        $other = Company::create(['name' => 'Autre entreprise']);
        $this->postJson('/api/users', $data + ['company_id' => $other->id, 'department_id' => $department->id])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        $this->postJson('/api/users', $data + ['department_id' => $inactive->id])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        $this->postJson('/api/users', $data + ['company_id' => $company->id, 'department_id' => $department->id])
            ->assertCreated()
            ->assertJsonPath('user.role.slug', 'company_client')
            ->assertJsonPath('user.department.id', $department->id)
            ->assertJsonPath('user.department.company.id', $company->id);
        $this->postJson('/api/users', array_replace($data, ['email' => 'second@example.test']) + ['company_id' => $company->id])
            ->assertUnprocessable()->assertJsonValidationErrors('company_id');
    }

    public function test_company_details_include_only_its_departments_and_require_an_administrator(): void
    {
        $company = Company::create(['name' => 'Atlas']);
        $other = Company::create(['name' => 'Noria']);
        $other->departments()->create(['name' => 'Logistique']);

        Sanctum::actingAs(User::factory()->manager()->create());
        $this->getJson("/api/companies/{$company->id}")->assertForbidden();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson("/api/companies/{$company->id}")->assertOk()
            ->assertJsonPath('data.name', 'Atlas')->assertJsonCount(0, 'data.departments');

        $department = $this->postJson('/api/departments', ['name' => 'Comptabilité', 'company_id' => $company->id])
            ->assertCreated()->json('department.id');
        $company->departments()->create(['name' => 'Archives', 'is_active' => false]);

        $this->getJson("/api/companies/{$company->id}")->assertOk()->assertJsonCount(2, 'data.departments')
            ->assertJsonPath('data.departments.0.is_active', false)
            ->assertJsonPath('data.departments.1.id', $department);
        $this->getJson('/api/companies/99999')->assertNotFound();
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

    public function test_an_individual_client_cannot_manage_or_be_assigned_to_departments(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();
        Sanctum::actingAs($client);
        $this->postJson('/api/departments', ['name' => 'Services'])->assertForbidden();
        $this->getJson('/api/departments')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($admin);
        $this->postJson('/api/departments', ['name' => 'Services'])->assertCreated();
        $department = Department::where('name', 'Services')->firstOrFail();
        $this->patchJson("/api/users/{$client->id}", ['department_id' => $department->id])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        $this->assertNull($client->fresh()->department_id);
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
        $this->assertDatabaseHas('users', ['id' => $client->id, 'etatSup' => 1]);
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
        $this->assertDatabaseHas('users', ['id' => $client->id, 'etatSup' => 0]);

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
