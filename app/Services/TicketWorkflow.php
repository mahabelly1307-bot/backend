<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TicketWorkflow
{
    public function __construct(private TicketNotifications $notifications) {}

    public function transition(Ticket $ticket, TicketStatus $target, array $data, User $actor): void
    {
        [$ability, $from] = match ($target) {
            TicketStatus::IN_PROGRESS => ['changeStatus', [TicketStatus::ASSIGNED, TicketStatus::ON_HOLD, TicketStatus::REOPENED]],
            TicketStatus::ON_HOLD => ['changeStatus', [TicketStatus::IN_PROGRESS]],
            TicketStatus::RESOLVED => ['resolve', [TicketStatus::IN_PROGRESS, TicketStatus::ON_HOLD]],
            TicketStatus::CLOSED => ['close', [TicketStatus::RESOLVED]],
            TicketStatus::REOPENED => ['reopen', [TicketStatus::RESOLVED, TicketStatus::CLOSED]],
            TicketStatus::CANCELLED => ['cancel', [TicketStatus::NEW]],
            default => throw ValidationException::withMessages(['status' => 'Ce statut ne peut pas être sélectionné.']),
        };

        Gate::forUser($actor)->authorize($ability, $ticket);

        if (! in_array(TicketStatus::tryFrom($ticket->status->slug), $from, true)) {
            throw ValidationException::withMessages(['status' => 'Cette transition est impossible depuis le statut actuel.']);
        }

        if ($target === TicketStatus::REOPENED && $ticket->rating()->exists()) {
            throw ValidationException::withMessages(['status' => 'Un ticket évalué ne peut pas être rouvert.']);
        }

        $now = now();
        $ticket->fill(match ($target) {
            TicketStatus::RESOLVED => [
                'resolution' => $data['resolution'],
                'resolved_by' => $actor->id,
                'resolved_at' => $now,
            ],
            TicketStatus::CLOSED => ['closed_at' => $now],
            TicketStatus::REOPENED => [
                'resolution' => null,
                'resolved_by' => null,
                'resolved_at' => null,
                'closed_at' => null,
            ],
            default => [],
        });

        if (in_array($target, [TicketStatus::CLOSED, TicketStatus::CANCELLED], true)) {
            $ticket->activeAssignment()->update(['ended_at' => $now]);
        }

        $this->setStatus($ticket, $target);
        $ticket->save();
    }

    public function assign(Ticket $ticket, User $actor, int $technicianId, ?string $notes): ?int
    {
        $technician = User::technicians()->active()->lockForUpdate()->find($technicianId);

        if ($technician === null) {
            throw ValidationException::withMessages(['technician_id' => 'Choisissez un technicien actif.']);
        }

        return $this->assignTechnician($ticket, $actor, $technician, $notes);
    }

    public function unassign(Ticket $ticket): ?int
    {
        $assignment = $ticket->activeAssignment()->first();
        if ($assignment === null) {
            return null;
        }

        $assignment->update(['ended_at' => now()]);
        if ($ticket->status->slug === TicketStatus::ASSIGNED->value) {
            $this->setStatus($ticket, TicketStatus::NEW);
            $ticket->save();
        }

        return $assignment->technician_id;
    }

    public function autoAssignOnCreation(Ticket $ticket, User $actor): ?int
    {
        if (! Setting::getValue('auto_assignment_enabled', false)) {
            return null;
        }

        $technician = User::technicians()->active()
            ->whereHas('specialties', fn ($query) => $query->where('categories.id', $ticket->category_id))
            ->withCount('activeAssignments')
            ->orderBy('active_assignments_count')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if ($technician === null) {
            return null;
        }

        $this->assignTechnician($ticket, $actor, $technician, null);

        return $technician->id;
    }

    public function record(
        Ticket $ticket,
        User $actor,
        ?string $ip,
        string $action,
        ?array $old,
        ?array $new,
        string $description,
    ): void {
        $ticket->histories()->create([
            'user_id' => $actor->id,
            'action' => $action,
            'old_values' => $old,
            'new_values' => $new,
            'description' => $description,
        ]);

        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'entity_type' => Ticket::class,
            'entity_id' => $ticket->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $ip,
        ]);

        $this->notifications->send($ticket, $action, $actor->id);
    }

    private function assignTechnician(Ticket $ticket, User $actor, User $technician, ?string $notes): ?int
    {
        $current = $ticket->activeAssignment()->first();

        if ($current?->technician_id === $technician->id) {
            return $current->technician_id;
        }

        $now = now();
        $current?->update(['ended_at' => $now]);
        $ticket->assignments()->create([
            'technician_id' => $technician->id,
            'assigned_by' => $actor->id,
            'assigned_at' => $now,
            'notes' => $notes,
        ]);

        if (in_array($ticket->status->slug, [TicketStatus::NEW->value, TicketStatus::REOPENED->value], true)) {
            $this->setStatus($ticket, TicketStatus::ASSIGNED);
            $ticket->save();
        }

        return $current?->technician_id;
    }

    private function setStatus(Ticket $ticket, TicketStatus $status): void
    {
        $ticket->status()->associate(Status::where('slug', $status->value)->firstOrFail());
    }
}
