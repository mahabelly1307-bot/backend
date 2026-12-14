<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Ticket;

class TicketPolicy
{
    private function isSupervisor(User $user): bool
    {
        return $user->hasAnyRole([
            'admin',
            'manager',
        ]);
    }

    private function isAssigned(
        User $user,
        Ticket $ticket
    ): bool {

        return $user->isTechnician()
            && $user->activeAssignments()
                ->where('ticket_id', $ticket->id)
                ->exists();
    }

    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->hasAnyRole([
                'admin',
                'manager',
                'technician',
                'client',
                'company_client',
            ]);
    }

    public function view(User $user, Ticket $ticket): bool
    {
        if (!$user->is_active) {
            return false;
        }

        if ($this->isSupervisor($user)) {
            return true;
        }

        if ($user->isCompanyClient()) {
            return $user->company_id !== null && ($ticket->company_id === $user->company_id
                || ($ticket->company_id === null && $ticket->user_id === $user->id));
        }

        if ($user->isClient()) {
            return $ticket->user_id === $user->id;
        }

        return $this->isAssigned($user, $ticket);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->hasAnyRole([
                'admin',
                'manager',
                'client',
                'company_client',
            ]);
    }

    public function update(User $user, Ticket $ticket): bool
    {
        if (!$user->is_active) {
            return false;
        }

        if ($ticket->status?->slug !== 'new') {
            return false;
        }

        return $this->isSupervisor($user)
            || (
                $user->isClient()
                && $ticket->user_id === $user->id
            );
    }

    public function updateContactPhone(User $user, Ticket $ticket): bool
    {
        return $user->is_active
            && !$ticket->trashed()
            && !in_array($ticket->status?->slug, ['closed', 'cancelled'], true)
            && ($this->isSupervisor($user) || ($user->isClient() && $ticket->user_id === $user->id && $this->view($user, $ticket)));
    }

    public function assign(User $user, Ticket $ticket): bool
    {
        return $user->is_active
            && $this->isSupervisor($user)
            && in_array($ticket->status?->slug, [
                'new',
                'assigned',
                'in_progress',
                'on_hold',
                'reopened',
            ], true);
    }

    public function changePriority(
        User $user,
        Ticket $ticket
    ): bool {

        return $user->is_active
            && $this->isSupervisor($user)
            && !in_array($ticket->status?->slug, [
                'closed',
                'cancelled',
            ], true);
    }

    public function changeStatus(
        User $user,
        Ticket $ticket
    ): bool {

        return $user->is_active
            && $this->isAssigned($user, $ticket)
            && in_array($ticket->status?->slug, [
                'assigned',
                'in_progress',
                'on_hold',
                'reopened',
            ], true);
    }

    public function resolve(User $user, Ticket $ticket): bool
    {
        return $user->is_active
            && $this->isAssigned($user, $ticket)
            && in_array($ticket->status?->slug, [
                'in_progress',
                'on_hold',
            ], true);
    }

    public function close(User $user, Ticket $ticket): bool
    {
        if (!$user->is_active) {
            return false;
        }

        if ($ticket->status?->slug !== 'resolved') {
            return false;
        }

        return $this->isSupervisor($user)
            || (
                $user->isClient()
                && $ticket->user_id === $user->id
            );
    }

    public function reopen(User $user, Ticket $ticket): bool
    {
        if (!$user->is_active) {
            return false;
        }

        if (!in_array($ticket->status?->slug, [
            'resolved',
            'closed',
        ], true)) {
            return false;
        }

        return $this->isSupervisor($user)
            || (
                $user->isClient()
                && $ticket->user_id === $user->id
            );
    }

    public function cancel(User $user, Ticket $ticket): bool
    {
        return $user->is_active
            && $ticket->status?->slug === 'new'
            && (
                $this->isSupervisor($user)
                || (
                    $user->isClient()
                    && $ticket->user_id === $user->id
                )
            );
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        return $user->is_active
            && $user->isAdmin()
            && in_array($ticket->status?->slug, [
                'closed',
                'cancelled',
            ], true);
    }

    public function viewArchives(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function restore(User $user, Ticket $ticket): bool
    {
        return $user->is_active
            && $user->isAdmin();
    }

    public function forceDelete(User $user, Ticket $ticket): bool
    {
        return false;
    }
}
