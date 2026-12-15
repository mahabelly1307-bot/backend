<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\Department;
use App\Models\Priority;
use App\Models\Setting;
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

class TicketWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, PrioritySeeder::class, StatusSeeder::class, SlaPolicySeeder::class]);
    }

    public function test_new_ticket_edits_are_scoped_and_priority_changes_keep_original_deadlines(): void
    {
        $owner = User::factory()->client()->create();
        $manager = User::factory()->manager()->create();
        $ticket = $this->createTicket($owner);
        $path = '/api/tickets/'.$ticket->id;
        $priority = Priority::where('slug', 'critical')->firstOrFail();
        $inactive = Category::create(['name' => 'Fermée', 'is_active' => false]);

        $this->patchJson($path, ['category_id' => $inactive->id])
            ->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->patchJson($path, ['title' => 'Titre corrigé', 'user_id' => $manager->id])
            ->assertOk()->assertJsonPath('data.title', 'Titre corrigé');
        $this->assertSame($owner->id, $ticket->fresh()->user_id);
        $this->patchJson($path.'/priority', ['priority_id' => $priority->id])->assertForbidden();

        Sanctum::actingAs(User::factory()->client()->create());
        $this->patchJson($path, ['title' => 'Autre titre'])->assertNotFound();
        $this->getJson($path.'/history')->assertNotFound();

        Sanctum::actingAs($manager);
        $this->patchJson($path.'/priority', ['priority_id' => $priority->id])
            ->assertOk()->assertJsonPath('data.priority.id', $priority->id)
            ->assertJsonPath('data.first_response_due_at', $ticket->first_response_due_at->toISOString())
            ->assertJsonPath('data.due_at', $ticket->due_at->toISOString());
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $ticket->id, 'entity_type' => Ticket::class, 'action' => 'ticket.updated']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $ticket->id, 'entity_type' => Ticket::class, 'action' => 'ticket.priority_changed']);
    }

    public function test_manual_assignment_replaces_one_active_assignment_and_controls_workflow_access(): void
    {
        $owner = User::factory()->client()->create();
        $manager = User::factory()->manager()->create();
        $first = User::factory()->technician()->create();
        $second = User::factory()->technician()->create();
        $inactive = User::factory()->technician()->inactive()->create();
        $ticket = $this->createTicket($owner);
        $path = '/api/tickets/'.$ticket->id;

        $this->getJson('/api/tickets')->assertOk()->assertJsonPath('data.0.can_assign', false);
        $this->putJson($path.'/assignment', ['technician_id' => $first->id])->assertForbidden();

        Sanctum::actingAs($manager);
        $this->getJson('/api/tickets')->assertOk()->assertJsonPath('data.0.can_assign', true);
        $this->putJson($path.'/assignment', ['technician_id' => $inactive->id])
            ->assertUnprocessable()->assertJsonValidationErrors('technician_id');
        $this->putJson($path.'/assignment', ['technician_id' => $first->id])
            ->assertOk()->assertJsonPath('data.status.slug', 'assigned');
        $this->putJson($path.'/assignment', ['technician_id' => $first->id])->assertOk();
        $this->assertSame(1, $ticket->assignments()->count());
        $this->patchJson($path, ['title' => 'Modification tardive'])->assertForbidden();

        $this->putJson($path.'/assignment', ['technician_id' => $second->id, 'notes' => 'Note interne'])
            ->assertOk()->assertJsonPath('data.technician.id', $second->id);
        $this->assertSame(2, $ticket->assignments()->count());
        $this->assertNotNull($ticket->assignments()->where('technician_id', $first->id)->firstOrFail()->ended_at);
        $this->assertSame($second->id, $ticket->activeAssignment()->firstOrFail()->technician_id);

        Sanctum::actingAs($first);
        $this->patchJson($path.'/status', ['status' => 'in_progress'])->assertNotFound();

        Sanctum::actingAs($second);
        $this->patchJson($path.'/status', ['status' => 'on_hold'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson($path.'/status', ['status' => 'in_progress'])->assertOk();

        Sanctum::actingAs($owner);
        $this->getJson($path.'/history')->assertOk()
            ->assertJsonFragment(['action' => 'ticket.reassigned'])
            ->assertDontSee('Note interne');
    }

    public function test_resolution_closure_and_reopening_preserve_a_consistent_ticket(): void
    {
        $owner = User::factory()->client()->create();
        $manager = User::factory()->manager()->create();
        $technician = User::factory()->technician()->create();
        $ticket = $this->createTicket($owner);
        $path = '/api/tickets/'.$ticket->id;
        Sanctum::actingAs($manager);
        $this->putJson($path.'/assignment', ['technician_id' => $technician->id])->assertOk();

        Sanctum::actingAs($technician);
        $this->patchJson($path.'/status', ['status' => 'in_progress'])->assertOk();
        $this->patchJson($path.'/status', ['status' => 'on_hold'])->assertOk();
        $this->patchJson($path.'/status', ['status' => 'resolved'])->assertUnprocessable()->assertJsonValidationErrors('resolution');
        $this->patchJson($path.'/status', ['status' => 'resolved', 'resolution' => 'Accès rétabli.'])
            ->assertOk()->assertJsonPath('data.resolution', 'Accès rétabli.');
        $this->assertSame($technician->id, $ticket->fresh()->resolved_by);
        $this->assertNotNull($ticket->fresh()->resolved_at);
        $this->assertNull($ticket->fresh()->first_response_at);

        Sanctum::actingAs($owner);
        $this->patchJson($path.'/status', ['status' => 'closed'])->assertOk()
            ->assertJsonPath('data.status.slug', 'closed')->assertJsonPath('data.can_assign', false);
        $this->assertNotNull($ticket->fresh()->closed_at);
        $this->assertFalse($ticket->activeAssignment()->exists());
        $this->getJson('/api/tickets')->assertOk()
            ->assertJsonPath('data.0.id', $ticket->id)
            ->assertJsonPath('data.0.technician', null)
            ->assertJsonPath('data.0.resolver.name', $technician->name);
        $this->patchJson($path.'/status', ['status' => 'reopened'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->patchJson($path.'/status', ['status' => 'reopened', 'reason' => 'La panne est revenue.'])
            ->assertOk()->assertJsonPath('data.status.slug', 'reopened')
            ->assertJsonPath('data.resolution', null)->assertJsonPath('data.resolved_at', null)->assertJsonPath('data.resolver', null)
            ->assertJsonPath('data.closed_at', null)->assertJsonPath('data.due_at', $ticket->due_at->toISOString());
        $this->assertNull($ticket->fresh()->resolved_by);
        $this->getJson($path.'/history')->assertOk()->assertDontSee('La panne est revenue.');

        Sanctum::actingAs($manager);
        $this->getJson($path.'/history')->assertOk()->assertSee('La panne est revenue.');
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $ticket->id, 'entity_type' => Ticket::class, 'action' => 'ticket.reopened']);
    }

    public function test_rated_closed_ticket_cannot_be_reopened(): void
    {
        $owner = User::factory()->client()->create();
        $technician = User::factory()->technician()->create();
        $ticket = $this->createTicket($owner);
        $ticket->status()->associate(Status::where('slug', 'closed')->firstOrFail());
        $ticket->update(['resolved_by' => $technician->id, 'resolved_at' => now(), 'closed_at' => now()]);
        $ticket->rating()->create([
            'user_id' => $owner->id, 'technician_id' => $technician->id, 'quality_score' => 5,
            'speed_score' => 5, 'communication_score' => 5, 'professionalism_score' => 5,
        ]);

        $this->patchJson('/api/tickets/'.$ticket->id.'/status', ['status' => 'reopened', 'reason' => 'Autre problème'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertTrue($ticket->fresh()->isClosed());
    }

    public function test_cancelled_tickets_can_only_be_archived_and_restored_by_administrators(): void
    {
        $owner = User::factory()->client()->create();
        $admin = User::factory()->admin()->create();
        $ticket = $this->createTicket($owner);
        $path = '/api/tickets/'.$ticket->id;

        Sanctum::actingAs($admin);
        $this->deleteJson($path)->assertForbidden();

        Sanctum::actingAs($owner);
        $this->patchJson($path.'/status', ['status' => 'cancelled'])->assertOk()->assertJsonPath('data.status.slug', 'cancelled');
        $this->deleteJson($path)->assertForbidden();

        Sanctum::actingAs($admin);
        $this->deleteJson($path)->assertNoContent();
        $this->assertSoftDeleted($ticket);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'etatSup' => 1]);
        $this->getJson($path)->assertNotFound();
        $this->getJson('/api/tickets?archived=1')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($path.'?archived=1')->assertOk();

        Sanctum::actingAs($owner);
        $this->getJson('/api/tickets?archived=1')->assertForbidden();
        $this->patchJson($path.'/restore')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->patchJson($path.'/restore')->assertOk()->assertJsonPath('data.deleted_at', null)->assertJsonPath('data.etatSup', 0);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'etatSup' => 0]);
        $this->getJson($path)->assertOk()->assertJsonPath('data.status.slug', 'cancelled');
        $this->assertDatabaseHas('ticket_histories', ['ticket_id' => $ticket->id, 'action' => 'ticket.restored']);
    }

    public function test_auto_assignment_uses_active_specialists_with_lowest_workload_and_falls_back_to_new(): void
    {
        $owner = User::factory()->client()->create();
        $first = User::factory()->technician()->create();
        $second = User::factory()->technician()->create();
        $inactive = User::factory()->technician()->inactive()->create();
        $category = Category::create(['name' => 'Réseau', 'is_active' => true]);
        Setting::setValue('auto_assignment_enabled', true);
        $this->assertNull($this->createTicket($owner, $category)->activeAssignment()->first());
        foreach ([$first, $second, $inactive] as $user) {
            $user->specialties()->attach($category->id);
        }

        $assigned = $this->createTicket($owner, $category);
        $this->assertSame($first->id, $assigned->activeAssignment()->firstOrFail()->technician_id);
        $this->assertSame('assigned', $assigned->status->slug);
        $this->assertDatabaseHas('ticket_histories', ['ticket_id' => $assigned->id, 'action' => 'ticket.auto_assigned']);

        $next = $this->createTicket($owner, $category);
        $this->assertSame($second->id, $next->activeAssignment()->firstOrFail()->technician_id);
    }

    public function test_list_filters_dates_reference_fields_and_technicians_inside_scope(): void
    {
        $company = Company::create(['name' => 'Atlas']);
        $client = User::factory()->withRole('company_client')->create(['company_id' => $company->id]);
        $other = User::factory()->client()->create();
        $manager = User::factory()->manager()->create();
        $technician = User::factory()->technician()->create();
        $department = $company->departments()->create(['name' => 'Assistance', 'is_active' => true]);
        $category = Category::create(['name' => 'Réseau', 'is_active' => true]);
        $this->travelTo(now()->setDate(2026, 12, 12)->startOfDay());
        $first = $this->createTicket($client, $category, $department);
        $this->travelTo(now()->addDay());
        $second = $this->createTicket($client, $category, $department);
        $third = $this->createTicket($other, $category);

        Sanctum::actingAs($manager);
        foreach ([$first, $second, $third] as $ticket) {
            $this->putJson('/api/tickets/'.$ticket->id.'/assignment', ['technician_id' => $technician->id])->assertOk();
        }

        Sanctum::actingAs($client);
        $query = http_build_query([
            'category_id' => $category->id, 'department_id' => $department->id, 'technician_id' => $technician->id,
            'created_from' => '2026-12-12', 'created_to' => '2026-12-13', 'sort' => 'created_at', 'per_page' => 1,
        ]);
        $this->getJson('/api/tickets?'.$query)
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.id', $first->id);
        $this->getJson('/api/tickets?'.$query.'&page=2')
            ->assertOk()->assertJsonPath('data.0.id', $second->id);
        $this->getJson('/api/tickets?created_to=2026-12-12')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/tickets?created_from=2026-12-13&created_to=2026-12-12')
            ->assertUnprocessable()->assertJsonValidationErrors('created_to');
    }

    private function createTicket(User $owner, ?Category $category = null, ?Department $department = null): Ticket
    {
        $category ??= Category::firstOrCreate(['name' => 'Équipement'], ['is_active' => true]);
        $priority = Priority::where('slug', 'high')->firstOrFail();
        Sanctum::actingAs($owner);

        $id = $this->postJson('/api/tickets', [
            'title' => 'Équipement indisponible',
            'description' => 'Le poste ne répond plus.',
            'contact_phone' => '+212 6 12 34 56 78',
            'category_id' => $category->id,
            'priority_id' => $priority->id,
            'department_id' => $department?->id,
        ])->assertCreated()->json('data.id');

        return Ticket::findOrFail($id);
    }
}
