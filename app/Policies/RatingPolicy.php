<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Rating;
use App\Models\Ticket;
use App\Models\Setting;

class RatingPolicy
{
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

    public function view(User $user, Rating $rating): bool
    {
        if (!$user->is_active) {
            return false;
        }

        if ($user->hasAnyRole(['admin', 'manager'])) {
            return true;
        }

        if ($user->isTechnician()) {
            return $rating->technician_id === $user->id;
        }

        return $user->isClient()
            && $rating->user_id === $user->id;
    }

    public function create(User $user, Ticket $ticket): bool
    {
        return $user->is_active
            && $user->isClient()
            && $ticket->user_id === $user->id
            && $ticket->status?->slug === 'closed'
            && $ticket->resolved_by !== null
            && !$ticket->rating()->exists()
            && Setting::getValue('rating_enabled', true);
    }

    public function update(User $user, Rating $rating): bool
    {
        $hours = (int) Setting::getValue(
            'rating_edit_hours',
            48
        );

        return $user->is_active
            && $user->isClient()
            && $rating->user_id === $user->id
            && $rating->ticket?->status?->slug === 'closed'
            && Setting::getValue('rating_enabled', true)
            && now()->lessThanOrEqualTo(
                $rating->created_at->copy()->addHours($hours)
            );
    }

    public function delete(User $user, Rating $rating): bool
    {
        return false;
    }

    public function restore(User $user, Rating $rating): bool
    {
        return false;
    }

    public function forceDelete(User $user, Rating $rating): bool
    {
        return false;
    }
}
