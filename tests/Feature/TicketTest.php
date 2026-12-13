<?php

namespace Tests\Feature;

use App\Models\Category;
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

        $response = $this->postJson('/api/tickets', $this->payload() + [
            'user_id' => $other->id,
            'status_id' => $closed->id,
            'reference' => 'custom-reference',
            'due_at' => '2000-01-01',
            'department_id' => $department->id,
        ])->assertCreated()
            ->assertJsonPath('data.status.slug', 'new')
            ->assertJsonPath('data.department.id', $department->id)
            ->assertJsonPath('data.first_response_due_at', now()->addMinutes($policy->response_minutes)->toISOString())
            ->assertJsonPath('data.due_at', now()->addMinutes($policy->resolution_minutes)->toISOString());

        $ticket = Ticket::findOrFail($response->json('data.id'));
        $this->assertSame($client->id, $ticket->user_id);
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
        $this->getJson('/api/tickets')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $mine);
        $this->getJson("/api/tickets/{$mine}")->assertOk();
        $this->getJson("/api/tickets/{$theirs}")->assertNotFound();

        Sanctum::actingAs($manager);
        $this->getJson('/api/tickets')->assertOk()->assertJsonPath('meta.total', 2);

        Ticket::findOrFail($mine)->delete();
        $this->getJson("/api/tickets/{$mine}")->assertNotFound();
        $this->getJson('/api/tickets')->assertOk()->assertJsonPath('meta.total', 1);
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
            'category_id' => $this->category->id,
            'priority_id' => $this->priority->id,
        ];
    }
}
