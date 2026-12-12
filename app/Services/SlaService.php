<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\Setting;
use App\Models\SlaPolicy;
use Carbon\CarbonInterface;

class SlaService
{
    public function calculateDeadlines(
        int $priorityId,
        ?CarbonInterface $startAt = null
    ): array {

        $startAt = $startAt ?? now();

        if (!Setting::getValue('sla_enabled', true)) {
            return [
                'first_response_due_at' => null,
                'due_at' => null,
            ];
        }

        $policy = SlaPolicy::where(
            'priority_id',
            $priorityId
        )
            ->where('is_active', true)
            ->first();

        if (!$policy) {
            return [
                'first_response_due_at' => null,
                'due_at' => null,
            ];
        }

        return [
            'first_response_due_at' =>
                $startAt->copy()->addRealMinutes(
                    $policy->response_minutes
                ),

            'due_at' =>
                $startAt->copy()->addRealMinutes(
                    $policy->resolution_minutes
                ),
        ];
    }

    public function applyToTicket(Ticket $ticket): Ticket
    {
        $deadlines = $this->calculateDeadlines(
            $ticket->priority_id,
            $ticket->created_at ?? now()
        );

        $ticket->fill($deadlines);

        $ticket->save();

        return $ticket;
    }

    public function firstResponseBreached(Ticket $ticket): bool
    {
        if (!$ticket->first_response_due_at) {
            return false;
        }

        if ($ticket->status?->slug === 'cancelled') {
            return false;
        }

        if ($ticket->first_response_at) {
            return $ticket->first_response_at
                ->greaterThan($ticket->first_response_due_at);
        }

        return now()->greaterThan(
            $ticket->first_response_due_at
        );
    }

    public function resolutionBreached(Ticket $ticket): bool
    {
        if (!$ticket->due_at) {
            return false;
        }

        if ($ticket->status?->slug === 'cancelled') {
            return false;
        }

        if ($ticket->resolved_at) {
            return $ticket->resolved_at
                ->greaterThan($ticket->due_at);
        }

        return now()->greaterThan($ticket->due_at);
    }

    public function getRemainingMinutes(Ticket $ticket): ?int
    {
        if (!$ticket->due_at) {
            return null;
        }

        $endAt = $ticket->resolved_at ?? now();

        return (int) floor(
            $endAt->diffInMinutes(
                $ticket->due_at,
                false
            )
        );
    }

    public function getResolutionStatus(Ticket $ticket): string
    {
        if ($ticket->status?->slug === 'cancelled') {
            return 'cancelled';
        }

        if (!$ticket->due_at) {
            return 'disabled';
        }

        if ($ticket->resolved_at) {
            return $this->resolutionBreached($ticket)
                ? 'resolved_late'
                : 'resolved_on_time';
        }

        if ($this->resolutionBreached($ticket)) {
            return 'breached';
        }

        $remaining = $this->getRemainingMinutes($ticket);

        if ($remaining <= 60) {
            return 'warning';
        }

        return 'on_track';
    }

    public function getSummary(Ticket $ticket): array
    {
        return [
            'first_response_due_at' =>
                $ticket->first_response_due_at?->toISOString(),

            'first_response_at' =>
                $ticket->first_response_at?->toISOString(),

            'due_at' =>
                $ticket->due_at?->toISOString(),

            'resolved_at' =>
                $ticket->resolved_at?->toISOString(),

            'first_response_breached' =>
                $this->firstResponseBreached($ticket),

            'resolution_breached' =>
                $this->resolutionBreached($ticket),

            'remaining_minutes' =>
                $this->getRemainingMinutes($ticket),

            'status' =>
                $this->getResolutionStatus($ticket),
        ];
    }
}