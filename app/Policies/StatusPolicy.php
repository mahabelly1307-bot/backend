<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Status;

class StatusPolicy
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

    public function view(User $user, Status $status): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Status $status): bool
    {
        return $user->is_active
            && $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, Status $status): bool
    {
        return false;
    }
}
