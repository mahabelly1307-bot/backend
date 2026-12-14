<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Priority;

class PriorityPolicy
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

    public function view(User $user, Priority $priority): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Priority $priority): bool
    {
        return $user->is_active
            && $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, Priority $priority): bool
    {
        return false;
    }
}
