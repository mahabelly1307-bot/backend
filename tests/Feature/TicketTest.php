<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\Department;
use App\Models\Priority;
use App\Models\SlaPolicy;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\PrioritySeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SlaPolicySeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private Priority $priority;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PrioritySeeder::class, StatusSeeder::class, SlaPolicySeeder::class]);
        $this->category = Category::create(['name' => 'Équipement', 'is_active' => true]);
        $this->priority = Priority::where('slug', 'high')->firstOrFail();
    }

    public function test_ticket_routes_require_authentication(): void
    {
        $this->getJson('/api/tickets')->assertUnauthorized();
        $this->getJson('/api/tickets/1')->assertUnauthorized();
        $this->postJson('/api/tickets', [])->assertUnauthorized();
    }

    public function test_client_creates_ticket_with_server_owned_fields_and_sla(): void
    {
        $this->freezeSecond();
        $client = User::factory()->client()->create();
        $other = User::factory()->client()->create();
        $closed = Status::where('slug', 'closed')->firstOrFail();
        $policy = SlaPolicy::where('priority_id', $this->priority->id)->firstOrFail();
        $department = Department::create(['name' => 'Assistance', 'is_active' => true]);
        Sanctum::actingAs($client);
        $this->postJson('/api/tickets', array_diff_key($this->payload(), ['contact_phone' => true]))
            ->assertUnprocessable()->assertJsonValidationErrors('contact_phone');
        $this->postJson('/api/tickets', array_replace($this->payload(), ['contact_phone' => 'ABC123']))
            ->assertUnprocessable()->assertJsonValidationErrors('contact_phone');
        $this->postJson('/api/tickets', $this->payload() + ['department_id' => $department->id])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');

        $response = $this->postJson('/api/tickets', $this->payload() + [
            'user_id' => $other->id,
            'status_id' => $closed->id,
            'reference' => 'custom-reference',
            'due_at' => '2000-01-01',
        ])->assertCreated()
            ->assertJsonPath('data.status.slug', 'new')
            ->assertJsonPath('data.requester.name', $client->name)
            ->assertJsonPath('data.company', null)
            ->assertJsonPath('data.technician', null)
            ->assertJsonPath('data.resolver', null)
            ->assertJsonPath('data.department', null)
            ->assertJsonPath('data.contact_phone', $this->payload()['contact_phone'])
            ->assertJsonPath('data.first_response_due_at', now()->addMinutes($policy->response_minutes)->toISOString())
            ->assertJsonPath('data.due_at', now()->addMinutes($policy->resolution_minutes)->toISOString());

        $ticket = Ticket::findOrFail($response->json('data.id'));
        $this->assertSame($client->id, $ticket->user_id);
        $this->assertSame($this->payload()['contact_phone'], $ticket->contact_phone);
        $this->assertMatchesRegularExpression('/^SD-\d{4}-[0-9A-Z]{26}$/', $ticket->reference);
        $this->assertDatabaseHas('ticket_histories', ['ticket_id' => $ticket->id, 'action' => 'ticket.created']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $ticket->id, 'entity_type' => Ticket::class, 'action' => 'ticket.created']);

        $second = $this->postJson('/api/tickets', $this->payload())->assertCreated();
        $this->assertNotSame($ticket->reference, $second->json('data.reference'));
        $this->getJson("/api/tickets/{$ticket->id}")->assertOk()->assertJsonPath('data.description', $this->payload()['description']);
    }

    public function test_inactive_choices_are_rejected_and_technicians_cannot_create(): void
    {
        $client = User::factory()->client()->create();
        $inactiveCategory = Category::create(['name' => 'Fermée', 'is_active' => false]);
        $inactiveDepartment = Department::create(['name' => 'Fermé', 'is_active' => false]);
        Sanctum::actingAs($client);

        $this->postJson('/api/tickets', array_merge($this->payload(), [
            'category_id' => $inactiveCategory->id,
            'department_id' => $inactiveDepartment->id,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['category_id', 'department_id']);
        $this->assertDatabaseCount('tickets', 0);

        Sanctum::actingAs(User::factory()->technician()->create());
        $this->postJson('/api/tickets', $this->payload())->assertForbidden();
    }

    public function test_company_services_are_scoped_in_the_directory_and_ticket_writes(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $atlasId = $this->postJson('/api/companies', ['name' => 'Atlas'])->assertCreated()->json('company.id');
        $noriaId = $this->postJson('/api/companies', ['name' => 'Noria'])->assertCreated()->json('company.id');
        $atlasService = $this->postJson('/api/departments', ['name' => 'Comptabilité', 'company_id' => $atlasId])
            ->assertCreated()->json('department.id');
        $noriaService = $this->postJson('/api/departments', ['name' => 'Comptabilité', 'company_id' => $noriaId])
            ->assertCreated()->json('department.id');
        $this->postJson('/api/departments', ['name' => 'Comptabilité', 'company_id' => $atlasId])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        Company::findOrFail($atlasId)->departments()->create(['name' => 'Service fermé', 'is_active' => false]);
        $otherClient = User::factory()->withRole('company_client')->create(['company_id' => $noriaId]);
        Sanctum::actingAs($otherClient);
        $otherTicket = $this->postJson('/api/tickets', $this->payload() + ['department_id' => $noriaService])
            ->assertCreated()->json('data.id');

        $client = User::factory()->withRole('company_client')->create(['company_id' => $atlasId, 'department_id' => $atlasService]);
        Sanctum::actingAs($client);
        $this->getJson('/api/companies')->assertForbidden();
        $this->getJson('/api/departments')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $atlasService);
        $this->postJson('/api/tickets', $this->payload() + ['department_id' => $noriaService])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        $companyTicket = array_replace($this->payload(), ['contact_phone' => '05 28 12 34 56', 'department_id' => $atlasService]);
        $ticketId = $this->postJson('/api/tickets', $companyTicket)->assertCreated()
            ->assertJsonPath('data.contact_phone', $companyTicket['contact_phone'])->json('data.id');
        $this->getJson('/api/tickets')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.requester.name', $client->name)
            ->assertJsonPath('data.0.company.name', 'Atlas');
        $this->getJson("/api/tickets/{$otherTicket}")->assertNotFound();
        $this->getJson('/api/dashboard/statistics')->assertOk()->assertJsonPath('data.total', 1);
        $this->patchJson("/api/tickets/{$ticketId}", ['department_id' => $noriaService])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        $this->getJson("/api/companies/{$noriaId}")->assertNotFound();
        $this->postJson('/api/departments', ['name' => 'Réseau', 'company_id' => $noriaId])->assertForbidden();
        $network = $this->postJson('/api/departments', ['name' => 'Réseau'])
            ->assertCreated()->assertJsonPath('department.company_id', $atlasId)->json('department.id');
        $this->putJson("/api/departments/{$network}", ['name' => 'Infrastructure'])->assertOk();
        $this->putJson("/api/departments/{$noriaService}", ['name' => 'Autre'])->assertNotFound();
        $this->deleteJson("/api/departments/{$noriaService}")->assertNotFound();
        $this->deleteJson("/api/departments/{$atlasService}")->assertNoContent();
        $this->assertDatabaseHas('departments', ['id' => $atlasService, 'etatSup' => 1]);
        $this->getJson("/api/tickets/{$ticketId}")->assertOk()->assertJsonPath('data.department.id', $atlasService);
        $this->getJson("/api/companies/{$atlasId}")->assertOk()
            ->assertJsonPath('data.departments.0.name', 'Infrastructure')->assertJsonCount(2, 'data.departments');
        $this->postJson('/api/tickets', $this->payload() + ['department_id' => $atlasService])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
    }

    public function test_admin_can_open_a_ticket_for_an_active_client_in_their_company(): void
    {
        $company = Company::create(['name' => 'Atlas']);
        $department = $company->departments()->create(['name' => 'Comptabilité']);
        $otherCompany = Company::create(['name' => 'Noria']);
        $otherDepartment = $otherCompany->departments()->create(['name' => 'Comptabilité']);
        $client = User::factory()->withRole('company_client')->create(['company_id' => $company->id, 'department_id' => $department->id]);
        $inactive = User::factory()->client()->create(['is_active' => false]);

        Sanctum::actingAs(User::factory()->manager()->create());
        $this->postJson('/api/tickets', $this->payload() + ['client_id' => $client->id])->assertForbidden();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->postJson('/api/tickets', $this->payload() + ['client_id' => $inactive->id])
            ->assertUnprocessable()->assertJsonValidationErrors('client_id');
        $this->postJson('/api/tickets', $this->payload() + ['client_id' => $client->id, 'department_id' => $otherDepartment->id])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        $ticketId = $this->postJson('/api/tickets', $this->payload() + ['client_id' => $client->id, 'department_id' => $department->id])
            ->assertCreated()->json('data.id');
        $this->assertDatabaseHas('tickets', ['id' => $ticketId, 'user_id' => $client->id]);

        Sanctum::actingAs($client);
        $this->getJson("/api/tickets/{$ticketId}")->assertOk()->assertJsonPath('data.department.id', $department->id);
    }

    public function test_list_and_details_are_scoped_before_filters_and_pagination(): void
    {
        $client = User::factory()->client()->create();
        $other = User::factory()->client()->create();
        $technician = User::factory()->technician()->create();
        $manager = User::factory()->manager()->create();

        Sanctum::actingAs($client);
        $mine = $this->postJson('/api/tickets', $this->payload())->assertCreated()->json('data.id');

        Sanctum::actingAs($other);
        $theirs = $this->postJson('/api/tickets', $this->payload())->assertCreated()->json('data.id');

        $this->getJson("/api/tickets/{$mine}")->assertNotFound();
        $this->getJson('/api/tickets?search=imprimante&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $theirs);
        $this->getJson('/api/tickets?status_id=999&priority_id='.$this->priority->id)
            ->assertOk()->assertJsonPath('meta.total', 0);

        Ticket::findOrFail($mine)->assignments()->create([
            'technician_id' => $technician->id,
            'assigned_by' => $manager->id,
            'assigned_at' => now(),
        ]);

        Sanctum::actingAs($technician);
        $this->getJson('/api/tickets')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $mine)
            ->assertJsonPath('data.0.requester', $client->only(['id', 'name']))
            ->assertJsonPath('data.0.technician.name', $technician->name)
            ->assertJsonMissingPath('data.0.contact_phone');
        $this->getJson("/api/tickets/{$mine}")->assertOk()->assertJsonPath('data.contact_phone', $this->payload()['contact_phone']);
        $this->getJson("/api/tickets/{$theirs}")->assertNotFound();

        Sanctum::actingAs($manager);
        $this->getJson('/api/tickets')->assertOk()->assertJsonPath('meta.total', 2);

        Ticket::findOrFail($mine)->delete();
        $this->getJson("/api/tickets/{$mine}")->assertNotFound();
        $this->getJson('/api/tickets')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_open_ticket_contact_can_be_completed_by_its_owner_or_support(): void
    {
        $owner = User::factory()->client()->create();
        $manager = User::factory()->manager()->create();
        $technician = User::factory()->technician()->create();
        $stranger = User::factory()->client()->create();

        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/tickets', $this->payload())->assertCreated()->json('data.id');
        $ticket = Ticket::findOrFail($id);
        $ticket->update(['contact_phone' => null]);
        $path = "/api/tickets/{$id}";
        $this->getJson($path)->assertOk()->assertJsonPath('data.contact_phone', null)
            ->assertJsonPath('data.can_update_contact_phone', true);
        $this->patchJson($path.'/contact-phone', ['contact_phone' => '123'])
            ->assertUnprocessable()->assertJsonValidationErrors('contact_phone');
        $this->patchJson($path.'/contact-phone', ['contact_phone' => '06 10 20 30 40'])
            ->assertOk()->assertJsonPath('data.contact_phone', '06 10 20 30 40');

        Sanctum::actingAs($stranger);
        $this->patchJson($path.'/contact-phone', ['contact_phone' => '06 11 22 33 44'])->assertNotFound();

        Sanctum::actingAs($manager);
        $this->putJson($path.'/assignment', ['technician_id' => $technician->id])->assertOk();
        $this->patchJson($path.'/contact-phone', ['contact_phone' => '+212 6 11 22 33 44'])
            ->assertOk()->assertJsonPath('data.contact_phone', '+212 6 11 22 33 44');

        Sanctum::actingAs($technician);
        $this->getJson($path)->assertOk()->assertJsonPath('data.contact_phone', '+212 6 11 22 33 44')
            ->assertJsonPath('data.can_update_contact_phone', false);
        $this->patchJson($path.'/contact-phone', ['contact_phone' => '06 10 20 30 40'])->assertForbidden();

        $ticket->update(['status_id' => Status::where('slug', 'closed')->value('id')]);
        Sanctum::actingAs($owner);
        $this->patchJson($path.'/contact-phone', ['contact_phone' => '06 10 20 30 40'])->assertForbidden();
        $this->assertDatabaseHas('tickets', ['id' => $id, 'contact_phone' => '+212 6 11 22 33 44']);
    }

    public function test_ticket_without_an_active_sla_has_no_deadlines(): void
    {
        SlaPolicy::where('priority_id', $this->priority->id)->update(['is_active' => false]);
        Sanctum::actingAs(User::factory()->client()->create());

        $this->postJson('/api/tickets', $this->payload())->assertCreated()
            ->assertJsonPath('data.first_response_due_at', null)
            ->assertJsonPath('data.due_at', null);
    }

    private function payload(): array
    {
        return [
            'title' => 'Impossible de joindre mon imprimante',
            'description' => 'Le réseau ne détecte plus le périphérique.',
            'contact_phone' => '+212 6 12 34 56 78',
            'category_id' => $this->category->id,
            'priority_id' => $this->priority->id,
        ];
    }
}
