<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Ticket;
use App\Models\Attachment;
use Illuminate\Support\Facades\Gate;

class AttachmentPolicy
{
    public function view(
        User $user,
        Attachment $attachment
    ): bool {

        if (!$user->is_active || !$attachment->ticket) {
            return false;
        }

        if (!Gate::forUser($user)->allows(
            'view',
            $attachment->ticket
        )) {
            return false;
        }

        if ($attachment->comment_id !== null) {
            return $attachment->comment !== null
                && Gate::forUser($user)->allows(
                    'view',
                    $attachment->comment
                );
        }

        return true;
    }

    public function create(User $user, Ticket $ticket): bool
    {
        return $user->is_active
            && !in_array($ticket->status?->slug, [
                'closed',
                'cancelled',
            ], true)
            && Gate::forUser($user)
                ->allows('view', $ticket);
    }

    public function download(
        User $user,
        Attachment $attachment
    ): bool {

        return $this->view($user, $attachment);
    }

    public function delete(
        User $user,
        Attachment $attachment
    ): bool {

        return $this->view($user, $attachment)
            && (
                $user->isAdmin()
                || (
                    $attachment->user_id === $user->id
                    && $this->create($user, $attachment->ticket)
                )
            );
    }
}