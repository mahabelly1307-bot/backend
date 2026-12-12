<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Priority;
use App\Models\SlaPolicy;
use App\Models\Setting;
use App\Models\Ticket;
use App\Services\SlaService;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Database\Seeders\PrioritySeeder;
use Database\Seeders\SlaPolicySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SlaPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class,
            PrioritySeeder::class,
            SlaPolicySeeder::class,
        ]);
    }

    public function test_admin_can_list_sla_policies(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $this->getJson('/api/sla-policies')
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }

    public function test_client_cannot_list_sla_policies(): void
    {
        Sanctum::actingAs(
            User::factory()->client()->create()
        );

        $this->getJson('/api/sla-policies')
            ->assertForbidden();
    }

    public function test_admin_can_update_sla_policy(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $policy = SlaPolicy::firstOrFail();

        $this->putJson("/api/sla-policies/{$policy->id}", [
            'name' => 'SLA Test',
            'response_minutes' => 60,
            'resolution_minutes' => 480,
            'is_active' => true,
        ])->assertOk();

        $this->assertDatabaseHas('sla_policies', [
            'id' => $policy->id,
            'response_minutes' => 60,
            'resolution_minutes' => 480,
        ]);
    }

    public function test_manager_cannot_update_sla(): void
    {
        Sanctum::actingAs(
            User::factory()->manager()->create()
        );

        $policy = SlaPolicy::firstOrFail();

        $this->putJson(
            "/api/sla-policies/{$policy->id}",
            []
        )->assertForbidden();
    }

    public function test_invalid_sla_delays_are_rejected(): void
    {
        Sanctum::actingAs(
            User::factory()->admin()->create()
        );

        $policy = SlaPolicy::firstOrFail();

        $this->putJson("/api/sla-policies/{$policy->id}", [
            'name' => 'SLA incorrect',
            'response_minutes' => 120,
            'resolution_minutes' => 30,
            'is_active' => true,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                'resolution_minutes'
            );
    }

    public function test_sla_deadlines_are_calculated(): void
    {
        $priority = Priority::where('slug', 'critical')
            ->firstOrFail();

        $startAt = Carbon::parse(
            '2026-12-12 09:00:00',
            'UTC'
        );

        $service = app(SlaService::class);

        $deadlines = $service->calculateDeadlines(
            $priority->id,
            $startAt
        );

        $this->assertEquals(
            '2026-12-12 09:30:00',
            $deadlines['first_response_due_at']
                ->format('Y-m-d H:i:s')
        );

        $this->assertEquals(
            '2026-12-12 13:00:00',
            $deadlines['due_at']
                ->format('Y-m-d H:i:s')
        );
    }

    public function test_disabled_sla_returns_no_deadlines(): void
    {
        Setting::setValue('sla_enabled', false);

        $priority = Priority::firstOrFail();

        $deadlines = app(SlaService::class)
            ->calculateDeadlines($priority->id);

        $this->assertNull(
            $deadlines['first_response_due_at']
        );

        $this->assertNull(
            $deadlines['due_at']
        );
    }

    public function test_inactive_policy_returns_no_deadlines(): void
    {
        $policy = SlaPolicy::firstOrFail();

        $policy->update([
            'is_active' => false,
        ]);

        $deadlines = app(SlaService::class)
            ->calculateDeadlines($policy->priority_id);

        $this->assertNull($deadlines['due_at']);

        $this->assertNull(
            $deadlines['first_response_due_at']
        );
    }

    public function test_overdue_ticket_is_detected(): void
    {
        $ticket = new Ticket([
            'due_at' => now()->subHours(2),
        ]);

        $service = app(SlaService::class);

        $this->assertTrue(
            $service->resolutionBreached($ticket)
        );

        $this->assertEquals(
            'breached',
            $service->getResolutionStatus($ticket)
        );
    }

    public function test_ticket_resolved_on_time(): void
    {
        $ticket = new Ticket([
            'due_at' => now()->addHours(2),
            'resolved_at' => now(),
        ]);

        $service = app(SlaService::class);

        $this->assertFalse(
            $service->resolutionBreached($ticket)
        );

        $this->assertEquals(
            'resolved_on_time',
            $service->getResolutionStatus($ticket)
        );
    }
}