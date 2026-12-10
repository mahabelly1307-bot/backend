<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Status;
use App\Models\TicketAssignment;
use App\Models\TicketHistory;
use App\Models\Comment;

class TicketSeeder extends Seeder
{
    public function run(): void
    {
        $manager = User::where(
            'email',
            'manager@supportdesk.test'
        )->firstOrFail();

        $technicians = User::technicians()
            ->active()->get();

        $statuses = Status::pluck('id', 'slug');

        $distribution = [
            'new' => 8,
            'assigned' => 4,
            'in_progress' => 7,
            'on_hold' => 3,
            'resolved' => 5,
            'closed' => 20,
            'reopened' => 2,
            'cancelled' => 1,
        ];

        DB::transaction(function () use (
            $manager,
            $technicians,
            $statuses,
            $distribution
        ) {
            $index = 1;

            foreach ($distribution as $slug => $count) {

                for ($i = 0; $i < $count; $i++) {

                    $reference = sprintf(
                        'SD-DEMO-%04d',
                        $index++
                    );

                    if (Ticket::withTrashed()
                        ->where('reference', $reference)
                        ->exists()) {
                        continue;
                    }

                    $createdAt = now()->subDays(
                        fake()->numberBetween(2, 30)
                    );

                    $assignedAt = $createdAt->copy()
                        ->addMinutes(10);

                    $startedAt = $createdAt->copy()
                        ->addMinutes(20);

                    $resolvedAt = $createdAt->copy()
                        ->addHours(2);

                    $closedAt = $resolvedAt->copy()
                        ->addHours(1);

                    $technician = $technicians->random();

                    $ticket = Ticket::factory()->create([
                        'reference' => $reference,
                        'status_id' => $statuses[$slug],
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                        'first_response_due_at' => null,
                        'due_at' => null,
                    ]);

                    $sla = $ticket->priority->slaPolicy;

                    if ($sla) {
                        $ticket->update([
                            'first_response_due_at' =>
                                $createdAt->copy()->addMinutes(
                                    $sla->response_minutes
                                ),

                            'due_at' =>
                                $createdAt->copy()->addMinutes(
                                    $sla->resolution_minutes
                                ),
                        ]);
                    }

                    TicketHistory::create([
                        'ticket_id' => $ticket->id,
                        'user_id' => $ticket->user_id,
                        'action' => 'created',
                        'description' => 'Ticket créé par le client.',
                        'created_at' => $createdAt,
                    ]);

                    if (!in_array($slug, ['new', 'cancelled'])) {

                        TicketAssignment::create([
                            'ticket_id' => $ticket->id,
                            'technician_id' => $technician->id,
                            'assigned_by' => $manager->id,
                            'assigned_at' => $assignedAt,
                            'ended_at' => $slug === 'closed'
                                ? $closedAt
                                : null,
                            'notes' => 'Affectation de démonstration.',
                        ]);

                        TicketHistory::create([
                            'ticket_id' => $ticket->id,
                            'user_id' => $manager->id,
                            'action' => 'assigned',
                            'description' => 'Technicien affecté.',
                            'new_values' => [
                                'technician_id' => $technician->id,
                            ],
                            'created_at' => $assignedAt,
                        ]);
                    }

                    if (in_array($slug, [
                        'in_progress',
                        'on_hold',
                        'resolved',
                        'closed',
                        'reopened',
                    ])) {

                        $ticket->update([
                            'first_response_at' => $startedAt,
                        ]);

                        Comment::create([
                            'ticket_id' => $ticket->id,
                            'user_id' => $technician->id,
                            'content' =>
                                'Votre demande est en cours de traitement.',
                            'is_internal' => false,
                            'created_at' => $startedAt,
                            'updated_at' => $startedAt,
                        ]);
                    }

                    if (in_array($slug, ['resolved', 'closed'])) {

                        $ticket->update([
                            'resolved_by' => $technician->id,
                            'resolution' =>
                                'Le problème a été identifié et corrigé.',
                            'resolved_at' => $resolvedAt,
                            'closed_at' => $slug === 'closed'
                                ? $closedAt
                                : null,
                        ]);

                        TicketHistory::create([
                            'ticket_id' => $ticket->id,
                            'user_id' => $technician->id,
                            'action' => 'resolved',
                            'description' => 'Ticket résolu.',
                            'created_at' => $resolvedAt,
                        ]);
                    }

                    if ($slug === 'closed') {
                        TicketHistory::create([
                            'ticket_id' => $ticket->id,
                            'user_id' => $ticket->user_id,
                            'action' => 'closed',
                            'description' => 'Ticket clôturé.',
                            'created_at' => $closedAt,
                        ]);
                    }

                    if (in_array($slug, [
                        'on_hold', 'reopened', 'cancelled'
                    ])) {
                        TicketHistory::create([
                            'ticket_id' => $ticket->id,
                            'user_id' => $slug === 'on_hold'
                                ? $technician->id
                                : $ticket->user_id,
                            'action' => $slug,
                            'description' =>
                                'Changement du statut de démonstration.',
                            'created_at' => $closedAt,
                        ]);
                    }
                }
            }
        });
    }
}