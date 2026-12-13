<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Ticket;
use App\Models\Comment;
use Illuminate\Support\Facades\Gate;

class CommentPolicy
{
    public function view(User $user, Comment $comment): bool
    {
        if (!$user->is_active || $comment->trashed() || !$comment->ticket || $comment->ticket->trashed()) {
            return false;
        }

        if ($comment->is_internal && $user->isClient()) {
            return false;
        }

        return Gate::forUser($user)
            ->allows('view', $comment->ticket);
    }

    public function create(User $user, Ticket $ticket): bool
    {
        return $user->is_active
            && !$ticket->trashed()
            && !in_array($ticket->status?->slug, [
                'closed',
                'cancelled',
            ], true)
            && Gate::forUser($user)
                ->allows('view', $ticket);
    }

    public function createInternal(
        User $user,
        Ticket $ticket
    ): bool {

        return $user->hasAnyRole([
            'admin',
            'manager',
            'technician',
        ]) && $this->create($user, $ticket);
    }

    public function update(User $user, Comment $comment): bool
    {
        return $this->view($user, $comment)
            && $comment->user_id === $user->id
            && $this->create($user, $comment->ticket)
            && now()->lessThanOrEqualTo(
                $comment->created_at->copy()->addMinutes(30)
            );
    }

    public function delete(User $user, Comment $comment): bool
    {
        return $this->view($user, $comment)
            && (
                $user->isAdmin()
                || $this->update($user, $comment)
            );
    }
}